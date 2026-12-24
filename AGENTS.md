<boilerplate-guidelines>
=== foundation rules ===

# Laravel Boilerplate Guidelines

This is a Laravel boilerplate project. These guidelines must be followed closely to ensure consistency across all development.

## Stack & Versions

- **php** — 8.5+
- **laravel/framework** — v13
- **livewire/livewire** — v4
- **zygma/ui** — v0.3 (house components, `x-zygma-*`)
- **zygma/tables** — v0.2 (every listing)
- **tallstackui/tallstackui** — v4
- **spatie/laravel-permission** — v8
- **spatie/laravel-medialibrary** — v11
- **diglactic/laravel-breadcrumbs** — v10
- **sentry/sentry-laravel** — v4
- **laravel/boost** — latest (dev)
- **tailwindcss** — v4
- **alpinejs** — v3

## Conventions

- Follow existing code conventions in sibling files before writing new code.
- Check for existing components to reuse before creating new ones.
- Never use `->layout()` in Livewire `render()` methods — layout is set in the wrapper view.
- Never point routes directly to Livewire classes — always use `fn () => view(...)`.
- All Livewire component classes live inside their module: `App\Modules\{Context}\Livewire\{Resource}\{Name}.php`.
- Never use `env()` outside of config files — always use `config('key')`.

=== ddev rules ===

# Development Environment — DDEV

This project runs on DDEV. All PHP/Composer/Artisan commands must be prefixed with `ddev`.

## Common Commands

```bash
ddev start                        # Iniciar entorno
ddev stop                         # Detener entorno
ddev ssh                          # Entrar al contenedor
ddev exec php artisan {cmd}       # Artisan command
ddev composer require {pkg}       # Instalar paquete PHP
ddev exec php artisan migrate     # Migraciones
ddev exec php artisan db:seed     # Seeders
```

## Frontend

```bash
ddev bun run dev      # Vite en modo desarrollo
ddev bun run build    # Compilar assets para producción
```

If the user doesn't see frontend changes, they may need to run `ddev bun run build` or `ddev bun run dev`.

## URLs

The project is available at the DDEV-configured URL. Check `.ddev/config.yaml` for the exact domain.

## Database engines: Postgres 16 and MySQL 8.4

The boilerplate runs on both, and CI runs the suite on each
(`Tests (Postgres 16)`, `Tests (MySQL 8.4)`). `trunk` ships Postgres; a project
picks its engine once, when it is instantiated (step 5 below). MariaDB is out:
the MySQL collation below does not exist there.

Code that reaches `trunk` behaves the same on both engines:

- **Search with `whereLike` / `orWhereLike`.** It compiles to `ilike` on
  Postgres and `like` on MySQL, and on both it ignores case and distinguishes
  accents: `jose` finds `JOSE`, not `José`. A hand-written `ilike` is a SQL
  error on MySQL. `zygma/tables` searches through it; inside a filter's
  `->using()` you write it yourself.
- **The MySQL collation is `utf8mb4_0900_as_ci`** (`config/database.php`); the
  accent half of that contract depends on it. Laravel's stock
  `utf8mb4_unicode_ci` makes `jose` = `José` and `ñ` = `n`.
  `BusquedaEnTablasTest` goes red on MySQL if it changes.
- **`=` and unique indexes still differ by engine**: MySQL ignores case
  (`Ana` = `ana`), Postgres does not. Write code that is correct under either.

To see the suite on MySQL from a Postgres checkout, before pushing:

```bash
cp .ddev/docker-compose.mysql.yaml.example .ddev/docker-compose.mysql.yaml   # once
ddev restart                                                                 # once
ddev exec 'DB_CONNECTION=mysql DB_HOST=mysql DB_PORT=3306 DB_USERNAME=testing DB_PASSWORD=testing php artisan test --compact'
```

`ddev exec php artisan test --compact` keeps running it on the project's own
engine: `phpunit.xml` fixes the database (`laravel_testing`), never the engine.

## Instantiating this boilerplate as a new project

Copying the folder is not enough — these values stay pointed at the boilerplate
and cause silent breakage. Do steps 1 to 4 before the first `ddev start`; step
5 is that first start:

