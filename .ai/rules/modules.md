---
paths:
  - "app/Modules/*/*ServiceProvider.php"
  - "app/Modules/*/Config/**"
  - "app/Modules/*/README.md"
  - "app/Modules/*/Routes/**"
  - "bootstrap/**"
  - "config/menu.php"
  - "stubs/**"
---

# Wiring a module

## What its provider registers

Laravel discovers by path, and inside a module those paths do not apply. The
provider declares migrations, views, translations, routes, breadcrumbs, config,
the Livewire namespace, the morph map and the console commands, and is listed in
`bootstrap/providers.php`. Policies are found on their own.

Register Livewire with `addNamespace`. With `addLocation`, two modules that share a
subfolder get the same component name, and the first one wins without an error.

Middleware, exceptions and route files are set in `bootstrap/app.php`.

## Permissions

Each module declares its own in `Config/permissions.php`, and a package does it
from its provider. Nothing in `Access` changes.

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

- `delete` sends the record to the trash and `restore` brings it back. A model
  without `SoftDeletes` lists its verbs and leaves `restore` out.
- The names on screen are in the module's `permissions.php` language files:
  `group`, `resources.{resource}`, `verbs.{verb}` for a verb of its own, and
  `descriptions.{resource}.{verb}`, nested.
- A route is protected with `->middleware('permission:{context}.{resource}.view')`,
  and a record with its Policy (R39).
- The admin role gets every permission; the others get theirs on the Roles screen.
  In an installed project, run `php artisan roles:sync` after adding one.

A notification the module sends goes in its `Config/notifications.php` (who gets it,
by which channel), merged into `notifications.events`. `Access` has an example.

## Its README

Purpose and decisions are written by hand. `php artisan module:sync-docs` writes the
rest from the code, between the `arch:auto` marks, and `arch:check` fails when it is
out of date (R4). `make:module` and `make:crud` already run it.

## The generator

After changing a stub in `stubs/module` or `stubs/crud`, run
`ddev exec scripts/probar-generador.sh`: it generates a sample, runs every check on
it and removes it.
