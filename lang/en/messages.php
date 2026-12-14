<?php

declare(strict_types=1);

return [
    'title' => 'Inventory',

    'permissions' => [
        'view_any' => 'View the inventory',
        'view_any_description' => 'View the items, their history and the inventory closings, and export and print them.',
        'manage' => 'Manage the inventory',
        'manage_description' => 'Add, edit, retire, move and import items, and manage the categories and locations.',
        'close' => 'Close and approve the inventory',
        'close_description' => 'Close the inventory of a year, reopen a closing not yet approved and mark it as approved by the general meeting.',
    ],

    'catalogues' => [
        'fields' => [
            'name' => 'Name',
            'updated_at' => 'Last changed',
        ],
        'validation' => [
            'name_blank' => 'Type a name.',
            'name_taken' => 'Another one already has this name.',
        ],
        'delete' => [
            'confirmation' => 'I understand this cannot be undone',
        ],
    ],

    'categories' => [
        'navigation' => 'Inventory categories',
        'model' => [
            'singular' => 'inventory category',
            'plural' => 'inventory categories',
        ],
        'delete_description' => 'The category will be deleted for good.',
    ],

    'locations' => [
        'navigation' => 'Inventory locations',
        'model' => [
            'singular' => 'inventory location',
            'plural' => 'inventory locations',
        ],
        'fields' => [
            'description' => 'Description',
        ],
        'helpers' => [
            'description' => 'Optional: anything that helps find the items kept here.',
        ],
        'delete_description' => 'The location will be deleted for good.',
    ],
];
