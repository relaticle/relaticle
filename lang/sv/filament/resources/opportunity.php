<?php

declare(strict_types=1);

return [
    'label' => 'affärsmöjlighet',
    'plural_label' => 'affärsmöjligheter',
    'navigation_label' => 'Affärsmöjligheter',

    'fields' => [
        'name' => [
            'label' => 'Affärsmöjlighet',
            'placeholder' => 'Ange namn på affärsmöjlighet',
        ],
        'company_id' => [
            'label' => 'Företag',
        ],
        'contact_id' => [
            'label' => 'Kontaktperson',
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
        'description' => 'Affärsmöjligheter som du lägger till eller importerar visas här.',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importera affärsmöjligheter',
                ],
                'import_export' => [
                    'label' => 'Importera / Exportera',
                ],
                'export' => [
                    'label' => 'Exportera affärsmöjligheter',
                    'heading' => 'Exportera affärsmöjligheter',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'company' => [
                        'label' => 'Företag',
                    ],
                    'contact' => [
                        'label' => 'Kontaktperson',
                    ],
                ],
            ],
        ],
    ],
];
