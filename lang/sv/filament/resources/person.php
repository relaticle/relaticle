<?php

declare(strict_types=1);

return [
    'label' => 'person',
    'plural_label' => 'personer',
    'navigation_label' => 'Personer',

    'fields' => [
        'name' => [
            'label' => 'Person',
        ],
        'company' => [
            'label' => 'Företag',
        ],
        'company_id' => [
            'label' => 'Företag',
        ],
        'account_owner_id' => [
            'label' => 'Kundansvarig',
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

    'empty_state' => [
        'description' => 'Personer som du lägger till eller importerar visas här.',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importera personer',
                ],
                'import_export' => [
                    'label' => 'Importera / Exportera',
                ],
                'export' => [
                    'label' => 'Exportera personer',
                    'heading' => 'Exportera personer',
                ],
                'create_company' => [
                    'label' => 'Skapa företag',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'company' => [
                        'label' => 'Företag',
                    ],
                ],
            ],
        ],
    ],
];
