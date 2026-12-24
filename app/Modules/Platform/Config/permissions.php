<?php

declare(strict_types=1);

/**
 * Los permisos del módulo. Un recurso sin lista recibe los básicos: `view`,
 * `create`, `update`, `delete` y `restore`.
 *
 * Sus nombres en pantalla salen de `Resources/lang/{es,en}/permissions.php`.
 */
return [
    'icon' => 'lucide-settings',

    'resources' => [
        'settings' => ['manage'],
    ],
];
