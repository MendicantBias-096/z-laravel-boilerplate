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
    // What another record uses is not deleted (R59).
    'in_use' => [
        'title' => 'It cannot be deleted',
        'description' => 'It is in use: :uses.',
        'other' => 'other records',
        'kept' => ':count of the selected records stays: it is in use.|:count of the selected records stay: they are in use.',
        'nothing' => 'All the selected records are in use.',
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

];
