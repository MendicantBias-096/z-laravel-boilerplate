# HasTable

**Código canónico:** `Zygma\Tables\Concerns\HasTable`, del paquete `zygma/tables`
**Stack:** Livewire 4 · `zygma/tables`
**Ejemplo en el repo:** `app/Modules/Access/Livewire/Users/Table.php` y su vista

## Problema que resuelve

Búsqueda, orden, filtros, paginación y conteos de una tabla salen de una sola
declaración de columnas. El motor vive en el paquete: una mejora llega a cada
producto con `composer update zygma/tables`, sin copiar archivos entre proyectos.

## Cuándo usarlo

- Cualquier listado de un módulo.

## Cuándo NO usarlo

- Una tabla fija de pocas filas, sin búsqueda ni orden: basta `<x-zygma-table>`
  con sus `headers` y `rows`, sin el trait.

## Uso

```php
use Zygma\Tables\Column;
use Zygma\Tables\Concerns\HasTable;
use Zygma\Tables\Filter;

class Table extends Component
{
    use HasTable;

    public string $filterEmail = '';

    protected function columns(): array
    {
        return [
            Column::make('Usuario', 'username')->sortable()->searchable(),
            Column::make('Nombre', 'name')->searchable(
                fn (Builder $query, string $term) => $query
                    ->orWhereHas('profile', fn (Builder $profile) => $profile->whereLike('first_name', "%{$term}%")),
            ),
            Column::make('Permisos', 'permissions_count')->counts('permissions')->cell(),
            Column::action('Acciones'),
        ];
    }

    protected function filters(): array
    {
        return [
            Filter::make('Correo', 'email')
                ->using(fn (Builder $query, string $email) => $query->whereLike('email', "%{$email}%")),
        ];
    }

    protected function defaultSort(): array
    {
        return ['column' => 'username', 'direction' => 'asc'];
    }

    public function pageName(): string
    {
        return 'users-page';
    }

    public function render(): View
    {
        return view('access::users._index', [
            'headers' => $this->headers(),
            'users' => $this->paginateTable($this->applyTable(User::query())),
        ]);
    }
}
```

```blade
<div x-data="{ showFilters: false }">
    <x-ui.table.toolbar filters :active="$this->activeFilterCount()" />

    <x-ui.table.filters :active="$this->activeFilterCount()">
        <x-ui.table.filter-input label="Correo" wire:model.live.debounce.400ms="filterEmail" />
    </x-ui.table.filters>

    <x-zygma-table :headers="$headers" :rows="$users" :sort="$sort" striped>
        @cell('permissions_count', $row)
            <x-ts-badge :text="$row->permissions_count" color="blue" />
        @endcell
    </x-zygma-table>

    <x-ui.table.footer :rows="$users" entity="usuarios" />
</div>
```

El resto de la API (edición en celda, selección, exportar, totales) está en
`vendor/zygma/tables/README.md` y en los PHPDoc de `Column` y `Filter`.

## Gotchas

- **Declara `pageName()` en cada tabla.** El paquete lo deduce del nombre de la
  clase, y aquí todas se llaman `Table`: sin él, dos tablas en una pantalla
  comparten la página.
- **Cada filtro lee una propiedad pública `$filter{Clave}`**: `Filter::make(…, 'email')`
  busca `$filterEmail`. Sin ella, `applyTable()` lanza un error que lo dice.
- **Un conteo se declara como `{relación}_count`.** Con el nombre de la relación
  a secas, el número taparía la relación en el modelo.
- **`showFilters` lo pone la vista**, en el `x-data` de su contenedor: es lo que
  abre y cierra el panel de filtros.
- **Postgres y MySQL:** la búsqueda del paquete pasa por `whereLike`, que en los
  dos motores no distingue mayúsculas y sí acentos: `jose` encuentra `JOSE`, no
  `José`. Dentro de `->using()` y de `->searchable(fn…)` la escribes tú: usa
  `whereLike` también ahí. En MySQL depende de la colación
  `utf8mb4_0900_as_ci` de `config/database.php`.
- **Los colores salen de `resources/css/theme/_tokens.css`.** Si una versión
  nueva pide un token que falta en el tema, o que en oscuro pintaría el color
  del claro, `TemaDePaquetesTest` falla y dice cuál.
- **Con `HasSoftDeletes`, lo que la tabla lista y lo que sus acciones alcanzan
  salen del mismo sitio: `baseQuery()`.** `render()` pagina
  `applyTable(applyStatus($this->baseQuery()))`, y eliminar o restaurar buscan el
  registro ahí dentro. Una acción propia hace lo mismo con `findInScope($id)`: un
  `Modelo::find($id)` alcanza filas que la tabla no enseña, porque el id llega
  del navegador. Lo propio de la tabla al eliminar va en `afterSoftDelete()`.

## Mejorar cuando

- Una tabla pida algo que el paquete no trae: el cambio va en `dayatables`, el
  canon, y vuelve aquí con una versión nueva de `zygma/tables`.
