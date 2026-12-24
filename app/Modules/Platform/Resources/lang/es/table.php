<?php

declare(strict_types=1);

return [
    'tooltips' => [
        'edit' => 'Editar :model',
        'delete' => 'Eliminar :model',
        'restore' => 'Restaurar :model',
    ],
    'confirm' => [
        'delete' => '¿Eliminar este :model?',
        'restore' => '¿Restaurar este :model?',
    ],
    'dialog' => [
        'delete' => [
            'title' => '¿Eliminar :model?',
            'description' => 'Pasa a «Eliminados», y desde ahí se puede restaurar.',
            'description_without_restore' => 'Deja de verse en la lista. Solo lo recupera alguien con permiso para restaurar.',
            'confirm' => 'Sí, eliminar',
        ],
        'restore' => [
            'title' => '¿Restaurar :model?',
            'description' => 'El registro volverá a estar activo.',
            'confirm' => 'Sí, restaurar',
        ],
        'cancel' => 'Cancelar',
    ],
    // Qué se lista. «Vigentes» y no «Activos»: un usuario desactivado también
    // lo es, y su insignia diría lo contrario que el selector.
    'status' => [
        'current' => 'Vigentes',
        'trashed' => 'Eliminados',
        'all' => 'Todos',
    ],
    // Lo que se hace con las filas seleccionadas.
    'bulk' => [
        'export_csv' => 'Bajar como CSV',
        'delete' => 'Eliminar',
        'restore' => 'Restaurar',
        'delete_title' => '¿Eliminar :count registro?|¿Eliminar :count registros?',
        'deleted' => 'Se eliminó :count registro.|Se eliminaron :count registros.',
        'restored' => 'Se restauró :count registro.|Se restauraron :count registros.',
        'nothing' => 'Ninguno de los seleccionados admite esa acción.',
    ],
    'showing' => 'Mostrando',
    'results' => 'resultados de',

    // Cabeceras y estados que sirven a cualquier recurso; los
    // especificos viven bajo la clave de su recurso.
    'headers' => [
        'status' => 'Estado',
        'actions' => 'Acciones',
    ],
    'yes' => 'Sí',
    'no' => 'No',
    'any' => 'Cualquiera',
    'status_active' => 'Activo',
    'status_deleted' => 'Eliminado',

    // Usuarios
    'users' => [
        'model' => 'usuario',
        'entity' => 'usuarios',
        'headers' => [
            'username' => 'Usuario',
            'name' => 'Nombre',
            'email' => 'Correo',
            'role' => 'Rol',
            'permissions' => 'Permisos',
            'status' => 'Estado',
            'actions' => 'Acciones',
        ],
        'filter_email' => 'Correo',
        'filter_email_placeholder' => 'Filtrar por correo...',
        'filter_role_all' => 'Todos los roles',
        'filter_status_all' => 'Activos y desactivados',
        'status_active' => 'Activo',
        'status_inactive' => 'Desactivado',
        'status_deleted' => 'Eliminado',
        'bulk' => [
            'activate' => 'Activar',
            'deactivate' => 'Desactivar',
            'change_role' => 'Cambiar rol',
            'change_role_scope' => 'Vas a cambiar el rol de :count usuario. Pierde los permisos que tenga aparte.|Vas a cambiar el rol de :count usuarios. Pierden los permisos que tengan aparte.',
            'change_role_placeholder' => 'Elige un rol',
            'restore' => 'Restaurar',
            'delete' => 'Eliminar',
            'delete_title' => '¿Eliminar :count usuario?|¿Eliminar :count usuarios?',
            'activated' => ':count usuario activado.|:count usuarios activados.',
            'deactivated' => ':count usuario desactivado.|:count usuarios desactivados.',
            'role_changed' => 'Rol cambiado a :count usuario.|Rol cambiado a :count usuarios.',
            'deleted' => ':count usuario eliminado.|:count usuarios eliminados.',
            'restored' => ':count usuario restaurado.|:count usuarios restaurados.',
            'nothing' => 'Ninguno de los seleccionados admite esa acción.',
        ],
    ],

    // Roles
    'roles' => [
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
];
