<?php

declare(strict_types=1);

return [
    'title' => ':name ha richiesto l\'accesso a un\'email',
    'title_without_requester' => 'Qualcuno ha richiesto l\'accesso a un\'email',
    'requested_by_subject' => ':name ha chiesto di vedere l\'oggetto',
    'requested_by_full' => ':name ha chiesto di vedere l\'email e gli allegati',
    'from' => 'Da :name',
    'to' => 'A :name',
    'level' => [
        'full' => 'Email completa e allegati',
        'subject' => 'Solo oggetto',
    ],
    'review' => 'Esamina l\'email',
    'share' => 'Condividi l\'oggetto',
    'share_email' => 'Condividi l\'email e gli allegati',
    'share_full' => 'Condividi l\'email e gli allegati con :name',
    'share_subject' => 'Condividi l\'oggetto con :name',
    'deny_request' => 'Rifiuta la richiesta di :name',
    'sent' => 'Richieste inviate',
    'mail' => [
        'subject' => ':name ha richiesto l\'accesso a un\'email',
        'line' => ':name ha chiesto l\'accesso a una delle tue email.',
        'level_line' => 'Richiesto: :level',
        'subject_line' => 'Oggetto: :subject',
        'action' => 'Esamina l\'email',
    ],
];
