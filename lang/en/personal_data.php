<?php

declare(strict_types=1);

return [
    'actions' => [
        'label' => 'Actions in the inventory',
        'category' => 'Which goods you added, which movements you recorded and which closings you made or marked as approved',
        'purpose' => 'Knowing who recorded each change in the association\'s inventory',
        'item_registered' => 'A good added',
        'closing_made' => 'Inventory closed',
        'closing_approved' => 'Approval of a closing recorded',
        'fields' => [
            'item' => 'Good',
            'date' => 'Date',
            'closing' => 'Closing',
            'closed_on' => 'Closing date',
            'approved_on' => 'Approval date',
        ],
    ],
];
