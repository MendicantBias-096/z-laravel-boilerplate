---
paths:
  - "app/Modules/*/Actions/**"
  - "app/Modules/*/Database/**"
  - "app/Modules/*/Livewire/**"
  - "app/Modules/*/Models/**"
  - "app/Modules/*/Services/**"
  - "config/database.php"
  - "database/**"
---

# Database

## Postgres 16, MySQL 8.4 and MariaDB 11.4 behave the same

`trunk` runs on the three and the CI runs the suite on each.

- **Search with `whereLike` / `orWhereLike`.** It ignores case and distinguishes
  accents: `jose` finds `JOSE`, not `José`. A hand-written `ilike` is a SQL error
  outside Postgres. `zygma/tables` already searches through it; inside a filter's
  `->using()` you write it yourself.
- **The accent half of that contract is the `collation`** of `config/database.php`:
  `utf8mb4_0900_as_ci` on MySQL, `utf8mb4_uca1400_nopad_as_ci` on MariaDB.
  `BusquedaEnTablasTest` goes red there if it changes.
- **`=` and unique indexes differ**: MySQL and MariaDB ignore case (`Ana` = `ana`),
  Postgres does not. Write code that is correct under both.

To run the suite on MySQL from a Postgres checkout, see `.ai/rules/tests.md`.

## A domain model keys on UUID

Three pieces, together or not at all (R30, which also explains why):

```php
$table->uuid('id')->primary();   // migration
use HasUuids;                    // model
public ?string $id = null;       // Form object
```

`users`, the Spatie tables and the infrastructure tables stay on integers. Pick
`HasUlids` when the id is read aloud, typed by hand or copied in a URL.

`audits.auditable_id` and `media.model_id` are integers: before auditing a UUID
model or giving it media, migrate them to `uuidMorphs`. The `audits` of `zygma/trace`
already takes both kinds of id.

An audited model with `Archivable` also takes `SoftDeletesWithItsAudit` of that package,
which saves the change and its audit together. Both bring `delete()` and `restore()`, so
the `use` says which one wins: `Archivable::delete`, `SoftDeletesWithItsAudit::restore`.
`make:crud` writes it.

## Archive, delete, erase (R59)

A model with `Archivable` (columns `archived_at` and `softDeletes()`) has two ways out:

- `archive()` / `unarchive()`: it moves to “Archivados” and back.
- `delete()`: for good. It erases the row when nobody uses it, and marks `deleted_at`
  when somebody does. No query sees it again.

`make:crud` writes it. A model without archive takes `KeptWhileInUse` alone: `delete()`
throws while the record is in use. `arch:check` goes red when a used model has neither.

The foreign key says what the relation is, so choose it on purpose:

| In the migration | Means | Erasing the parent |
| --- | --- | --- |
| `constrained()` | the row **uses** the parent | refused: it stays, marked |
| `cascadeOnDelete()` | the row is **part of** the parent | goes with it |
| `nullOnDelete()` | the row can live without it | allowed |

- `belongsTo()` towards a model that is deleted takes `->withTrashed()`, or the invoice
  shows an empty customer. A select offers `Model::query()->current()`.
- A unique column ignores what was deleted, in the index and in the rule. An archived
  record keeps its value, because it can come back:

  ```php
  $table->smallInteger('alive')->nullable()->storedAs('case when deleted_at is null then 1 end');
  $table->unique(['folio', 'alive']);

  Rule::unique('billing_invoices', 'folio')->ignore($this->id)->withoutTrashed()
  ```

## A column that points to another business module (R27)

Ask first: **without that module in the product, would mine still make sense?**

| Answer | They are | What you write |
| --- | --- | --- |
| yes | **loose**, the default | the id without a foreign key, and a `usage.php` |
| no | **dependent** | a line in `module_dependencies` of `config/arch.php`, then `constrained()` |
| neither makes sense alone | **one module** | merge them |

- `usage.php` goes in the `Config/` of the module that uses the record: `return
  ['sales_customers' => ['billing_invoices.customer_id']];`, merged as `usage.{context}` in
  its provider. Without it, the customer is erased and nobody notices: `arch:check` points
  at the column.
- The dependency goes one way, never with `cascadeOnDelete()`. A new line in the list is a
  decision about the product: tell the user which module will need which.
- In the three cases the other module's models and tables stay private. Ask its
  `Contracts/`, listen to its `Events/` (R8, R11, R29).
- `Access` and `Platform` come with every product: `constrained()` towards them needs no
  line in the list. They are the base, so their own tables never point at a business module
  (R9).

## Polymorphic columns

They store the class name as text, so renaming a namespace orphans the rows in
silence. Every model that ends up in one has an alias in the morph map of its
module's provider.
