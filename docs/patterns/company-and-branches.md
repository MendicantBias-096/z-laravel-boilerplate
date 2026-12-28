# Una empresa con varias sucursales

**Código en el base:** ninguno. Se escribe en el primer producto que lo pida.
**Stack:** módulo Access · `spatie/laravel-permission` con roles por lugar
**Probado:** el 24-dic-2026, con un prototipo en Postgres 16 y MySQL 8.4 que no se guardó.

## Problema que resuelve

Una empresa lleva varias sucursales o departamentos en un solo sistema. La
dirección ve todo y cada quien ve solo su lugar.

El padre es la empresa, y es una entidad aparte. No es la tienda principal: si una
tienda fuera el padre, borrarla dejaría a las demás sin dueño.

## Cuándo usarlo

- Una empresa con sucursales que comparten catálogo, como una farmacia.
- Una empresa con departamentos que no ven lo de los otros, como una agencia de
  marketing. El departamento ocupa el lugar de la sucursal.

## Cuándo NO usarlo

- El producto tiene una sola sede. Bastan los usuarios y roles de la base.
- Los clientes compiten entre sí. Cada uno lleva su propia instalación, con su
  servidor y su base: es el mismo código, desplegado dos veces.
- Es un grupo con varias marcas, o varios clientes comparten la base. Está sin
  decidir: lo que se sabe va al final, en «Lo que falta por definir».

## Antes de la primera migración

Cambiarlo después obliga a tocar tablas que ya tienen datos.

1. En `config/permission.php`, `'teams' => true`, y en `team_resolver` una clase que
   lea el lugar de `Workplace`, la de «Quién ve qué». Con eso cada rol vale en un
   lugar, y el lugar se dice una sola vez.
2. En la migración `create_permission_tables`, `uuid` en vez de `unsignedBigInteger`
   para `team_id`. Sale tres veces. Con enteros, la empresa 1 y la sucursal 1 serían
   el mismo lugar, y un rol de esa sucursal valdría en toda la empresa.
3. Darle un lugar a todo el código que hoy reparte roles o permisos sin decir dónde:
   `UsersTableSeeder`, `CreateNewUser`, `SaveUser`, la tabla de Usuarios y
   `roles:sync`. Mientras falte, la base rechaza el guardado. En el prototipo
   fallaron así 161 pruebas de la suite, todas por esta causa.

## Las tablas

Las dos nuevas van en Access, porque una tabla de negocio solo puede apuntar a
Access o a Platform (R27).

| Tabla | Qué guarda | Lo importante |
|-------|------------|---------------|
| `access_companies` | La empresa, dueña de los datos | `suspended_at`; sin papelera |
| `access_branches` | Cada sucursal o departamento | `company_id` obligatorio y `closed_at` |
| `model_has_roles` | Quién trabaja dónde y con qué rol | Ya existe. `team_id` es la empresa o la sucursal |
| Las de negocio | Inventario, ventas, contenido | `company_id`, y `branch_id` si el dato es de una sucursal |

El catálogo es de la empresa y las piezas son de la sucursal: `products` no lleva
`branch_id`, y las existencias tienen una fila por producto y sucursal.

La base comprueba que la sucursal sea de esa misma empresa:

```php
// En access_branches
$table->foreignUuid('company_id')->constrained('access_companies')->restrictOnDelete();
$table->unique(['company_id', 'id']);

// En cada tabla con datos de una sucursal
$table->uuid('company_id');
$table->uuid('branch_id');
$table->foreign(['company_id', 'branch_id'])
    ->references(['company_id', 'id'])->on('access_branches')
    ->restrictOnDelete();
```

Un índice único también lleva la empresa: `unique(['company_id', 'sku'])`. Sin ella, dos
empresas no podrían usar la misma clave.

Ninguna tabla apunta a sí misma. Si hace falta otro nivel, es otra tabla.

## Quién ve qué

Cinco revisiones, en este orden: la cuenta, el lugar, que la empresa esté activa, el
filtro y la Policy.

Un middleware decide el lugar después del acceso y lo guarda en `Workplace`, una clase
registrada con `scoped()`: Laravel la olvida entre una petición y otra, y entre un
trabajo de la cola y el siguiente. Si nadie dijo el lugar, `companyId()` lanza una
excepción y ningún permiso vale. Que falte es un error, nunca «ve todo».

El filtro y el lugar de cada fila los pone el modelo, para que nadie tenga que
acordarse. Son dos traits, porque el catálogo no tiene sucursal:

```php
trait BelongsToCompany
{
    protected static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', fn (Builder $query) => $query
            ->where($query->qualifyColumn('company_id'), app(Workplace::class)->companyId()));

        static::saving(fn (Model $model) => $model
            ->setAttribute('company_id', app(Workplace::class)->companyId()));
    }
}

trait BelongsToBranch
{
    use BelongsToCompany;

    protected static function bootBelongsToBranch(): void
    {
        static::addGlobalScope('branch', fn (Builder $query) => $query
            ->when(app(Workplace::class)->branchId(), fn (Builder $query, string $branch) => $query
                ->where($query->qualifyColumn('branch_id'), $branch)));

        static::saving(function (Model $model): void {
            if ($branch = app(Workplace::class)->branchId()) {
                $model->setAttribute('branch_id', $branch);
            }
        });
    }
}
```

El `saving` hace falta porque el filtro no toca lo que se guarda: sin él, un formulario
alterado desde Norte crearía o movería una fila a Sur, y la base lo aceptaría por ser de
la misma empresa.

