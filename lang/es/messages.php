<?php

declare(strict_types=1);

return [
    'title' => 'Inventario',

    'permissions' => [
        'view_any' => 'Ver el inventario',
        'view_any_description' => 'Ver los bienes, su historial y los cierres del inventario, y exportarlos e imprimirlos.',
        'manage' => 'Gestionar el inventario',
        'manage_description' => 'Dar de alta, editar, dar de baja, trasladar e importar bienes, y gestionar las categorías y las ubicaciones.',
        'close' => 'Cerrar y aprobar el inventario',
        'close_description' => 'Cerrar el inventario de un ejercicio, reabrir un cierre sin aprobar y marcarlo como aprobado en asamblea.',
    ],

    'catalogues' => [
        'fields' => [
            'name' => 'Nombre',
            'updated_at' => 'Última modificación',
        ],
        'validation' => [
            'name_blank' => 'Escribe un nombre.',
            'name_taken' => 'Ya hay otra con este nombre.',
        ],
        'delete' => [
            'confirmation' => 'Entiendo que no se puede deshacer',
        ],
    ],

    'categories' => [
        'navigation' => 'Categorías de inventario',
        'model' => [
            'singular' => 'categoría de inventario',
            'plural' => 'categorías de inventario',
        ],
        'delete_description' => 'La categoría se borrará para siempre.',
    ],

    'locations' => [
        'navigation' => 'Ubicaciones de inventario',
        'model' => [
            'singular' => 'ubicación de inventario',
            'plural' => 'ubicaciones de inventario',
        ],
        'fields' => [
            'description' => 'Descripción',
        ],
        'helpers' => [
            'description' => 'Opcional: lo que ayude a encontrar los bienes que se guardan aquí.',
        ],
        'delete_description' => 'La ubicación se borrará para siempre.',
    ],
];
