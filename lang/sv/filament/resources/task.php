<?php

declare(strict_types=1);

return [
    'label' => 'uppgift',
    'plural_label' => 'uppgifter',
    'navigation_label' => 'Uppgifter',

    'fields' => [
        'title' => [
            'label' => 'Titel',
        ],
        'assignees' => [
            'label' => 'Tilldelade',
            'placeholder' => 'Tilldela en medlem',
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

    'actions' => [
        'copy_url' => 'Kopiera uppgiftens URL',
        'copy_id' => 'Kopiera uppgifts-ID',
    ],

    'empty_state' => [
        'description' => 'Uppgifter som du lägger till visas här.',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importera uppgifter',
                ],
                'import_export' => [
                    'label' => 'Importera / Exportera',
                ],
                'export' => [
                    'label' => 'Exportera uppgifter',
                    'heading' => 'Exportera uppgifter',
                ],
            ],
        ],
    ],
];
