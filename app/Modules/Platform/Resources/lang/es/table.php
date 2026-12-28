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
    // Lo que otro registro usa no se elimina (R59).
    'in_use' => [
        'title' => 'No se puede eliminar',
        'description' => 'Está en uso: :uses.',
        'other' => 'otros registros',
        'kept' => 'Se queda :count de los seleccionados: está en uso.|Se quedan :count de los seleccionados: están en uso.',
        'nothing' => 'Todos los seleccionados están en uso.',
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

];
