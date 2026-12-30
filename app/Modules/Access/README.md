# Access

## Propósito

Identidad: usuarios, roles, permisos, perfiles y autenticación. Es el otro
módulo de plataforma que todo producto hereda (R5).

## Decisiones

**No se llama `Personal`.** El nombre anterior significaba RRHH en español y
«privado» en inglés, y contenía administración de logins. El día que un producto
tenga empleados de verdad va a necesitar ese nombre.

**`Access\Models\User` es la única excepción permanente de R8**: importable
desde cualquier módulo para relaciones Eloquent, type hints de Policy y
`auth()`. No es un privilegio, es que el framework lo exige — `config/auth.php`
lo apunta, las Policies lo reciben tipado y `Notifiable` lo devuelve.

**Sus URLs no llevan prefijo.** `/users`, no `/access/users`: el namespace
refleja la arquitectura y la URL refleja el producto, y no tienen por qué
coincidir. Los módulos de negocio sí prefijan, para no colisionar.

**Precondición conocida:** `getNameAttribute()` accede a `$this->profile?->…`,
así que `$user->name` es un N+1 si la relación `profile` no viene cargada.

**Se pregunta por permisos, no por roles.** El rol reparte una lista de permisos y
le llega en vivo a quien lo tiene: si el rol cambia, a esa persona le cambia. Lo
que alguien necesita de más se le da aparte, en su ficha, sin otro usuario ni otro
rol. Nadie tiene menos que su rol; para eso se le cambia el rol.

**Lo asignado a una persona no lo toca el rol.** Se quita a mano o cuando vence. Si su
rol también lo da, la fila se queda: el día que el rol lo pierda, o la persona cambie de
rol, lo conserva. Mientras el rol lo dé no se le puede poner vencimiento, porque quitárselo
un día no le quitaría nada. La ficha lo dice, y el listado no lo cuenta como adicional porque
hoy no le da nada de más. Tomar los permisos de otro rol es una copia de ese día.

Esos permisos adicionales son los directos de Spatie, con tres columnas más en
`model_has_permissions`: `expires_on` (el último día que valen; vacío, sin
vencimiento), `granted_by` y `granted_at`. Al leer:

- `$user->can(…)` cuenta los del rol y los adicionales sin vencer. Un permiso
  vencido deja de contar solo, sin tarea programada.
- `$user->permissions` es todo lo asignado a la persona, y `$user->extraPermissions`, la
  parte que su rol no le da.
- `$user->canGrant(…)` dice si puede repartirlo: lo prestado con fecha no se reparte.
- `$user->beyondReach($persona)` lista lo que esa persona o ese rol tiene y el usuario no
  puede repartir. Con uno solo no guarda su ficha, no la activa ni desactiva y no le cambia
  el rol, porque quitar también es repartir. Lo decide `change` en `UserPolicy` y
  `RolePolicy`: `update` abre la ficha, que lo avisa, y `change` deja escribir. Tampoco
  archiva, restaura ni elimina a esa persona: lo deciden `archive` y `delete` en `UserPolicy`.
- `User::permission(…)` también los descarta. `$permission->users` y las consultas a
  mano sobre `model_has_permissions` no: ahí se filtra `expires_on`.

El día se cuenta en la zona de `APP_TIMEZONE`, que por defecto es UTC: en México un
permiso «hasta el 28» vencería ese día a las seis de la tarde. Se pone la del
negocio antes de guardar datos, porque las fechas ya guardadas no se convierten.

Un producto que ya tenía usuarios corre una vez `access:drop-copied-permissions` al
traer esto: antes, guardar a alguien le copiaba los permisos de su rol.

**Dos personas pueden tener abierta la misma ficha, o el mismo rol.** Al guardar se
comparan tres valores de cada campo: el que había al abrir, el guardado ahora y el
escrito. Lo que cambió cada una se junta; si las dos cambiaron lo mismo y quedó distinto,
no se guarda nada y se pregunta cuál se queda, un campo a la vez. Si mientras tanto el rol
empezó a dar algo que se acaba de asignar, lo dice antes de guardar. La foto y la
contraseña no se comparan: se queda la última. Vive en `HasSharedEditing`, `FieldMerge` y
`RecordSnapshot`.

Además, cada una ve en el encabezado quién más la tiene abierta, y una franja cuando esa
persona guarda. Eso va por Reverb: pide `BROADCAST_CONNECTION=reverb`, `reverb:start` y un
proceso de cola. Sin ellos no aparece, y la pregunta al guardar funciona igual.

**Archivar a alguien le cierra la puerta, y eliminarlo suelta lo suyo.** Una cuenta
archivada no entra, ni con sesión abierta ni por la API, y no recibe avisos; todo vuelve
al restaurarla. Al eliminarla pierde rol, permisos adicionales, tokens y llaves de
acceso, y su correo y su usuario quedan libres para otra cuenta. Quien dejó acciones en
el historial conserva la fila, para que el rastro tenga autor (R59).

En un producto que ya tenía usuarios, la migración pasa los de «Eliminados» a
«Archivados» y convierte el `delete` de cada quien en `archive`. Eliminar llega después,
con `roles:sync`, y solo al rol Admin, que recibe todos los permisos.

<!-- arch:auto:start -->
<!-- La escribe `php artisan module:sync-docs`. A mano no dura. -->
## Contrato público

Ninguno.

## Eventos

Emite: `RecordSaved`

## Tablas

`access_profiles`, `model_has_permissions`, `model_has_roles`, `passkeys`, `password_reset_tokens`, `permissions`, `role_has_permissions`, `roles`, `sessions`, `users`

## Depende de

`Platform`
<!-- arch:auto:end -->
