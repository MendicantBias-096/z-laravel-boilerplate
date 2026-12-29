<?php

declare(strict_types=1);

/**
 * Los avisos que manda este módulo.
 *
 * La clave es el nombre con el que se dispara (`NotificationsService::fire()`);
 * lo recibe quien tenga `permission`, por los `channels` que diga: `database`,
 * `mail`. Otro módulo declara los suyos en un archivo igual.
 */
return [

    'user_created' => [
        'permission' => 'access.notifications.user-created',
        'channels' => ['database'],
    ],

    'user_updated' => [
        'permission' => 'access.notifications.user-updated',
        'channels' => ['database'],
    ],

    // Quien se enteraba de que alguien salía de la lista se sigue enterando.
    'user_archived' => [
        'permission' => 'access.notifications.user-deleted',
        'channels' => ['database'],
    ],

    'user_deleted' => [
        'permission' => 'access.notifications.user-deleted',
        'channels' => ['database'],
    ],

    'role_created' => [
        'permission' => 'access.notifications.role-created',
        'channels' => ['database'],
    ],

    'role_updated' => [
        'permission' => 'access.notifications.role-updated',
        'channels' => ['database'],
    ],

    'role_deleted' => [
        'permission' => 'access.notifications.role-deleted',
        'channels' => ['database'],
    ],

];
