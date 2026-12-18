<?php

declare(strict_types=1);

return [
    'events' => [
        'email_sent' => [
            'label' => 'E-post skickat',
            'inline' => 'e-post skickat',
            'badge' => 'Skickat',
        ],
        'email_received' => [
            'label' => 'E-post mottaget',
            'inline' => 'e-post mottaget',
            'badge' => 'Mottaget',
        ],
        'note_created' => [
            'label' => 'Anteckning',
            'inline' => 'anteckning',
        ],
        'task_created' => [
            'label' => 'Uppgift',
            'inline' => 'uppgift',
        ],
        'meeting.created' => [
            'label' => 'Möte bokat',
            'inline' => 'möte bokat',
        ],
        'meeting.cancelled' => [
            'label' => 'Möte avbokat',
            'inline' => 'möte avbokat',
        ],
    ],
];
