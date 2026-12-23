<?php

declare(strict_types=1);

return [
    'actions' => [
        'label' => 'Acciones en el inventario',
        'category' => 'Qué bienes diste de alta, qué movimientos registraste y qué cierres hiciste o marcaste como aprobados',
        'purpose' => 'Saber quién ha anotado cada cambio en el inventario de la asociación',
        'item_registered' => 'Alta de un bien',
        'closing_made' => 'Cierre del inventario',
        'closing_approved' => 'Aprobación de un cierre anotada',
        'fields' => [
            'item' => 'Bien',
            'date' => 'Fecha',
            'closing' => 'Cierre',
            'closed_on' => 'Fecha del cierre',
            'approved_on' => 'Fecha de aprobación',
        ],
    ],
];
