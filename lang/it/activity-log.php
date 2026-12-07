<?php

declare(strict_types=1);

return [
    'events' => [
        'email_sent' => [
            'label' => 'Email inviata',
            'inline' => 'email inviata',
            'badge' => 'Inviata',
        ],
        'email_received' => [
            'label' => 'Email ricevuta',
            'inline' => 'email ricevuta',
            'badge' => 'Ricevuta',
        ],
        'note_created' => [
            'label' => 'Nota',
            'inline' => 'nota',
        ],
        'task_created' => [
            'label' => 'Attività',
            'inline' => 'attività',
        ],
        'meeting.created' => [
            'label' => 'Riunione pianificata',
            'inline' => 'riunione pianificata',
        ],
        'meeting.cancelled' => [
            'label' => 'Riunione annullata',
            'inline' => 'riunione annullata',
        ],
    ],
];
