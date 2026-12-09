<?php

declare(strict_types=1);

return [
    'label' => 'nota',
    'plural_label' => 'note',
    'navigation_label' => 'Note',
    'fields' => [
        'title' => [
            'label' => 'Titolo',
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
    'filters' => [
        'creation_source' => [
            'label' => 'Origine della creazione',
        ],
    ],
    'created_periods' => [
        'today' => 'Create oggi',
        'this_week' => 'Create questa settimana',
        'this_month' => 'Create questo mese',
        'this_year' => 'Create quest\'anno',
        'earlier' => 'Create in precedenza',
    ],
    'cards' => [
        'untitled' => 'Nota senza titolo',
        'no_content' => 'Questa nota non ha contenuto.',
        'today' => 'Oggi',
        'yesterday' => 'Ieri',
        'deleted' => 'Eliminata',
    ],
    'empty_state' => [
        'description' => 'Le note che aggiungi compaiono qui.',
    ],
    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'Importa note',
                ],
                'import_export' => [
                    'label' => 'Importa / Esporta',
                ],
                'export' => [
                    'label' => 'Esporta note',
                    'heading' => 'Esporta note',
                ],
            ],
        ],
    ],
];
