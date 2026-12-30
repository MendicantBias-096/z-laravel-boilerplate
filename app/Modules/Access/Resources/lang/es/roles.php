<?php

declare(strict_types=1);

return [

    'title' => 'Roles',
    'create' => 'Nuevo rol',
    'menu' => 'Roles y permisos',

    'form' => [
        'name' => 'Nombre del rol',
        'name_ph' => 'Ej. Administrador de CEDIS',
        'name_hint' => 'Escribe el nombre como se mostrará en la interfaz.',
        'identifier' => 'Identificador',
        'permissions' => 'Permisos del rol',
        'permissions_desc' => 'Selecciona los accesos que tendrá este rol.',
        'btn_create' => 'Nuevo rol',
        'btn_save' => 'Guardar',
        'protected' => 'Rol de plataforma',
        'protected_desc' => 'Este rol lo define el código de la aplicación. Sus permisos y su nombre se restablecen en cada instalación, así que aquí solo se consultan.',
        'protected_error' => 'No se puede editar',
        'permissions_matrix_desc' => 'Marca lo que este rol podrá hacer. A quien lo tenga le llegan los cambios.',
        'permissions_count' => '{0} Sin permisos|{1} :count permiso concedido|[2,*] :count permisos concedidos',
        'beyond' => 'No puedes cambiar este rol',
        'taking_away' => '¿Quitarle :count permiso a este rol?|¿Quitarle :count permisos a este rol?',
        'losing' => ':count persona deja de poder hacerlo al guardar.|:count personas dejan de poder hacerlo al guardar.',
        'keeping' => ':count persona conserva lo que se le dio aparte.|:count personas conservan lo que se les dio aparte.',
        'take_away' => 'Sí, quitar',
        'created_desc' => 'Rol creado correctamente.',
        'updated_desc' => 'Rol actualizado correctamente.',
        'reached' => 'Lo nuevo ya le llegó a :count persona.|Lo nuevo ya les llegó a :count personas.',
    ],

    'table' => [
        'model' => 'rol',
        'entity' => 'roles',
        'headers' => [
            'name' => 'Nombre',
            'identifier' => 'Identificador',
            'permissions' => 'Permisos',
            'users' => 'Usuarios',
            'actions' => 'Acciones',
        ],
        'filter_kind' => 'Origen',
        'filter_kind_all' => 'De plataforma y propios',
        'kind_platform' => 'De plataforma',
        'kind_own' => 'Propios',
        'filter_use_all' => 'Con usuarios y sin ellos',
        'use_with' => 'Con usuarios',
        'use_without' => 'Sin usuarios',
        'bulk' => [
            'delete' => 'Eliminar',
            'delete_title' => '¿Eliminar :count rol?|¿Eliminar :count roles?',
            'delete_description' => 'No se puede deshacer.',
            'delete_kept' => 'Se queda :count de los seleccionados: es de plataforma o tiene usuarios.|Se quedan :count de los seleccionados: son de plataforma o tienen usuarios.',
            'deleted' => ':count rol eliminado.|:count roles eliminados.',
            'nothing' => 'Los seleccionados son de plataforma o tienen usuarios.',
        ],
    ],

    'delete' => [
        'title' => '¿Eliminar rol?',
        'desc' => 'Se eliminará el rol ":name" de forma permanente.',
        'confirm' => 'Eliminar',
        'cancel' => 'Cancelar',
        'error' => 'No se puede eliminar',
        'has_users' => 'El rol ":name" tiene usuarios asignados. Cuentan también los de «Eliminados».',
        'protected' => 'El rol ":name" lo define la plataforma y volvería a crearse en la próxima instalación.',
        'done' => 'Rol eliminado',
        'done_desc' => 'El rol fue eliminado correctamente.',
    ],

    // La matriz de permisos: encabezados, y lo que oye un lector de pantalla.
    'beyond_reach' => 'Incluye permisos que no puedes asignar ni quitar: :permissions. Solo puede hacerlo quien los tenga sin vencimiento.',

    'matrix' => [
        'beyond' => 'Los atenuados no los puedes asignar ni quitar: no los tienes, o los tienes con vencimiento.',
        'beyond_one' => 'No lo puedes asignar ni quitar: no lo tienes, o lo tienes con vencimiento.',
        'and_more' => 'y :count más|y :count más',
        'filter' => 'Filtrar por módulo',
        'filter_ph' => 'Todos los módulos',
        'no_results' => 'Ningún módulo coincide con el filtro.',
        'module_col' => 'Módulo',
        'extras' => 'Otros permisos',
        'absent' => 'No disponible',
        'from_role' => 'Viene del rol :role',
        'extra' => 'Adicional',
        'table_caption' => 'Permisos del grupo :group, por módulo y acción.',
        'toggle_col' => 'Conceder o quitar «:verb» en todo el grupo',
        'toggle_all' => 'Conceder o quitar todos los permisos de :module',
        'cell' => ':permission · :module',
        'granted' => 'Concedidos :count permisos de :subject',
        'revoked' => 'Quitados :count permisos de :subject',
    ],

    /**
     * Grupos de módulos
     */
    /**
     * Los verbos: el eje de columnas de la matriz de permisos. Salen de la
     * última parte del nombre del permiso (R40), así que añadir un permiso
     * con un verbo nuevo pide su etiqueta aquí.
     */
    'verbs' => [
        'view' => 'Ver',
        'create' => 'Crear',
        'update' => 'Editar',
        'archive' => 'Archivar',
        'delete' => 'Eliminar',
        'manage' => 'Administrar',
    ],

    'groups' => [
        'access' => 'Accesos',
        'notificaciones' => 'Notificaciones',
        'other' => 'Otros',
    ],

    /**
     * Etiquetas de módulos
     */
    'modules' => [
        'usuarios' => 'Usuarios',
        'roles' => 'Roles y permisos',
        'notif_usuarios' => 'Usuarios',
        'notif_roles' => 'Roles',
    ],

    /**
     * Etiquetas de permisos
     * Solo el verbo/acción — el módulo se muestra como cabecera de sección.
     */
    'permissions' => [
        'access.users.view' => 'Ver',
        'access.users.create' => 'Crear',
        'access.users.update' => 'Editar',
        'access.users.archive' => 'Archivar',
        'access.users.delete' => 'Eliminar',

        'access.roles.view' => 'Ver',
        'access.roles.create' => 'Crear',
        'access.roles.update' => 'Editar',
        'access.roles.delete' => 'Eliminar',

        'access.notifications.user-created' => 'Usuario creado',
        'access.notifications.user-updated' => 'Usuario editado',
        'access.notifications.user-deleted' => 'Usuario archivado o eliminado',
        'access.notifications.role-created' => 'Rol creado',
        'access.notifications.role-updated' => 'Rol actualizado',
        'access.notifications.role-deleted' => 'Rol eliminado',
    ],

    /**
     * Descripciones de permisos (tooltip)
     */
    'descriptions' => [
        'access.users.view' => 'Permite listar y consultar el detalle de los usuarios del sistema.',
        'access.users.create' => 'Permite registrar nuevos usuarios en el sistema.',
        'access.users.update' => 'Permite modificar los datos de usuarios existentes.',
        'access.users.archive' => 'Permite archivar usuarios y restaurarlos.',
        'access.users.delete' => 'Permite eliminar para siempre usuarios archivados.',

        'access.roles.view' => 'Permite consultar los roles y sus permisos asignados.',
        'access.roles.create' => 'Permite crear nuevos roles y asignarles permisos.',
        'access.roles.update' => 'Permite modificar el nombre y permisos de un rol existente.',
        'access.roles.delete' => 'Permite eliminar roles que no tengan usuarios asignados.',

        'access.notifications.user-created' => 'Recibe una notificación cuando se crea un nuevo usuario en el sistema.',
        'access.notifications.user-updated' => 'Recibe una notificación cuando se edita un usuario del sistema.',
        'access.notifications.user-deleted' => 'Recibe una notificación cuando se archiva o se elimina un usuario.',
        'access.notifications.role-created' => 'Recibe una notificación cuando se crea un nuevo rol.',
        'access.notifications.role-updated' => 'Recibe una notificación cuando se modifican los permisos de un rol.',
        'access.notifications.role-deleted' => 'Recibe una notificación cuando se elimina un rol del sistema.',
    ],

];
