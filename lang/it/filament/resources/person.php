<?php

declare(strict_types=1);

return [
    'label' => 'persona',
    'plural_label' => 'persone',
    'navigation_label' => 'Persone',
    'fields' => [
        'name' => [
            'label' => 'Persona',
        ],
        'company' => [
            'label' => 'Azienda',
        ],
        'company_id' => [
            'label' => 'Azienda',
        ],
        'account_owner_id' => [
            'label' => 'Responsabile',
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
        'description' => 'Le persone che aggiungi o importi compaiono qui.',
    ],
    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importa persone',
                ],
                'import_export' => [
                    'label' => 'Importa / Esporta',
                ],
                'export' => [
                    'label' => 'Esporta persone',
                    'heading' => 'Esporta persone',
                ],
                'create_company' => [
                    'label' => 'Crea azienda',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'company' => [
                        'label' => 'Azienda',
                    ],
                ],
            ],
        ],
    ],
];
