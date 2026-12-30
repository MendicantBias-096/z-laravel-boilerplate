<?php

declare(strict_types=1);

return [

    'title' => 'Roles',
    'create' => 'New role',
    'menu' => 'Roles & Permissions',

    'form' => [
        'name' => 'Role name',
        'name_ph' => 'e.g. Warehouse Manager',
        'name_hint' => 'Enter the name as it will appear in the interface.',
        'identifier' => 'Identifier',
        'permissions' => 'Role permissions',
        'permissions_desc' => 'Select the access this role will have.',
        'btn_create' => 'New role',
        'btn_save' => 'Save',
        'protected' => 'Platform role',
        'protected_desc' => 'This role is defined by the application code. Its name and permissions are restored on every install, so here they are read-only.',
        'protected_error' => 'Cannot edit',
        'permissions_matrix_desc' => 'Tick what this role can do. Changes reach everyone who has it.',
        'permissions_count' => '{0} No permissions|{1} :count permission granted|[2,*] :count permissions granted',
        'beyond' => 'You cannot change this role',
        'taking_away' => 'Remove :count permission from this role?|Remove :count permissions from this role?',
        'losing' => ':count person will no longer be able to do it once you save.|:count people will no longer be able to do it once you save.',
        'keeping' => ':count person keeps what was given to them apart.|:count people keep what was given to them apart.',
        'take_away' => 'Yes, remove',
        'created_desc' => 'Role created successfully.',
        'updated_desc' => 'Role updated successfully.',
        'reached' => ':count person already has what you added.|:count people already have what you added.',
    ],

    'table' => [
        'model' => 'role',
        'entity' => 'roles',
        'headers' => [
            'name' => 'Name',
            'identifier' => 'Identifier',
            'permissions' => 'Permissions',
            'users' => 'Users',
            'actions' => 'Actions',
        ],
        'filter_kind' => 'Origin',
        'filter_kind_all' => 'Platform and your own',
        'kind_platform' => 'Platform',
        'kind_own' => 'Your own',
        'filter_use_all' => 'With and without users',
        'use_with' => 'With users',
        'use_without' => 'Without users',
        'bulk' => [
            'delete' => 'Delete',
            'delete_title' => 'Delete :count role?|Delete :count roles?',
            'delete_description' => 'This cannot be undone.',
            'delete_kept' => ':count of the selected stays: it is a platform role or has users.|:count of the selected stay: they are platform roles or have users.',
            'deleted' => ':count role deleted.|:count roles deleted.',
            'nothing' => 'The selected roles are platform roles or have users.',
        ],
    ],

    'delete' => [
        'title' => 'Delete role?',
        'desc' => 'The role ":name" will be permanently deleted.',
        'confirm' => 'Delete',
        'cancel' => 'Cancel',
        'error' => 'Cannot delete',
        'has_users' => 'The role ":name" has assigned users. The deleted ones count too.',
        'protected' => 'The role ":name" is defined by the platform and would be recreated on the next install.',
        'done' => 'Role deleted',
        'done_desc' => 'The role was deleted successfully.',
    ],

    // La matriz de permisos: encabezados, y lo que oye un lector de pantalla.
    'beyond_reach' => 'It includes permissions you cannot grant or remove: :permissions. Only someone who has them with no end date can.',

    'matrix' => [
        'beyond' => 'You cannot grant or remove the dimmed ones: you do not have them, or you have them with an end date.',
        'beyond_one' => 'You cannot grant or remove it: you do not have it, or you have it with an end date.',
        'and_more' => 'and :count more|and :count more',
        'filter' => 'Filter by module',
        'filter_ph' => 'All modules',
        'no_results' => 'No module matches the filter.',
        'module_col' => 'Module',
        'extras' => 'Other permissions',
        'absent' => 'Not available',
        'from_role' => 'Comes from the :role role',
        'extra' => 'Extra',
        'table_caption' => 'Permissions for the :group group, by module and action.',
        'toggle_col' => 'Grant or revoke “:verb” across the group',
        'toggle_all' => 'Grant or revoke every permission in :module',
        'cell' => ':permission · :module',
        'granted' => 'Granted :count permissions in :subject',
        'revoked' => 'Revoked :count permissions in :subject',
    ],

    /**
     * Los verbos: el eje de columnas de la matriz de permisos. Salen de la
     * última parte del nombre del permiso (R40), así que añadir un permiso
     * con un verbo nuevo pide su etiqueta aquí.
     */
    'verbs' => [
        'view' => 'View',
        'create' => 'Create',
        'update' => 'Edit',
        'archive' => 'Archive',
        'delete' => 'Delete',
        'manage' => 'Manage',
    ],

    'groups' => [
        'access' => 'Access',
        'notificaciones' => 'Notifications',
        'other' => 'Other',
    ],

    'modules' => [
        'usuarios' => 'Users',
        'roles' => 'Roles & permissions',
        'notif_usuarios' => 'Users',
        'notif_roles' => 'Roles',
    ],

    'permissions' => [
        'access.users.view' => 'View',
        'access.users.create' => 'Create',
        'access.users.update' => 'Edit',
        'access.users.archive' => 'Archive',
        'access.users.delete' => 'Delete',

        'access.roles.view' => 'View',
        'access.roles.create' => 'Create',
        'access.roles.update' => 'Edit',
        'access.roles.delete' => 'Delete',

        'access.notifications.user-created' => 'User created',
        'access.notifications.user-updated' => 'User updated',
        'access.notifications.user-deleted' => 'User archived or deleted',
        'access.notifications.role-created' => 'Role created',
        'access.notifications.role-updated' => 'Role updated',
        'access.notifications.role-deleted' => 'Role deleted',
    ],

    'descriptions' => [
        'access.users.view' => 'Allows listing and viewing user details.',
        'access.users.create' => 'Allows creating new users in the system.',
        'access.users.update' => 'Allows modifying existing user data.',
        'access.users.archive' => 'Allows archiving users and restoring them.',
        'access.users.delete' => 'Allows deleting archived users for good.',

        'access.roles.view' => 'Allows viewing roles and their assigned permissions.',
        'access.roles.create' => 'Allows creating new roles and assigning permissions.',
        'access.roles.update' => 'Allows modifying the name and permissions of an existing role.',
        'access.roles.delete' => 'Allows deleting roles with no assigned users.',

        'access.notifications.user-created' => 'Receive a notification when a new user is created.',
        'access.notifications.user-updated' => 'Receive a notification when a user is updated.',
        'access.notifications.user-deleted' => 'Receive a notification when a user is archived or deleted.',
        'access.notifications.role-created' => 'Receive a notification when a new role is created.',
        'access.notifications.role-updated' => 'Receive a notification when a role\'s permissions are modified.',
        'access.notifications.role-deleted' => 'Receive a notification when a role is deleted.',
    ],

];
