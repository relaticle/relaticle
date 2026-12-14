<?php

declare(strict_types=1);

return [
    'summary' => [
        'approved' => [
            'full' => ':owner shared the email and attachments',
            'subject' => ':owner shared the subject',
        ],
        'denied' => [
            'full' => ':owner denied your request for the email and attachments',
            'subject' => ':owner denied your request for the subject',
        ],
        'expired' => [
            'full' => 'Your request to :owner for the email and attachments expired',
            'subject' => 'Your request to :owner for the subject expired',
        ],
    ],
    'changed' => 'Access has changed since approval.',
    'unavailable' => 'This email is unavailable.',
    'view_request' => 'View request',
    'retry' => 'Request again',
    'approved' => [
        'title' => 'Email access approved',
        'body' => ':owner approved your request.',
        'body_without_owner' => 'Your request was approved.',
    ],

    'denied' => [
        'title' => 'Email access denied',
        'body' => ':owner denied your request.',
        'body_without_owner' => 'Your request was denied.',
    ],

    'expired' => [
        'title' => 'Email access request expired',
        'body' => ':owner did not respond in time.',
        'body_without_owner' => 'Your request expired without a response.',
    ],

    'mail' => [
        'subject_line' => 'Subject: :subject',
        'action_view' => 'View email',
    ],
];
