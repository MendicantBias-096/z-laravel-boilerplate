---
paths:
  - "app/Modules/*/Livewire/**"
  - "app/Modules/*/Resources/views/**"
  - "resources/css/**"
  - "resources/views/**"
---

# Screens

## Which component

The first one that covers the need:

1. **`x-zygma-*`** (`zygma/ui`). The catalogue is
   `vendor/zygma/ui/resources/boost/guidelines/core.blade.php`; the props are in the
   `@props` block of each file in `vendor/zygma/ui/resources/views/components`.
2. **`x-ts-*`** (TallStackUI v4), for what `zygma/ui` does not have. Its API is in
   the `tallstackui` MCP server. Existing screens keep theirs until someone works
   on them.
3. **A component of your own**, in the module.

Every listing uses `zygma/tables`: `docs/patterns/has-table.md`. Its pieces are the
`<x-ui.table.*>` components, in `vendor/zygma/tables/resources/views/components/ui`.
The buttons of a row that can be archived are `<x-ui.record-actions>`, and those of the
selection `<x-ui.record-bulk-actions>`. `null` in `:delete-permission` (and in the other
two) leaves a button out of one row.

A change to a package goes in its own repo and comes back here as a version. Both
packages paint with the `--ui-*` tokens of `resources/css/theme/_tokens.css`;
`TemaDePaquetesTest` names the one that is missing.

## The name, the logo and the tab icon

They are uploaded in Settings and read through `App\Modules\Platform\Services\Brand`.
On screen: `<x-app.brand-mark>` for the logo, and `<x-app.favicon />` in the head of
every layout. `config('app.name')` is what emails and two-factor codes use.

## Row actions take any kind of id

Integer keys satisfy both by accident, so a mistake shows up on the first UUID
table. `ClaveNoNumericaTest` covers it.

```php
public function archive(string|int $id): void    // it arrives as text
```

```blade
{{-- Livewire evaluates wire:click as an expression: a bare UUID is a syntax error --}}
wire:click="confirmDelete({{ \Illuminate\Support\Js::from($row->id) }})"
```

## Livewire

- The layout goes in the wrapper view, with the `title` of the browser tab. The
  component returns only its own view.
- A write goes through an Action, and its public method calls `authorize()` (R58).
- After saving: `$this->redirect(route('…'), navigate: true)`. Links between
  screens use `wire:navigate`.
- Notices: `$this->toast()->success('…')->send()`, with `->flash()` before a
  redirect, from the `Interactions` trait.
- Alpine is for what stays in the browser: toggles, focus, animation.

## Every screen declares its trail

In the module's `Routes/breadcrumbs.php`. The top bar reads it, and the root of the
trail carries the icon (`['icon' => 'lucide-users']`, the same as in
`config/menu.php`). `BarraSuperiorTest` names the screen that forgot it.