1. **`.ddev/config.yaml`** — `name:` _and_ every value under `web_environment`
   (`APP_URL`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `REVERB_HOST`,
   `VITE_*`). DDEV exports these as real container env vars and **they win over
   `.env`**, so a stale `APP_URL` here silently poisons every generated URL
   while `.env` looks correct. On MySQL the three `DB_*` names come from the
   overlay of step 5 and need no renaming.
2. **`.ddev/traefik`** — delete it, and reassign the ports in
   `config.local.yaml`, or `ddev-router` fails against the other projects.
3. **`hooks.post-stop`** — rewrites `.env` with Herd values on every
   `ddev stop`. Drop it unless the project actually runs under Herd.
4. **`.env`** — copy from `.env.example`, the only template, not from another
   project.
5. **Database engine** — Postgres 16 or MySQL 8.4. Run one block, in order.
   Both end with the schema migrated and with `laravel_testing`, the database
   the suite uses.

   Postgres (what `trunk` ships). First rename the database and role in
   `.ddev/docker-compose.db.yaml` to match `web_environment`: the `db`
   container creates them on its first start.

   ```bash
   ddev start
   ddev composer install
   ddev bun install && ddev bun run build
   ddev exec php artisan key:generate
   ddev exec -s db 'PGPASSWORD="$POSTGRES_PASSWORD" psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "CREATE DATABASE laravel_testing"'
   ddev exec php artisan migrate --seed
   ```

   MySQL. The overlay switches the engine and points `DB_*` at what DDEV
   creates by itself on MySQL (database, user and password `db`). Commit
   `.ddev/config.mysql.yaml`.

   ```bash
   cp .ddev/config.mysql.yaml.example .ddev/config.mysql.yaml
   rm .ddev/docker-compose.db.yaml
   ddev start
   ddev composer install
   ddev bun install && ddev bun run build
   ddev exec php artisan key:generate
   ddev mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS laravel_testing; GRANT ALL ON laravel_testing.* TO 'db'@'%';"
   ddev exec php artisan migrate --seed
   ```

   Changing engine after that first start destroys the database:
   `ddev delete -O`, swap the files, and run the block again.

=== laravel/core rules ===

# Laravel Conventions (project-specific)

- Use Eloquent models and relationships before suggesting raw queries.
- Avoid `DB::` — prefer `Model::query()`.
- Prevent N+1 problems with eager loading.
- Use Form Request classes for validation — never inline validation in controllers.
- Use queued jobs with `ShouldQueue` for time-consuming operations.

## Model keys: UUID for domain models

**A new domain model keys on UUID.** Three pieces that change together or not
at all:

```php
$table->uuid('id')->primary();   // migration
use HasUuids;                    // model
public ?string $id = null;       // Form object
```

A new module sets all three. Integer and ULID keys also work —
see below — but UUID is what a new module gets unless there is a reason.

**What stays on integers**, deliberately: `users`, `roles` and everything from
Spatie, plus the infrastructure tables (`jobs`, `cache`, `sessions`,
`personal_access_tokens`). Changing those buys nothing and breaks third-party
packages that expect an integer key.

### Why UUID and not the integer

The evidence is in the projects, not in taste. In dayacount, **55 of 65 tables
use UUID** — and the 10 integer ones are exactly the tables inherited from this
boilerplate. Every table anyone wrote by hand chose UUID.

A default that gets overridden on its first use is not a default, it is a toll.
So the boilerplate now ships the format its own projects already pick.

What that format buys, concretely:

- **Ids stop being enumerable.** `/facturas/1` and `/facturas/2` leak how many
  records exist and invite walking the range. A UUID does not.
- **They can be generated outside the database** — in a job, in a queued import,
  in a client — without a round trip to get the id back.
- Laravel's `HasUuids` emits **UUID v7**, which is ordered by time, so it does
  not fragment the index the way a v4 would.

The costs are real and accepted: 36 characters instead of a handful, uglier in
logs and URLs, and slightly heavier indexes and joins.

### All three formats are supported

Integer, UUID (`HasUuids`) and ULID (`HasUlids`) all work with no configuration:
the row actions in `App\Traits\Livewire\HasSoftDeletes` type the id as
`string|int`, and `<x-ui.table.actions>` sends it to the browser through
`Js::from()`. Covered by `app/Modules/Access/Tests/Feature/Users/ClaveNoNumericaTest.php` —
reverting either half turns it red, which is the point: it used to be possible
to break both and keep the suite green.

