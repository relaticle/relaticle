<?php

declare(strict_types=1);

return [
    'title' => ':name begärde e-poståtkomst',
    'title_without_requester' => 'Någon begärde e-poståtkomst',
    'requested_by_subject' => ':name begärde ämnesraden',
    'requested_by_full' => ':name begärde e-postmeddelandet och bilagorna',
    'from' => 'Från :name',
    'to' => 'Till :name',
    'level' => [
        'full' => 'Hela e-postmeddelandet och bilagor',
        'subject' => 'Endast ämne',
    ],
    'review' => 'Granska e-post',
    'share' => 'Dela ämne',
    'share_email' => 'Dela e-post och bilagor',
    'share_full' => 'Dela e-post och bilagor med :name',
    'share_subject' => 'Dela ämne med :name',
    'deny_request' => 'Neka förfrågan från :name',
    'sent' => 'Skickade förfrågningar',

    'mail' => [
        'subject' => ':name begärde e-poståtkomst',
        'line' => ':name bad om åtkomst till ett av dina e-postmeddelanden.',
        'level_line' => 'Begärt: :level',
        'subject_line' => 'Ämne: :subject',
        'action' => 'Granska e-post',
    ],
];
