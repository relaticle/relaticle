<?php

declare(strict_types=1);

return [
    'title' => 'Riunioni',
    'label' => 'riunione',
    'plural_label' => 'riunioni',
    'columns' => [
        'title' => [
            'label' => 'Titolo',
        ],
        'starts_at' => [
            'label' => 'Orario',
        ],
        'attendees_count' => [
            'label' => 'Partecipanti',
        ],
        'status' => [
            'label' => 'Stato',
        ],
        'response_status' => [
            'label' => 'La mia risposta',
        ],
    ],
    'filters' => [
        'upcoming' => [
            'label' => 'In programma',
        ],
        'past' => [
            'label' => 'Passate',
        ],
    ],

    'actions' => [
        'link_to_record' => [
            'label' => 'Collega al record',
        ],
        'unlink_from_record' => [
            'label' => 'Scollega da questo record',
        ],
    ],
    'notifications' => [
        'linked' => [
            'title' => 'Riunione collegata correttamente.',
        ],
        'unlinked' => [
            'title' => 'Riunione scollegata correttamente.',
        ],
    ],
];