**Two rules when you write your own row actions.** Integer keys satisfy both by
accident, so a mistake only surfaces on the first non-numeric table:

```php
// Type ids as string|int, never int. They arrive as text from the browser.
public function softDelete(string|int $id): void
```

```blade
{{-- Send the id through Js::from(), never interpolated bare. Livewire
     evaluates wire:click as an expression, so a bare UUID dies in a
     SyntaxError before it leaves the browser. --}}
wire:click="confirmDelete({{ \Illuminate\Support\Js::from($row->id) }})"
```

Pick ULID over UUID when the id is going to be read aloud, typed by hand or put
in a URL people copy: same properties, 26 characters, no hyphens.

## Laravel 12 Structure

- Middleware is configured in `bootstrap/app.php` via `Application::configure()->withMiddleware()`.
- `bootstrap/app.php` registers middleware, exceptions, and routing files.
- `bootstrap/providers.php` contains service providers.
- Console commands in `app/Console/Commands/` are auto-registered.

=== architecture rules ===

# Project Architecture

**The architecture rules live in `docs/ARCHITECTURE_RULES.md`.** 58 numbered,
citable rules (R1–R58) covering module boundaries, data ownership, migrations,
authorization, queues and code form. Read it before designing anything new, and
cite rules by ID in review ("this violates R13"). It is also served in-app at
`/docs`.

The structure below **is** the one the rules describe: the migration to
`app/Modules/` is done. What is not done yet is named at the end.

## Modules

Two platform modules that every product inherits (R5):

| Module | What lives there |
| --- | --- |
| `Access` | identity: users, roles, permissions, profiles, authentication |
| `Platform` | configuration, notifications, shared UI pieces and validation rules |

Business modules go alongside them and prefix their URLs (`/billing/invoices`);
platform modules do not (`/users`, not `/access/users`).

## Layout of a module

```
app/Modules/{Context}/
├── Contracts/              public (R8): interfaces, their DTOs and exceptions
├── Events/                 public (R8)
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

Folders are **by type, not by layer**: a notification goes in `Notifications/`
and there is nothing to decide. The list is closed — `scripts/arch-lint.sh`
checks it (R6), so a new type is added there and to R6, not invented in a
module.

## Three-Layer Convention

Unchanged, only namespaced:

```
Route        →  Route::view('/users', 'access::users.index')   never a Livewire class
Wrapper      →  Resources/views/users/index.blade.php          <x-layouts.app> + @livewire(...)
Component    →  Resources/views/users/_index.blade.php         actual HTML, no layout
Livewire     →  Livewire/Users/Table.php                       returns view('access::users._index')
```

The top bar says where you are, and it reads it from the trail: **every screen
declares its own in `Routes/breadcrumbs.php`**, and the root of the trail
carries the icon (`['icon' => 'lucide-users']`, the same as in
`config/menu.php`). The wrapper passes only `title`, for the browser tab, and
never renders the trail itself. `BarraSuperiorTest` walks the routes and names
the screen that forgot it.

## Naming Conventions

Names are in English: classes, methods, variables, files. Comments and docs are
in Spanish. What a person reads on screen comes from the module's
`Resources/lang/{es,en}`, never from the code; `TranslationsTest` goes red when a
key is missing in either language.

| Element | Convention | Example |
| --- | --- | --- |
| Livewire namespace | `App\Modules\{Context}\Livewire` | `App\Modules\Access\Livewire\Users` |
| View / component | `{context}::{resource}.{name}` | `access::users.index` |
| Route name | `{context}.{resource}.{action}` | `access.users.index` |
| Route file | `app/Modules/{Context}/Routes/web.php` | — |
| URL | kebab-case, no prefix for platform | `/users` |
| Table | `{context}_{plural}` | `access_profiles` |
| Permission | `{context}.{resource}.{action}` in English | `access.users.view` |

## What a module ServiceProvider must register

Laravel discovers by path convention, and inside a module that convention no
longer applies. Each provider declares: migrations, views, translations,
routes, breadcrumbs, config, Livewire namespace, morph map and console
commands. Policies are the one exception — `Gate::guessPolicyName()` finds
them. The provider itself goes in `bootstrap/providers.php`.

Two traps worth knowing, both silent:

- **Livewire** components are registered with `addNamespace`, not
  `addLocation`: the latter derives the name by trimming the prefix, so two
  modules with the same subfolder produce the same name and the first one
  registered wins, without an error.
- **Polymorphic columns** (`model_type`, `notifiable_type`, …) store the FQCN
  as text, so renaming a namespace silently orphans those rows. A morph map
  keeps an alias in the database instead. `php artisan access:migrate-morph-types`
  rewrites rows written before the map existed.

## The README of a module

Purpose and decisions are written by hand. Contracts, events, tables and
dependencies are read from the code: `php artisan module:sync-docs` writes them
between the `arch:auto` marks, and `arch:check` fails when they are out of date
(R4). `make:module` and `make:crud` already run it.

## Still pending

`php artisan arch:check` ends with the rules that nothing verifies yet
(`sin verificar`, declared in `ArchCheck::PENDING` with what each one needs),
and fails when a rule announces a verifier that does not exist. Those and the
ones marked `guideline` are yours to check by reading.

On MySQL, `arch:check` skips R27, R30 and R32: its schema queries are
Postgres-only, and it reports the skip as `sin base de datos` with exit code 0
(ZBLP-30). Until that lands, those three are checked on Postgres only.

=== crud generation ===

# CRUD Generation

**One command writes the whole CRUD.** Start every new resource with it, then
edit what it wrote:

```bash
ddev exec php artisan make:crud Billing Invoice --es=factura/facturas \
  --module-es=Facturación --icon=lucide-receipt --migrate --no-interaction \
  --fields="folio:string, total:money, due_at:date?=Vence, status:enum(draft=Borrador/paid=Pagada)=Estado"
