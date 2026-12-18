<?php

declare(strict_types=1);

return [
    'title' => 'Möten',
    'label' => 'möte',
    'plural_label' => 'möten',

    'columns' => [
        'title' => [
            'label' => 'Titel',
        ],
        'starts_at' => [
            'label' => 'Tid',
        ],
        'attendees_count' => [
            'label' => 'Deltagare',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'response_status' => [
            'label' => 'Mitt svar',
        ],
    ],

    'actions' => [
        'link_to_record' => [
            'label' => 'Länka till post',
        ],
        'unlink_from_record' => [
            'label' => 'Ta bort länk från den här posten',
        ],
    ],

    'notifications' => [
        'linked' => [
            'title' => 'Mötet länkades.',
        ],
        'unlinked' => [
            'title' => 'Länken till mötet togs bort.',
        ],
    ],
];
