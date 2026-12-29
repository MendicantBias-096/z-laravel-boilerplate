<?php

declare(strict_types=1);

return [
    'tooltips' => [
        'edit' => 'Edit :model',
        'archive' => 'Archive :model',
        'delete' => 'Delete :model',
        'restore' => 'Restore :model',
    ],
    'confirm' => [
        'delete' => 'Delete this :model?',
        'restore' => 'Restore this :model?',
    ],
    'dialog' => [
        'archive' => [
            'title' => 'Archive :model?',
            'description' => 'It can be restored from “Archived”.',
            'confirm' => 'Yes, archive',
        ],
        // Deleting ends in one of two ways, and the dialog says which one (R59).
        'delete' => [
            'title' => 'Delete :model for good?',
            'unused' => 'Nothing uses it: it is erased completely and cannot be recovered.',
            'in_use' => 'Other records use it: :uses. They keep it, but nobody will see it in the list again or be able to recover it.',
            'bulk' => 'They cannot be recovered.',
            'bulk_in_use' => 'Other records use :count of them: they keep it, but it will not be listed again.|Other records use :count of them: they keep them, but they will not be listed again.',
            'confirm' => 'Yes, delete',
        ],
        'restore' => [
            'title' => 'Restore :model?',
            'description' => 'It goes back to “Current”.',
            'confirm' => 'Yes, restore',
        ],
        'cancel' => 'Cancel',
    ],
    // What is listed.
    'status' => [
        'current' => 'Current',
        'archived' => 'Archived',
        'all' => 'All',
    ],
    // What can be done with the selected rows.
    'bulk' => [
        'export_csv' => 'Download as CSV',
        'archive' => 'Archive',
        'delete' => 'Delete',
        'restore' => 'Restore',
        'archive_title' => 'Archive :count record?|Archive :count records?',
        'delete_title' => 'Delete :count record for good?|Delete :count records for good?',
        'archived' => ':count record archived.|:count records archived.',
        'deleted' => ':count record deleted.|:count records deleted.',
        'restored' => ':count record restored.|:count records restored.',
        'nothing' => 'None of the selected records allow that action.',
    ],
    'done' => [
        'archive' => 'Archived: :model.',
        'delete' => 'Deleted: :model.',
        'restore' => 'Restored: :model.',
    ],
    // Who uses a record (R59). What has no screen is named here, by its table.
    'in_use' => [
        'description' => 'It is in use: :uses.',
        'other' => 'other records',
        'audits' => 'actions in the history',
    ],
    'empty_archived' => 'Nothing is archived',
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
    'status_archived' => 'Archived',

];
