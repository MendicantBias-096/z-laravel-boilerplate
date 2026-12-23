<?php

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
    ],
    'showing' => 'Mostrando',
    'results' => 'resultados de',

    // Cabeceras y estados que sirven a cualquier recurso; los
    // especificos viven bajo la clave de su recurso.
    'headers' => [
        'status' => 'Estado',
        'actions' => 'Acciones',
    ],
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
    ],
];
