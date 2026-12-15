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
        'movements' => [
            'group' => 'Movements',
            'fields' => [
                'units' => 'Units',
                'reason' => 'Reason',
                'occurred_on' => 'Date',
                'note' => 'Note',
                'location' => 'New location',
                'quantity' => 'Units there are',
            ],
            'helpers' => [
                'units' => 'How many are retired, of :quantity in force.',
                'occurred_on' => 'The day it happened; it may be earlier than today.',
                'retire_note' => 'Required when the reason is «Other».',
                'location' => 'It is now in «:location». Every unit is moved.',
                'quantity' => 'There are :quantity on record (:initial were added). To retire units, use «Retire».',
                'adjust_note' => 'Why the count did not match.',
            ],
            'reasons' => [
                'broken' => 'Broken',
                'lost' => 'Lost',
                'sold' => 'Sold',
                'donated' => 'Given to another organisation',
                'other' => 'Other',
            ],
            'types' => [
                'acquired' => 'Added',
                'retired' => 'Retired',
                'relocated' => 'Moved',
                'condition_changed' => 'Condition changed',
                'corrected' => 'Corrected',
                'imported' => 'Imported',
                'count_adjusted' => 'Count adjusted',
            ],
            'retire' => [
                'label' => 'Retire',
                'heading' => 'Retire «:name»',
                'description' => 'Retired units no longer count in the inventory, but stay in the history.',
                'submit' => 'Retire',
                'confirmation' => 'I understand every unit is retired and the item stays only in the history',
                'done' => 'Retirement recorded',
            ],
            'relocate' => [
                'label' => 'Move',
                'heading' => 'Move «:name»',
                'description' => 'To keep some units elsewhere, retire those that leave and add another item.',
                'submit' => 'Move',
                'done' => 'Move recorded',
            ],
            'adjust_count' => [
                'label' => 'Adjust count',
                'heading' => 'Adjust the count of «:name»',
                'description' => 'Puts right a mistyped quantity or a count that does not match, up or down. The units it was added with do not change.',
                'submit' => 'Adjust',
                'done' => 'Count adjusted',
            ],
            'history' => [
                'label' => 'View history',
                'heading' => 'History of «:name»',
                'close' => 'Close',
                'empty' => 'This item has no movements.',
                'note' => 'Note: :note',
                'by' => 'Recorded by :name',
                'recorded_at' => 'on :when',
                'by_nameless' => 'Recorded by an account without a public name',
                'no_author' => 'No author on record',
            ],
            'details' => [
                'units' => 'Units: :delta',
                'reason' => 'Reason: :reason',
                'relocated' => 'From «:from» to «:to»',
                'unknown_location' => 'unnamed location',
                'change' => ':field: :from → :to',
                'empty' => 'empty',
                'image' => [
                    'added' => ':field: added',
                    'replaced' => ':field: replaced',
                    'removed' => ':field: removed',
                ],
            ],
            'validation' => [
                'occurred_on' => [
                    'future' => 'The date cannot be later than today.',
                ],
            ],
            'refusals' => [
                'nothing_in_force' => 'Every unit of this item is retired already.',
                'units_out_of_range' => 'There are not so many units in force: someone may have just changed them.',
                'note_required' => 'Write a note that explains why.',
                'same_location' => 'The item is in that location already.',
                'count_unchanged' => 'That is the quantity on record already: there is nothing to adjust.',
                'count_to_zero' => 'If no unit is left, retire the item.',
                'every_unit_unconfirmed' => 'Every unit left would be retired: tick the box to confirm it.',
                'not_saved' => 'Not saved: check the data, the item or the location may no longer exist.',
            ],
        ],
        'delete_description' => 'The item and its history will be deleted for good. Only delete an item created by mistake; an item no longer owned is retired.',
    ],

    'media' => [
        'source' => 'Inventory photos',
        'role' => 'Photo',
    ],
];
