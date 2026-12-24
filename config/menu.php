<?php

declare(strict_types=1);

return [

    /**
     * Menú principal
     *
     * Cada ítem puede tener:
     *   label       - Clave de traducción o texto (pasa por __())
     *   icon        - Nombre del icono en lucide.dev, con prefijo: 'lucide-home'
     *   route       - Nombre de la ruta Laravel
     *   active_route- Patrón wildcard para marcar activo (ej: 'access.users.*')
     *   permission  - Permiso requerido (Spatie)
     *   permissions - Array de permisos; basta tener uno
     *   items       - Array de hijos → convierte el ítem en dropdown
     *
     * Regla de visibilidad con hijos:
     *   El padre se muestra si el usuario tiene permiso de al menos un hijo.
     *   Si el hijo tiene 'permission', el usuario debe tenerlo para verlo.
     *
     * `php artisan make:crud` escribe aquí la entrada de cada CRUD.
     */
    'menu' => [
        [
            'label' => 'platform::menu.dashboard',
            'icon' => 'lucide-home',
            'route' => 'dashboard',
        ],

        [
            'label' => 'platform::menu.access',
            'icon' => 'lucide-users',
            'active_route' => 'access.*',
            'items' => [
                [
                    'label' => 'platform::menu.users',
                    'route' => 'access.users.index',
                    'active_route' => 'access.users.*',
                    'permission' => 'access.users.view',
                ],
                [
                    'label' => 'platform::menu.roles',
                    'route' => 'access.roles.index',
                    'active_route' => 'access.roles.*',
                    'permission' => 'access.roles.view',
                ],
            ],
        ],

        [
            'label' => 'platform::menu.docs',
            'icon' => 'lucide-book-open',
            'route' => 'platform.docs.index',
            'active_route' => 'platform.docs.*',
        ],
    ],

];