```

It creates the module when it is new, then the migration, model, Policy, DTO,
`Save{Model}` action, enums, factory, seeder, Form object, listing, screens,
routes, trail, permissions, menu entry, `es`/`en` texts and the tests. `--migrate` creates the table and hands out the
permissions; without it, run `migrate` and `roles:sync`. `make:module` creates
an empty module.

Before running it, ask the user for:

- Module and model, in English (`Billing`, `Invoice`)
- Spanish name, singular and plural
- Fields. Syntax: `name:type?=Label`; `?` makes it optional. Types are `string`,
  `text`, `email`, `integer`, `decimal`, `money` (stored in cents), `date`,
  `boolean` and `enum(value=Label/…)`. The first one names the record on screen:
  a required `string` or `email`

What you add by hand, when the resource needs it:

- **Relations.** Write the `foreignUuid` column, the relation and its select.
- **Rules about one record** (its owner, its state) go in the generated Policy,
  which starts out checking only the permission. Routes, form, action, archive
  and restore all ask it (R39).
- **English texts** of the fields: they are derived from the column names.
- **Auditing or media.** `audits.auditable_id` and `media.model_id` are integers:
  a UUID model needs them migrated to `uuidMorphs` first.

The command refuses to overwrite: rerunning it on an existing model writes
nothing. Changed a stub in `stubs/module` or `stubs/crud`?
`ddev exec scripts/probar-generador.sh` generates a sample, runs every check on
it and removes it. CI runs it on both engines.

=== livewire/core rules ===

# Livewire 4

- Livewire components are reactive PHP classes — no JavaScript needed for server-driven interactions.
- Use Alpine.js only for pure client-side behavior (toggles, local state, animations).
- State lives on the server; validate and authorize in actions.
- Use `wire:navigate` for SPA-like navigation between pages.
- Use `wire:loading` and `wire:loading.class` for loading states — never `display:none` hacks.
- Livewire Form objects (`extends Form`) handle validation and persistence for forms.
- Use `$this->redirect(route('...'), navigate: true)` after save actions.

## Component Structure

```php
namespace App\Modules\{Context}\Livewire\{Resource};

use Livewire\Component;
use TallStackUi\Traits\Interactions;

class Index extends Component
{
    use Interactions;

