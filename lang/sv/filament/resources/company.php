<?php

declare(strict_types=1);

return [
    'label' => 'företag',
    'plural_label' => 'företag',
    'navigation_label' => 'Företag',

    'fields' => [
        'name' => [
            'label' => 'Företag',
        ],
        'account_owner' => [
            'label' => 'Kundansvarig',
        ],
        'account_owner_id' => [
            'label' => 'Kundansvarig',
        ],
        'created_by' => [
            'label' => 'Skapad av',
        ],
        'creator' => [
            'label' => 'Skapad av',
        ],
        'created_at' => [
            'label' => 'Skapandedatum',
        ],
        'updated_at' => [
            'label' => 'Senast uppdaterad',
        ],
        'deleted_at' => [
            'label' => 'Borttagen',
        ],
    ],

    'empty_state' => [
        'description' => 'Företag som du lägger till eller importerar visas här.',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importera företag',
                ],
                'import_export' => [
                    'label' => 'Importera / Exportera',
                ],
                'export' => [
                    'label' => 'Exportera företag',
                    'heading' => 'Exportera företag',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'account_owner' => [
                        'label' => 'Kundansvarig',
                    ],
                ],
            ],
            'activity_log' => [
                'description' => 'All aktivitet för det här företaget, grupperad per vecka.',
            ],
        ],
    ],
];
