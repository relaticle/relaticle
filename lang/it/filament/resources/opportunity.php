<?php

declare(strict_types=1);

return [
    'label' => 'opportunità',
    'plural_label' => 'opportunità',
    'navigation_label' => 'Opportunità',
    'fields' => [
        'name' => [
            'label' => 'Opportunità',
            'placeholder' => 'Inserisci il titolo dell\'opportunità',
        ],
        'company_id' => [
            'label' => 'Azienda',
        ],
        'contact_id' => [
            'label' => 'Referente',
        ],
        'creator' => [
            'label' => 'Creato da',
        ],
        'created_at' => [
            'label' => 'Creato il',
        ],
        'updated_at' => [
            'label' => 'Aggiornato il',
        ],
        'deleted_at' => [
            'label' => 'Eliminato il',
        ],
    ],
    'empty_state' => [
        'description' => 'Le opportunità che aggiungi o importi compaiono qui.',
    ],
    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importa opportunità',
                ],
                'import_export' => [
                    'label' => 'Importa / Esporta',
                ],
                'export' => [
                    'label' => 'Esporta opportunità',
                    'heading' => 'Esporta opportunità',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'company' => [
                        'label' => 'Azienda',
                    ],
                    'contact' => [
                        'label' => 'Referente',
                    ],
                ],
            ],
        ],
    ],
];
