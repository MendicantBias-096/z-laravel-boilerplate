# HasTable

**Código canónico:** `Zygma\Tables\Concerns\HasTable`, del paquete `zygma/tables`
**Stack:** Livewire 4 · `zygma/tables`
**Ejemplo en el repo:** `app/Modules/Access/Livewire/Users/Table.php` y su vista
**Para una nueva:** `php artisan make:crud` la escribe con todas las piezas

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

## Piezas opcionales

`make:crud` las pone; aquí se ve qué quitar o añadir después. Cada pieza vive
en dos sitios, el componente y la vista, y **se pone o se quita en los dos**:

| Pieza | En `Table.php` | En la vista |
| --- | --- | --- |
| Elegir dónde se busca | `scopedSearch(): true` | — |
| Filtros con lista | `$filter{Clave}` y `Filter::make()->select()` | `<x-ui.table.filter>` por cada `tableFilters()` |
| Esconder, mover y estirar columnas | `width()` en todas; `viewSettings(): []` lo apaga | `x-ui.table.columns`, `.sort-active`, `.reset-view` |
| Fijar una fila | `HasPinnedRow` y `resolvePinnedRow()` | `:pinned-row` y `pinnable` en las acciones |
| Selección | `HasSelection` y `selectedCount()` | `x-ui.table.selection`, `selectable`, `:selected`, `:selecting-all` |
| Bajar CSV | `HasExport`, `exportSelected()`, `exportUsing()` en las de `@cell` | un `x-ui.table.menu-item` |
| Exportar, archivar, restaurar y eliminar lo elegido | `HasBulkActions`, de Platform, con `$viewPermission` y `$entityLabel` | un `menu-item` para exportar y `<x-ui.record-bulk-actions>` |
| Otra acción masiva | un método por acción, con `applyToSelected()` | un `menu-item`, y `x-ui.table.bulk-form` si pide un valor |
| Editar en la celda | `HasInlineEditing` y `->editable()` | — |
| Que ocupe la pantalla y solo se desplace el cuerpo | — | `<div class="zygma-table-fit">` alrededor de la tabla, hijo directo de la raíz de la vista |
| Vigentes, archivados y todos | `HasArchive`, `baseQuery()`, `applyStatus()` | `x-ui.table.status` y `<x-ui.record-actions>` |

Olvidar la mitad del componente rompe la pantalla con un error. **Olvidar la de
la vista no avisa**: el botón queda ahí y no hace nada. Por eso la prueba de cada
pieza comprueba también que su control esté en el HTML.

Una acción masiva parte de `selectedModels()` sobre lo que la tabla lista, nunca
de `$selected`: la selección llega del navegador. Y pide el mismo permiso que la
acción de una sola fila. Si la Policy del modelo tiene `archive` o `delete`,
decide además sobre cada fila (R39):

- **Sola**, la acción se niega, y se dice al pedirla, en vez de preguntar. El motivo
  es el mensaje de la Policy: `Response::deny('…')`. Con `false` sale uno genérico.
- **Entre varias**, la fila se queda como está y las demás siguen. Si es mejor no
  cambiar ninguna, la tabla escribe `refusedBySelection()` y devuelve el motivo, como
  en Usuarios. Otra acción masiva entra en lo mismo con `ability:` en
  `applyToSelected()`.

Si alguna fila no admite la acción, el diálogo dice cuántas se quedan y por qué:
en Roles, `deletableQuery()` deja fuera los de plataforma y los que tienen
usuarios. Roles es también el ejemplo de tabla completa sin archivo.

El resto de la API está en `vendor/zygma/tables/README.md` y en los PHPDoc de
`Column` y `Filter`.

## Gotchas

- **Declara `pageName()` en cada tabla.** El paquete lo deduce del nombre de la
  clase, y aquí todas se llaman `Table`: sin él, dos tablas en una pantalla
  comparten la página.
- **Cada filtro lee una propiedad pública `$filter{Clave}`**: `Filter::make(…, 'email')`
  busca `$filterEmail`. Sin ella, `applyTable()` lanza un error que lo dice.
- **Un rango de fechas se filtra con `DateRange::on('columna')`**, de Platform:
  `->using(DateRange::on('issued_at'))`. Lo que llega del navegador no siempre es
  una fecha, y Postgres responde con un error donde MySQL no encuentra nada.
- **Lo que una celda lee de otra tabla se carga en `with()`.** Sin eso hay una
  consulta por cada fila. En las pruebas rompe; en local se anota en el registro. Las
  imágenes y los permisos cargan su relación solos y no rompen: cada listado
  lleva su prueba con `assertQueriesDoNotGrowWithRows()`, y `make:crud` la escribe.
- **Un conteo se declara como `{relación}_count`.** Con el nombre de la relación
  a secas, el número taparía la relación en el modelo.
- **Agrupar no funciona con `zygma/tables` v0.2.0**: la vista del grupo no compila.
  Llega con la versión que cierre LDT-152.
- **`showFilters` lo pone la vista**, en el `x-data` de su contenedor: es lo que
  abre y cierra el panel de filtros.
- **La búsqueda es igual en los tres motores:** pasa por `whereLike`, que no
  distingue mayúsculas y sí acentos: `jose` encuentra `JOSE`, no `José`. Dentro de
  `->using()` y de `->searchable(fn…)` la escribes tú: usa `whereLike` también ahí.
  En MySQL y en MariaDB depende de la `collation` de `config/database.php`.
- **Los colores salen de `resources/css/theme/_tokens.css`.** Si una versión
  nueva pide un token que falta en el tema, o que en oscuro pintaría el color
  del claro, `TemaDePaquetesTest` falla y dice cuál.
- **Con `HasArchive`, lo que la tabla lista y lo que sus acciones alcanzan
  salen del mismo sitio: `baseQuery()`.** `render()` pagina
  `applyTable(applyStatus($this->baseQuery()))`, y archivar, restaurar o eliminar
  buscan el registro ahí dentro. Una acción propia hace lo mismo con `findInScope($id)`: un
  `Modelo::find($id)` alcanza filas que la tabla no enseña, porque el id llega
  del navegador. Lo propio de la tabla va en `afterArchive()` y
  `afterDelete()`.

## Mejorar cuando

- Una tabla pida algo que el paquete no trae: el cambio va en `dayatables`, el
  canon, y vuelve aquí con una versión nueva de `zygma/tables`.
