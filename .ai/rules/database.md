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

## Postgres 16 and MySQL 8.4 behave the same

`trunk` runs on both and the CI runs the suite on each.

- **Search with `whereLike` / `orWhereLike`.** On both engines it ignores case and
  distinguishes accents: `jose` finds `JOSE`, not `José`. A hand-written `ilike` is
  a SQL error on MySQL. `zygma/tables` already searches through it; inside a
  filter's `->using()` you write it yourself.
- **The MySQL collation is `utf8mb4_0900_as_ci`**, in `config/database.php`: the
  accent half of that contract depends on it. `BusquedaEnTablasTest` goes red on
  MySQL if it changes.
- **`=` and unique indexes differ**: MySQL ignores case (`Ana` = `ana`), Postgres
  does not. Write code that is correct under either.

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
model or giving it media, migrate them to `uuidMorphs`.

## Polymorphic columns

They store the class name as text, so renaming a namespace orphans the rows in
silence. Every model that ends up in one has an alias in the morph map of its
module's provider.
