<?php

declare(strict_types=1);

return [
    'fields' => [
        'name' => [
            'label' => 'Mallnamn',
        ],
        'subject' => [
            'label' => 'Ämne',
        ],
        'body_html' => [
            'label' => 'Innehåll',
        ],
        'is_shared' => [
            'label' => 'Dela med arbetsytan',
            'helper_text' => 'Alla i din arbetsyta kan använda den här mallen.',
        ],
    ],

    'columns' => [
        'subject' => [
            'placeholder' => '—',
        ],
        'is_shared' => [
            'label' => 'Delad',
        ],
        'creator' => [
            'label' => 'Skapad av',
            'placeholder' => '—',
        ],
        'created_at' => [
            'label' => 'Skapad',
        ],
    ],

    'empty' => [
        'heading' => 'Inga mallar',
        'description' => 'Spara ett meddelande du skickar ofta så att du kan återanvända det.',
    ],

    'actions' => [
        'create' => [
            'label' => 'Ny mall',
        ],
        'edit' => [
            'label' => 'Redigera mall',
        ],
        'delete' => [
            'label' => 'Ta bort',
        ],
    ],
];
