<?php

declare(strict_types=1);

return [
    'fields' => [
        'name' => [
            'label' => 'Nome del modello',
        ],
        'subject' => [
            'label' => 'Oggetto',
        ],
        'body_html' => [
            'label' => 'Corpo',
        ],
        'is_shared' => [
            'label' => 'Condividi con lo spazio di lavoro',
            'helper_text' => 'Tutti i membri del tuo spazio di lavoro possono usare questo modello.',
        ],
    ],
    'columns' => [
        'subject' => [
            'placeholder' => '—',
        ],
        'is_shared' => [
            'label' => 'Condiviso',
        ],
        'creator' => [
            'label' => 'Creato da',
            'placeholder' => '—',
        ],
        'created_at' => [
            'label' => 'Data di creazione',
        ],
    ],
    'empty' => [
        'heading' => 'Nessun modello',
        'description' => 'Salva un messaggio che invii spesso per poterlo riutilizzare.',
    ],
    'actions' => [
        'create' => [
            'label' => 'Nuovo modello',
        ],
        'edit' => [
            'label' => 'Modifica modello',
        ],
        'delete' => [
            'label' => 'Elimina',
        ],
    ],
];