    public function render()
    {
        return view('app.{domain}.{module}._index');
    }
}
```

=== components rules ===

# Choosing a component

Take the first one that covers the need:

1. **`x-zygma-*`** (`zygma/ui`). The catalogue is
   `vendor/zygma/ui/resources/boost/guidelines/core.blade.php`; the props are in
   the `@props` block of each file in `vendor/zygma/ui/resources/views/components/`.
2. **`x-ts-*`** (TallStackUI), for what `zygma/ui` does not have yet. Existing
   screens keep theirs until someone works on them.
3. **A component of your own** in the module.

**Every listing uses `zygma/tables`**: read `docs/patterns/has-table.md` before
writing one.

Both packages paint with the `--ui-*` tokens of
`resources/css/theme/_tokens.css`. `TemaDePaquetesTest` goes red when one with
no fallback is missing, or when `.dark` lacks one whose fallback is a fixed
colour: that fallback is the light theme's. A change to a package goes in its canon (`daya-ui`, `dayatables`) and comes
back here as a new version.

=== tallstackui/core rules ===

# TallStackUI v4

TallStackUI covers what `zygma/ui` does not have yet (see Choosing a component).

## Available Components (prefix: x-ts-)

- `x-ts-input` — text inputs with label and error display
- `x-ts-card` — content cards with optional header/footer slots
- `x-ts-button` — buttons with loading states
- `x-ts-select.styled` — select con búsqueda y opciones array
- `x-ts-select.native` — select HTML nativo
- `x-ts-modal` — modal dialogs
- `x-ts-toast` — toast notifications (via `$this->toast()->success(...)`)
- `x-ts-badge` — status badges

## Toast Notifications

```php
// In Livewire component (requires Interactions trait)
$this->toast()->success('Título', 'Mensaje')->send();
$this->toast()->success('Éxito', 'Guardado')->flash()->send(); // persists after redirect
$this->toast()->error('Error', 'Mensaje')->send();
```

=== permissions rules ===

# Roles & Permissions (Spatie)

- Use `spatie/laravel-permission` for all authorization.
- Gate checks use `@can('permission-name')` in Blade or `$this->authorize('permission-name')` in Livewire.
- Route-level protection uses `->middleware('permission:{context}.{resource}.view')`.

**Each module declares its own permissions** in `Config/permissions.php`, and a
package does the same from its provider. Nothing in Access changes:

```php
return [
    'icon' => 'lucide-receipt',
    'resources' => [
        'invoices',                    // view, create, update, delete, restore
        'credit-notes' => ['view'],    // only these
    ],
];
```

```php
// {Context}ServiceProvider::register()
$this->mergeConfigFrom(__DIR__.'/Config/permissions.php', 'permissions.billing');
```

- `delete` is the archive action: it sends the record to the trash, and
  `restore` brings it back. A model without `SoftDeletes` lists its verbs and
  leaves `restore` out.
- The names on screen come from the module's `lang/{es,en}/permissions.php`:
  `group`, `resources.{resource}`, `verbs.{verb}` for a verb of its own, and
  `descriptions.{resource}.{verb}`, nested, never `'invoices.view' =>`.
- A notification the module sends goes in its `Config/notifications.php` (who gets
  it, by which channel), merged into `notifications.events`. Copy Access.
- `config('roles')` holds the sum. The admin role gets every permission; other
  roles get theirs on the Roles screen.
- Run `php artisan roles:sync` after adding one to an installed project.

=== laravel/ai rules (install first: ddev composer require laravel/ai) ===

# Laravel AI SDK

> **Not installed by default.** Install with `ddev composer require laravel/ai` before using any AI feature.
> No branch ships it pre-installed — `feature/ia` is stale pre-squash history (66 commits behind
> `trunk`, never had `laravel/ai` in `composer.json`); do not branch off it.
> What _is_ here by default: `laravel/mcp` plus the introspection server in `app/Mcp` (see below).

Use `laravel/ai` when the user needs AI features: agents, embeddings, image generation, audio, or RAG.

## Agents

```php
use function Laravel\Ai\{agent};

// Anonymous agent (quick)
$response = agent(instructions: 'You are a helpful assistant.')->prompt($input);

// Class-based agent
php artisan make:agent MyAgent
php artisan make:tool MyTool
```

## Key patterns

```php
// Prompt
$response = (new MyAgent)->prompt('...');
return (string) $response;

// Stream (for HTTP responses)
return (new MyAgent)->stream('...')->usingVercelDataProtocol();

// Queue (background)
(new MyAgent)->queue('...')->then(fn ($r) => ...)->catch(fn ($e) => ...);

// Embeddings
$embeddings = Str::of('text')->toEmbeddings();

