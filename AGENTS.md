# Laravel Boilerplate

The base that new products are copied from: Laravel 13, Livewire 4 and Tailwind 4,
with the house packages `zygma/ui` (components, `x-zygma-*`) and `zygma/tables`
(listings). What reaches `trunk` has to hold for every product, on Postgres 16,
MySQL 8.4 and MariaDB 11.4.

## Read before you start

| You are about to… | Read |
| --- | --- |
| edit or plan a change to any file | `.ai/rules/index.md`, and every rule file whose glob matches the path |
| design something new, or review | `docs/ARCHITECTURE_RULES.md`: 59 rules, cited by number ("this violates R13") |
| make one business module use another: an id, a key, a question | R27 in `docs/ARCHITECTURE_RULES.md`: loose, dependent or one module |
| write a listing | `docs/patterns/has-table.md` |
| encrypt a column, or store private files | `docs/patterns/README.md` |
| start a product from this repo, or choose its database engine | `docs/INSTALACION.md` |
| build for one company with several branches or departments | `docs/patterns/company-and-branches.md`, before the first `migrate` |

The rules above hold the detail. This file holds what every task needs.

## Commands

PHP, Composer and Bun run inside DDEV:

```bash
ddev start
ddev exec php artisan {command} --no-interaction
ddev exec php artisan test --compact --filter={name}
ddev exec vendor/bin/pint --dirty
ddev bun run build            # or `dev`: without it the browser keeps the old styles
scripts/check.sh              # everything the CI runs, about a minute
```

- `scripts/check.sh` passes before a change is done. `--list` names its steps and
  `scripts/check.sh pint phpstan` runs only those.
- `web_environment` in `.ddev/config.yaml` wins over `.env`.
- DDEV knows only the main checkout. From a git worktree, `scripts/check.sh` finds
  its way; the rest is `ddev exec -d /var/www/html/{path of the worktree} …`, run
  from the main checkout. In there git does not work, so Pint takes paths instead
  of `--dirty`, and the local MCP servers do not connect.

## Modules

All product code lives in `app/Modules/{Context}`. Two come with every product
(R5): `Access` (users, roles, permissions, profiles, sign-in) and `Platform`
(settings, notifications, shared screen pieces, validation rules). Business
modules go beside them. Each one's `README.md` says what it is for and what it
exposes.

```
app/Modules/{Context}/
├── Contracts/  Events/     the public side (R8): interfaces, their DTOs, exceptions
├── Models/  Actions/  Data/  Enums/  Exceptions/  Http/
├── Listeners/  Observers/  Rules/  Services/  Traits/
├── Notifications/  Policies/  Jobs/  Console/  Livewire/
├── Database/{Migrations,Seeders,Factories}
├── Resources/{views,lang}
├── Config/  Routes/{web,breadcrumbs}.php
├── Tests/{Unit,Feature}
├── {Context}ServiceProvider.php
└── README.md
```

Folders are by type, not by layer, and the list is closed (R6).

A screen has three layers:

```
Route      Route::view('/users', 'access::users.index')    the wrapper, never the class
Wrapper    Resources/views/users/index.blade.php           <x-layouts.app> + @livewire(...)
Component  Resources/views/users/_index.blade.php          the HTML, without layout
Livewire   Livewire/Users/Table.php                        returns view('access::users._index')
```

| Element | Convention | Example |
| --- | --- | --- |
| Livewire namespace | `App\Modules\{Context}\Livewire\{Resource}` | `App\Modules\Access\Livewire\Users` |
| View, component | `{context}::{resource}.{name}` | `access::users.index` |
| Route name | `{context}.{resource}.{action}` | `access.users.index` |
| URL | kebab-case; business modules prefix theirs | `/users`, `/billing/invoices` |
| Table | `{context}_{plural}` | `access_profiles` |
| Permission | `{context}.{resource}.{action}` | `access.users.view` |

Names are in English: classes, methods, variables, files. Comments and docs are in
Spanish. What a person reads on screen comes from the module's
`Resources/lang/{es,en}`; `TranslationsTest` goes red when a key is missing.

## A new resource: `make:crud`

One command writes the whole CRUD: module if new, migration, model, Policy, DTO,
action, enums, factory, seeder, form, listing, screens, routes, trail,
permissions, menu entry, `es`/`en` texts and tests. Start every resource with it,
then edit what it wrote.

```bash
ddev exec php artisan make:crud Billing Invoice --es=factura/facturas \
  --module-es=Facturación --icon=lucide-receipt --migrate --no-interaction \
  --fields="folio:string, total:money, due_at:date?=Vence, status:enum(draft=Borrador/paid=Pagada)=Estado"
```

Ask the user first for what the request leaves open: module and model in English,
the Spanish name in singular and plural, and the fields.

- **Field syntax**: `name:type?=Label`; `?` makes it optional. Types: `string`,
  `text`, `email`, `integer`, `decimal`, `money` (stored in cents), `date`,
  `boolean`, `enum(value=Label/…)`. The first one names the record on screen: a
  required `string` or `email`.
- `--migrate` creates the table and hands out the permissions. Without it, run
  `migrate` and `roles:sync`.
- With `zygma/trace` configured, every change of the model is recorded, and a record can
  never be erased. Ask the user; `--untraced="why not"` leaves it out and writes the reason
  in the provider. One or the other: the acceptance battery goes red on an undecided model.
- It never overwrites. `make:module` creates an empty module.

By hand, when the resource needs it:

- **Relations**: the `foreignUuid` column, the relation and its select. The key decides
  what happens on delete (R59): `constrained()` means *uses it*, and then the parent
  stays in the database, marked; `cascadeOnDelete()` means *is part of it*. Towards a
  model that is deleted, `belongsTo()` takes `->withTrashed()`. Towards another business
  module, R27 first.
- **Rules about one record** (its owner, its state): in the generated Policy, which
  starts out checking only the permission. Routes, form, action, archive and
  delete all ask it (R39). The buttons of a row look only at the permission: hide
  them in the listing too.
- **A unique field**: the index and the rule, ignoring what was deleted
  (`.ai/rules/database.md`). The generated test of the action saves the same data twice, so give it another value.
- **English texts** of the fields: they are derived from the column names.
- **Auditing without `zygma/trace`, or media**: see `.ai/rules/database.md` first, the ids
  do not fit.

## Tools

- **Laravel Boost** (`laravel-boost`): `search-docs` before using an API of the
  Laravel ecosystem, `database-schema` before a migration or a model,
  `database-query` to read data, `browser-logs` for the browser's errors,
  `get-absolute-url` before giving a link.
- **`boilerplate`**: `ListPermissions` and `GetMenuStructure`, for what no single
  file says.
- **Skills** in `.claude/skills`: use the one of the area you are working in. The
  folder is not versioned; when it is missing, `ddev artisan boost:update
  --no-discover --no-interaction` writes it.

## Ask first

- A new dependency, or a new major version of one.
- A new folder at the root, or a new type of folder in a module.
- A documentation file nobody asked for.
- An exception to an architecture rule: its owner is always a person.

## What the checks do not see

`php artisan arch:check` ends with the rules nothing verifies yet (`sin
verificar`), and the ones marked `guideline` in the document have no verifier
either. Those are yours to check by reading.
