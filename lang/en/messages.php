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
            'in_use' => 'It cannot be deleted: some item uses it, even if retired.',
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

    'items' => [
        'navigation' => 'Inventory',
        'model' => [
            'singular' => 'item',
            'plural' => 'items',
        ],
        'sections' => [
            'item' => 'Item',
            'acquisition' => 'Acquisition and value',
            'acquisition_description' => 'All optional: if the date or the value is not known, leave them empty and fill them in when known.',
            'other' => 'Photo and notes',
        ],
        'fields' => [
            'name' => 'Name',
            'description' => 'Description',
            'category' => 'Category',
            'location' => 'Location',
            'initial_quantity' => 'Units',
            'quantity' => 'Units in force',
            'units' => 'Units',
            'condition' => 'Condition',
            'acquisition_type' => 'Acquired by',
            'acquired_on' => 'Acquisition date',
            'unit_value' => 'Value per unit',
            'total_value' => 'Total value',
            'voucher_reference' => 'Voucher',
            'book_value' => 'Book value',
            'encumbrances' => 'Encumbrances',
            'image' => 'Photo',
            'notes' => 'Notes',
        ],
        'helpers' => [
            'location' => 'Where it is kept. Afterwards it only changes by moving the item.',
            'initial_quantity' => 'How many identical units were acquired at once. Afterwards it only changes with retirements or count adjustments.',
            'acquired_on' => 'Empty if not known.',
            'unit_value' => 'What each unit cost or, for donations and own production, what it is estimated to be worth. Empty if not known.',
            'voucher_reference' => 'Invoice number, donation record…',
            'book_value' => 'If the association keeps accounts, the value they show.',
            'encumbrances' => 'Charges or liens on the item, if any.',
        ],
        'quantity_of' => ':quantity of :initial',
        'conditions' => [
            'good' => 'Good',
            'worn' => 'Worn',
            'unusable' => 'Unusable',
        ],
        'acquisition_types' => [
            'purchase' => 'Purchase',
            'donation' => 'Donation',
            'own_production' => 'Own production',
        ],
        'filters' => [
            'status' => 'Status',
            'in_force' => 'In force',
            'retired' => 'Retired',
            'all' => 'All',
            'missing' => 'Data to complete',
            'unvalued' => 'Not valued',
            'undated' => 'No date',
        ],
        'totals' => [
            'items' => '{0} No items|{1} :count item|[2,*] :count items',
            'units' => '{0} no units|{1} :count unit|[2,*] :count units',
            'value' => 'Value: :value',
            'unvalued' => '{1} :count not valued|[2,*] :count not valued',
        ],
        'money' => '€:amount',
        'money_decimal' => '.',
        'money_thousands' => ',',
        'unvalued' => 'Not valued',
        'unknown_date' => 'Unknown date',
        'validation' => [
            'acquired_on' => [
                'future' => 'The acquisition date cannot be later than today.',
            ],
            'amount' => 'Write an amount of euros without a sign, with two decimals at most (for example, 12.50).',
            'not_saved' => 'Not saved: check the data, the category or the location may no longer exist.',
        ],
        'delete_description' => 'The item and its history will be deleted for good. Only delete an item created by mistake; an item no longer owned is retired.',
    ],

    'media' => [
        'source' => 'Inventory photos',
        'role' => 'Photo',
    ],
];
