<?php

declare(strict_types=1);

return [
    'label' => 'azienda',
    'plural_label' => 'aziende',
    'navigation_label' => 'Aziende',
    'fields' => [
        'name' => [
            'label' => 'Azienda',
        ],
        'account_owner' => [
            'label' => 'Responsabile',
        ],
        'account_owner_id' => [
            'label' => 'Responsabile',
        ],
        'created_by' => [
            'label' => 'Creato da',
        ],
        'creator' => [
            'label' => 'Creato da',
        ],
        'created_at' => [
            'label' => 'Data di creazione',
        ],
        'updated_at' => [
            'label' => 'Ultimo aggiornamento',
        ],
        'deleted_at' => [
            'label' => 'Eliminato il',
        ],
    ],
    'empty_state' => [
        'description' => 'Le aziende che aggiungi o importi compaiono qui.',
    ],
    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importa aziende',
                ],
                'import_export' => [
                    'label' => 'Importa / Esporta',
                ],
                'export' => [
                    'label' => 'Esporta aziende',
                    'heading' => 'Esporta aziende',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'account_owner' => [
                        'label' => 'Responsabile',
                    ],
                ],
            ],
            'activity_log' => [
                'description' => 'Tutta la cronologia di questa azienda, raggruppata per settimana.',
            ],
        ],
    ],
];