- **La dirección** tiene su rol en la empresa. Entra sin sucursal y ve todas.
- **Una persona en varias sucursales** tiene una cuenta y un rol en cada una. Elige
  dónde trabaja, y ve una a la vez.
- **Ver cuántas piezas hay en otra sucursal** lleva su propio permiso y su propia
  consulta, que devuelve producto, sucursal y cantidad. Nada más.

## Las cuentas también tienen lugar

`users` no lleva empresa ni sucursal, así que el filtro no la protege. Con la
`UserPolicy` de la base, que solo mira el permiso, la gerencia de Norte le cambiaría el
correo al dueño y entraría como él. En este patrón:

- El listado de Usuarios enseña solo a quien tiene un rol en el lugar de quien mira.
- La gerencia de una sucursal invita gente y le da o le quita roles, solo en la suya.
- Nadie da un rol en un lugar que no es el suyo, ni uno con más permisos que el propio.
- El correo y la contraseña los cambia cada quien desde sus ajustes. Desactivar la
  cuenta o mandarla a la papelera es de la dirección, porque afecta a todos sus lugares.

## Dar de baja

| Quieres | El sistema hace | Se conserva |
|---------|-----------------|-------------|
| Dar de baja a la empresa | La suspende, y nadie entra | Todo, hasta que se reactive |
| Cerrar una sucursal | Pide pasar su inventario a otra y la marca cerrada | Sus ventas, en los reportes |
| Quitar a una persona | Le quita el rol en ese lugar | Lo que registró, con su nombre |
| Terminar el contrato | Exporta y borra en un proceso aparte, con plazo y doble confirmación | La copia que recibe el cliente |

La empresa la suspende y la reactiva quien opera la instalación, con un comando para
cada cosa. El dueño no tiene ese botón: después de pulsarlo no podría volver a entrar.

## El arranque del cliente

Mientras no exista la empresa, nadie entra ni se registra.

1. Quien instala corre un comando con el nombre de la empresa y el correo de quien
   la dirige. No es una pantalla: si lo fuera, el primero en abrirla se quedaría con
   el sistema.
2. La empresa y la cuenta de su dueño se crean juntas, en una transacción.
3. El dueño recibe un enlace de un solo uso para poner su contraseña y activar el
   segundo factor.
4. Da de alta la primera sucursal e invita a su gente, cada quien con su lugar.

Los empleados entran solo por invitación. El registro abierto se quita, o se queda
para clientes que solo ven sus compras.

**Siempre hay al menos un dueño activo.** Lo que no se puede borrar es el puesto, no
la persona: antes de irse, el dueño se lo pasa a alguien. Quitarle el rol, cambiárselo,
desactivarlo o mandarlo a la papelera, también en bloque, pasa por un Action que bloquea
la fila de la empresa con `lockForUpdate()` y se niega si es el último. Sin el bloqueo,
dos dueños que se quitan a la vez dejan la empresa sin ninguno. `is_protected` no sirve
para esto, porque protege a una persona.

## Gotchas

- **La papelera se salta la base.** Para ella es un `update`, así que `restrictOnDelete`
  no la detiene: lo hace `KeptWhileInUse` en el modelo (R59). `access_companies` ni
  siquiera lleva `softDeletes`, porque una empresa se suspende.
- **Al cambiar de sucursal, el usuario conserva los permisos de la anterior** hasta
  que se olvidan sus relaciones:
  `$user->unsetRelation('roles')->unsetRelation('permissions')`.
- **Un rol creado con un lugar activo es solo de ese lugar.** Los que valen en todas
  las sucursales se crean con `'team_id' => null`.
- **Colas y comandos no tienen petición.** Reciben la empresa y la sucursal como
  dato, y fijan el lugar antes de consultar. Un singleton en vez de `scoped()` dejaría
  puesto el lugar del trabajo anterior.

## Lo que se prueba

- Una sucursal no ve ni edita lo de otra, tampoco escribiendo la dirección a mano.
- Una fila guardada desde una sucursal queda en esa, aunque el formulario mande otra.
- Una consulta sin lugar falla, y el segundo trabajo de la cola no hereda el del primero.
- La gerencia de una sucursal no abre la cuenta del dueño ni la de alguien de otra.
- Con la empresa suspendida no entra nadie, y el comando la reactiva.
- El último dueño no se puede quitar, y dos a la vez tampoco.

## Lo que falta por definir

Ningún producto lo ha pedido. Esto es lo que se sabe para cuando llegue:

- **Un grupo con varias marcas.** La marca sería otra tabla, entre la empresa y la
  sucursal, y una cuenta serviría en todas. Entrar de una a otra sin repetir la
  contraseña pide un acceso común si usan dominios distintos.
- **Varios clientes en la misma base.** `company_id` ya separa las filas. Se recomienda
  que las cuentas sean de todo el sistema y pertenezcan a una o más empresas: con
  cuentas por empresa habría que cambiar el índice de `users.email`, Fortify y las
  passkeys.
- **Una base por cliente en el mismo servidor.** Pide un paquete, después de una prueba
  corta. `stancl/tenancy` 3.10.1 y `spatie/laravel-multitenancy` 4.4.0 admiten Laravel 13
  (Packagist, 23-dic-2026). Con pocos clientes, una instalación para cada uno separa
  igual y no agrega nada al código.

## Mejorar cuando

- Un producto lo construya: lo que sirva para todos vuelve aquí como complemento.
- Un cliente pida uno de los casos de «Lo que falta por definir».
