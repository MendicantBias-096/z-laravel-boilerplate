<?php

return [
    'tooltips' => [
        'edit' => 'Edit :model',
        'delete' => 'Delete :model',
        'restore' => 'Restore :model',
    ],
    'confirm' => [
        'delete' => 'Delete this :model?',
        'restore' => 'Restore this :model?',
    ],
    'dialog' => [
        'delete' => [
            'title' => 'Delete :model?',
            'description' => 'It moves to “Deleted”, where it can be restored.',
            'description_without_restore' => 'It leaves the list. Only someone allowed to restore can bring it back.',
            'confirm' => 'Yes, delete',
        ],
        'restore' => [
            'title' => 'Restore :model?',
            'description' => 'The record will become active again.',
            'confirm' => 'Yes, restore',
        ],
        'cancel' => 'Cancel',
    ],
    // What is listed.
    'status' => [
        'current' => 'Current',
        'trashed' => 'Deleted',
        'all' => 'All',
    ],
    // What can be done with the selected rows.
    'bulk' => [
        'export_csv' => 'Download as CSV',
    ],
    'showing' => 'Showing',
    'results' => 'results of',

    // Headers and states any resource can use; resource-specific
    // ones live under their own key.
    'headers' => [
        'status' => 'Status',
        'actions' => 'Actions',
    ],
    'status_active' => 'Active',
    'status_deleted' => 'Deleted',

    // Users
    'users' => [
        'model' => 'user',
        'entity' => 'users',
        'headers' => [
            'username' => 'Username',
            'name' => 'Name',
            'email' => 'Email',
            'role' => 'Role',
            'permissions' => 'Permissions',
            'status' => 'Status',
            'actions' => 'Actions',
        ],
        'filter_email' => 'Email',
        'filter_email_placeholder' => 'Filter by email...',
        'filter_role_all' => 'All roles',
        'filter_status_all' => 'Active and inactive',
        'status_active' => 'Active',
        'status_inactive' => 'Deactivated',
        'status_deleted' => 'Deleted',
    ],

    // Roles
    'roles' => [
        'model' => 'role',
        'entity' => 'roles',
        'headers' => [
            'name' => 'Name',
            'identifier' => 'Identifier',
            'permissions' => 'Permissions',
            'users' => 'Users',
            'actions' => 'Actions',
        ],
    ],
];
