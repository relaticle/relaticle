<?php

declare(strict_types=1);

return [
    'label' => 'attività',
    'plural_label' => 'attività',
    'navigation_label' => 'Attività',
    'fields' => [
        'title' => [
            'label' => 'Titolo',
        ],
        'assignees' => [
            'label' => 'Assegnatari',
            'placeholder' => 'Assegna a un membro',
        ],
        'companies' => [
            'label' => 'Aziende',
        ],
        'people' => [
            'label' => 'Persone',
        ],
        'opportunities' => [
            'label' => 'Opportunità',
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
    'actions' => [
        'copy_url' => 'Copia l\'URL dell\'attività',
        'copy_id' => 'Copia l\'ID dell\'attività',
    ],
    'empty_state' => [
        'description' => 'Le attività che aggiungi compaiono qui.',
    ],
    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importa attività',
                ],
                'import_export' => [
                    'label' => 'Importa / Esporta',
                ],
                'export' => [
                    'label' => 'Esporta attività',
                    'heading' => 'Esporta attività',
                ],
            ],
        ],
    ],
];
