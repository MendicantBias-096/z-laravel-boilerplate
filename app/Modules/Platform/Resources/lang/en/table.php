<?php

declare(strict_types=1);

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
        'delete' => 'Delete',
        'restore' => 'Restore',
        'delete_title' => 'Delete :count record?|Delete :count records?',
        'deleted' => ':count record deleted.|:count records deleted.',
        'restored' => ':count record restored.|:count records restored.',
        'nothing' => 'None of the selected records allow that action.',
    ],
    'showing' => 'Showing',
    'results' => 'results of',

    // Headers and states any resource can use; resource-specific
    // ones live under their own key.
    'headers' => [
        'status' => 'Status',
        'actions' => 'Actions',
    ],
    'yes' => 'Yes',
    'no' => 'No',
    'any' => 'Any',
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
        'bulk' => [
            'activate' => 'Activate',
            'deactivate' => 'Deactivate',
            'change_role' => 'Change role',
            'change_role_scope' => 'You are about to change the role of :count user. Any extra permissions are removed.|You are about to change the role of :count users. Any extra permissions are removed.',
            'change_role_placeholder' => 'Choose a role',
            'restore' => 'Restore',
            'delete' => 'Delete',
            'delete_title' => 'Delete :count user?|Delete :count users?',
            'activated' => ':count user activated.|:count users activated.',
            'deactivated' => ':count user deactivated.|:count users deactivated.',
            'role_changed' => 'Role changed for :count user.|Role changed for :count users.',
            'deleted' => ':count user deleted.|:count users deleted.',
            'restored' => ':count user restored.|:count users restored.',
            'nothing' => 'None of the selected users allows that action.',
        ],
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
];
