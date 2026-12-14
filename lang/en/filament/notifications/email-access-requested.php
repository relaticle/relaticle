<?php

declare(strict_types=1);

return [
    'title' => ':name requested email access',
    'title_without_requester' => 'Someone requested email access',
    'requested_by_subject' => ':name requested the subject',
    'requested_by_full' => ':name requested the email and attachments',
    'from' => 'From :name',
    'to' => 'To :name',
    'level' => [
        'full' => 'Full email and attachments',
        'subject' => 'Subject only',
    ],
    'review' => 'Review email',
    'share' => 'Share subject',
    'share_email' => 'Share email and attachments',
    'share_full' => 'Share email and attachments with :name',
    'share_subject' => 'Share subject with :name',
    'deny_request' => 'Deny request from :name',
    'sent' => 'Sent requests',

    'mail' => [
        'subject' => ':name requested email access',
        'line' => ':name asked for access to one of your emails.',
        'level_line' => 'Requested: :level',
        'subject_line' => 'Subject: :subject',
        'action' => 'Review email',
    ],
];
