<?php

declare(strict_types=1);

return [
    'tooltips' => [
        'edit' => 'Editar :model',
        'archive' => 'Archivar :model',
        'delete' => 'Eliminar :model',
        'restore' => 'Restaurar :model',
    ],
    'confirm' => [
        'delete' => '¿Eliminar este :model?',
        'restore' => '¿Restaurar este :model?',
    ],
    'dialog' => [
        'archive' => [
            'title' => '¿Archivar :model?',
            'description' => 'Desde «Archivados» se puede restaurar.',
            'confirm' => 'Sí, archivar',
        ],
        // Eliminar tiene dos desenlaces, y se dice antes cuál toca (R59).
        'delete' => [
            'title' => '¿Eliminar :model para siempre?',
            'unused' => 'Nada lo usa: se borra por completo y no se puede recuperar.',
            'in_use' => 'Lo usan otros registros: :uses. Ellos lo conservan, pero nadie volverá a verlo en la lista ni podrá recuperarlo.',
            'bulk' => 'No se pueden recuperar.',
            'bulk_in_use' => 'Otros registros usan :count: lo conservan, pero no volverá a salir en la lista.|Otros registros usan :count: los conservan, pero no volverán a salir en la lista.',
            'confirm' => 'Sí, eliminar',
        ],
        'restore' => [
            'title' => '¿Restaurar :model?',
            'description' => 'Vuelve a «Vigentes».',
            'confirm' => 'Sí, restaurar',
        ],
        'cancel' => 'Cancelar',
    ],
    // Qué se lista. «Vigentes» y no «Activos»: un usuario desactivado también
    // lo es, y su insignia diría lo contrario que el selector.
    'status' => [
        'current' => 'Vigentes',
        'archived' => 'Archivados',
        'all' => 'Todos',
    ],
    // Lo que se hace con las filas seleccionadas.
    'bulk' => [
        'export_csv' => 'Bajar como CSV',
        'archive' => 'Archivar',
        'delete' => 'Eliminar',
        'restore' => 'Restaurar',
        'archive_title' => '¿Archivar :count registro?|¿Archivar :count registros?',
        'delete_title' => '¿Eliminar :count registro para siempre?|¿Eliminar :count registros para siempre?',
        'archived' => 'Se archivó :count registro.|Se archivaron :count registros.',
        'deleted' => 'Se eliminó :count registro.|Se eliminaron :count registros.',
        'restored' => 'Se restauró :count registro.|Se restauraron :count registros.',
        'nothing' => 'Ninguno de los seleccionados admite esa acción.',
    ],
    'done' => [
        'archive' => 'Se archivó: :model.',
        'delete' => 'Se eliminó: :model.',
        'restore' => 'Se restauró: :model.',
    ],
    // Quién usa un registro (R59). Lo que no tiene pantalla se nombra aquí, por su tabla.
    'in_use' => [
        'description' => 'Está en uso: :uses.',
        'other' => 'otros registros',
        'audits' => 'acciones en el historial',
    ],
    'empty_archived' => 'No hay nada archivado',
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
    'status_archived' => 'Archivado',

];
