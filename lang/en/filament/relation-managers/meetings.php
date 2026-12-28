<?php

declare(strict_types=1);

return [
    'title' => 'Meetings',
    'label' => 'meeting',
    'plural_label' => 'meetings',

    'columns' => [
        'title' => [
            'label' => 'Title',
        ],
        'starts_at' => [
            'label' => 'Time',
        ],
        'attendees_count' => [
            'label' => 'Attendees',
        ],
        'status' => [
            'label' => 'Status',
        ],
        'response_status' => [
            'label' => 'My RSVP',
        ],
    ],

    'filters' => [
        'upcoming' => [
            'label' => 'Upcoming',
        ],
        'past' => [
            'label' => 'Past',
        ],
    ],

    'actions' => [
        'link_to_record' => [
            'label' => 'Link to record',
        ],
        'unlink_from_record' => [
            'label' => 'Unlink from this record',
        ],
    ],

    'notifications' => [
        'linked' => [
            'title' => 'Meeting linked successfully.',
        ],
        'unlinked' => [
            'title' => 'Meeting unlinked successfully.',
        ],
    ],
];
