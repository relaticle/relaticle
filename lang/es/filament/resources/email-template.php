<?php

declare(strict_types=1);

return [
    'fields' => [
        'name' => [
            'label' => 'Nombre de la plantilla',
        ],
        'subject' => [
            'label' => 'Asunto',
        ],
        'body_html' => [
            'label' => 'Cuerpo',
        ],
        'is_shared' => [
            'label' => 'Compartir con el espacio de trabajo',
            'helper_text' => 'Todos los miembros de su espacio de trabajo pueden usar esta plantilla.',
        ],
    ],

    'columns' => [
        'subject' => [
            'placeholder' => '—',
            'label' => 'Asunto',
        ],
        'is_shared' => [
            'label' => 'Compartida',
            'shared' => 'Compartida con el espacio de trabajo',
            'private' => 'Solo usted',
        ],
        'creator' => [
            'label' => 'Creada por',
            'placeholder' => '—',
        ],
        'created_at' => [
            'label' => 'Creada',
        ],
        'name' => [
            'label' => 'Nombre',
        ],
    ],

    'empty' => [
        'heading' => 'No hay plantillas',
        'description' => 'Guarde un mensaje que envíe con frecuencia para reutilizarlo.',
    ],

    'actions' => [
        'create' => [
            'label' => 'Nueva plantilla',
        ],
        'edit' => [
            'label' => 'Editar plantilla',
        ],
        'delete' => [
            'label' => 'Eliminar',
        ],
        'bulk_delete' => [
            'label' => 'Eliminar seleccionados',
        ],
    ],
];