// Image
$path = Image::of('description')->landscape()->generate()->store();
```

## Rules

- Always use `#[Provider(Lab::Anthropic)]` and `#[Model('claude-opus-4-8')]` attributes unless the user specifies otherwise. Never hardcode a model ID from memory — a stale one fails at runtime with a 404, not at boot. Check the current IDs first (the `claude-api` skill lists them).
- `config/ai.php` ships with `'default' => 'openai'`. Publish it (`vendor:publish --tag=ai-config`) and switch the default to `anthropic`, or every call without an explicit provider hits the wrong lab.
- Use `RemembersConversations` trait for multi-turn conversation persistence.
- Use `HasTools` + `tools()` method to give agents access to app data.
- Use `SimilaritySearch` tool for RAG patterns — don't build custom vector search unless needed.
- Always test with `MyAgent::fake()` — never call real AI in tests. `fake()` returns the gateway; the assertions (`assertAgentWasPrompted`, …) live on the `Ai` facade.

=== laravel/mcp rules ===

# Laravel MCP

Use `laravel/mcp` when exposing app functionality to external AI clients.
Activate the `mcp-development` skill (installed by Boost) for guided generation.

## Key commands

```bash
ddev exec php artisan make:mcp-server {Name}
ddev exec php artisan make:mcp-tool {Name}
ddev exec php artisan make:mcp-resource {Name}
ddev exec php artisan make:mcp-prompt {Name}
ddev exec php artisan vendor:publish --tag=ai-routes   # creates routes/ai.php
```

## Rules

- Register servers in `routes/ai.php` (published via vendor:publish).
- Use `Mcp::local()` for CLI agents (Claude Code), `Mcp::web()` for remote HTTP clients.
- Always annotate tools with `#[Description('...')]`.
- Validate all inputs inside `handle()` with `$request->validate([...])`.
- Prefer `Response::structured()` over text when returning data.

=== laravel/boost rules ===

# Laravel Boost

**Always use Laravel Boost MCP tools first** for any database, schema, route, config, or app introspection task. Never use manual `ddev exec php artisan tinker` commands when a Boost tool can do the job — Boost avoids shell escaping issues and returns structured data.

The `.mcp.json` in this project points to `php artisan boost:mcp` via DDEV. Update with `ddev exec php artisan boost:update`.

`.mcp.json` holds only this project's servers. One that needs a token or suits one person (Sentry, Context7) goes in that person's own configuration: `claude mcp add --scope user`.

The two local servers need `ddev start` first, and answer only from the main checkout: DDEV registers the project once, so inside a git worktree they fail to connect.

=== boilerplate mcp ===

# Boilerplate MCP Server

The project includes its own MCP server (`boilerplate`), for what no single file says. The modules are read directly: `ls app/Modules`, and each one's `README.md` says what it is for and what it exposes.

## Available Tools

- **ListPermissions** — Lists all roles, permissions, and assignments, the ones every module declares included (`config('roles')`).
- **GetMenuStructure** — Returns the sidebar menu structure from `config/menu.php`.

## When to use

- Before creating a new module or CRUD — check the permissions that exist.
- Before adding menu entries — inspect the current menu structure.

</boilerplate-guidelines>

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application running on PHP 8.5. You are an expert with the Laravel ecosystem. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `bun run build`, `bun run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists (settled decisions, non-obvious traps, standing constraints). Framework and package guidelines that only apply to specific paths (testing, frontend, components) also live there, under `.ai/rules/boost` — this is not just recorded decisions, it is load-bearing guidance you have not seen inline. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.
- Record a rule with `record-rule` only when the user explicitly asks for one. Instructions for the work at hand are not rules, no matter how emphatic: "remove this typo", "use X here" are work to do, not rules to record. Never record a rule on your own initiative, as a byproduct of a change, or to summarize what you just did. When the user does ask, pass a `glob` (e.g. `app/Http/Controllers/**`), a short `title`, and a few-line `note`. Use `record-rule` rather than your native memory or notes tool, because native memory is personal and session-scoped, while only `.ai/rules` is shared with the team and persists in the repo.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Follow existing application Enum naming conventions.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.
- Activate the `deploying-to-cloud` skill whenever deploying to Laravel Cloud, configuring Cloud environments or resources, using the Cloud CLI, or troubleshooting Cloud deployments.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `bun run build` or ask the user to run `bun run dev` or `composer run dev`.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
