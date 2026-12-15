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
            'in_use' => 'No se puede borrar: algún bien la usa, aunque esté dado de baja.',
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

    'items' => [
        'navigation' => 'Inventario',
        'model' => [
            'singular' => 'bien',
            'plural' => 'bienes',
        ],
        'sections' => [
            'item' => 'Bien',
            'acquisition' => 'Adquisición y valor',
            'acquisition_description' => 'Todo opcional: si no se sabe la fecha o el valor, déjalos vacíos y complétalos cuando se sepan.',
            'other' => 'Foto y notas',
        ],
        'fields' => [
            'name' => 'Nombre',
            'description' => 'Descripción',
            'category' => 'Categoría',
            'location' => 'Ubicación',
            'initial_quantity' => 'Unidades',
            'quantity' => 'Unidades en vigor',
            'units' => 'Unidades',
            'condition' => 'Estado',
            'acquisition_type' => 'Forma de adquisición',
            'acquired_on' => 'Fecha de adquisición',
            'unit_value' => 'Valor por unidad',
            'total_value' => 'Valor total',
            'voucher_reference' => 'Justificante',
            'book_value' => 'Valor contable',
            'encumbrances' => 'Cargas',
            'image' => 'Foto',
            'notes' => 'Notas',
        ],
        'helpers' => [
            'location' => 'Dónde se guarda. Después solo se cambia trasladando el bien.',
            'initial_quantity' => 'Cuántas unidades iguales se adquirieron a la vez. Después solo cambia con bajas o ajustes de recuento.',
            'acquired_on' => 'Vacía si no se sabe.',
            'unit_value' => 'Lo que costó cada unidad o, en donaciones y fabricación propia, lo que se estima que vale. Vacío si no se sabe.',
            'voucher_reference' => 'Número de factura, de acta de donación…',
            'book_value' => 'Si la asociación lleva contabilidad, el valor que figura en ella.',
            'encumbrances' => 'Cargas o gravámenes que pesen sobre el bien, si los hay.',
        ],
        'quantity_of' => ':quantity de :initial',
        'conditions' => [
            'good' => 'Bueno',
            'worn' => 'Deteriorado',
            'unusable' => 'Inservible',
        ],
        'acquisition_types' => [
            'purchase' => 'Compra',
            'donation' => 'Donación',
            'own_production' => 'Fabricación propia',
        ],
        'filters' => [
            'status' => 'Situación',
            'in_force' => 'En vigor',
            'retired' => 'Dados de baja',
            'all' => 'Todos',
            'missing' => 'Datos por completar',
            'unvalued' => 'Sin valorar',
            'undated' => 'Sin fecha',
        ],
        'totals' => [
            'items' => '{0} Ningún bien|{1} :count bien|[2,*] :count bienes',
            'units' => '{0} ninguna unidad|{1} :count unidad|[2,*] :count unidades',
            'value' => 'Valor: :value',
            'unvalued' => '{1} :count sin valorar|[2,*] :count sin valorar',
        ],
        'money' => ':amount €',
        'money_decimal' => ',',
        'money_thousands' => '.',
        'unvalued' => 'Sin valorar',
        'unknown_date' => 'Fecha desconocida',
        'validation' => [
            'acquired_on' => [
                'future' => 'La fecha de adquisición no puede ser posterior a hoy.',
            ],
            'amount' => 'Escribe un importe en euros sin signo, con dos decimales como mucho (por ejemplo, 12,50).',
            'not_saved' => 'No se ha guardado: revisa los datos, puede que la categoría o la ubicación ya no exista.',
        ],
        'delete_description' => 'El bien y su historial se borrarán para siempre. Borra solo una ficha creada por error; un bien que ya no se tiene se da de baja.',
    ],

    'media' => [
        'source' => 'Fotos del inventario',
        'role' => 'Foto',
    ],
];
