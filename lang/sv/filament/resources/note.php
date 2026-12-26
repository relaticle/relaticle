<?php

declare(strict_types=1);

return [
    'label' => 'anteckning',
    'plural_label' => 'anteckningar',
    'navigation_label' => 'Anteckningar',

    'fields' => [
        'title' => [
            'label' => 'Titel',
        ],
        'companies' => [
            'label' => 'Företag',
        ],
        'people' => [
            'label' => 'Personer',
        ],
        'opportunities' => [
            'label' => 'Affärsmöjligheter',
        ],
        'creator' => [
            'label' => 'Skapad av',
        ],
        'created_at' => [
            'label' => 'Skapad',
        ],
        'updated_at' => [
            'label' => 'Uppdaterad',
        ],
        'deleted_at' => [
            'label' => 'Borttagen',
        ],
    ],

    'filters' => [
        'creation_source' => [
            'label' => 'Skapandekälla',
        ],
    ],

    'created_periods' => [
        'today' => 'Skapad idag',
        'this_week' => 'Skapad denna vecka',
        'this_month' => 'Skapad denna månad',
        'this_year' => 'Skapad i år',
        'earlier' => 'Skapad tidigare',
    ],

    'cards' => [
        'untitled' => 'Namnlös anteckning',
        'no_content' => 'Den här anteckningen har inget innehåll.',
        'today' => 'Idag',
        'yesterday' => 'Igår',
        'deleted' => 'Borttagen',
    ],

    'empty_state' => [
        'description' => 'Anteckningar som du lägger till visas här.',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importera anteckningar',
                ],
                'import_export' => [
                    'label' => 'Importera / Exportera',
                ],
                'export' => [
                    'label' => 'Exportera anteckningar',
                    'heading' => 'Exportera anteckningar',
                ],
            ],
        ],
    ],
];
