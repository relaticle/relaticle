<?php

declare(strict_types=1);

return [
    'summary' => [
        'approved' => [
            'full' => ':owner hat die E-Mail und Anhänge geteilt',
            'subject' => ':owner hat den Betreff geteilt',
        ],
        'denied' => [
            'full' => ':owner hat Ihre Anfrage nach der E-Mail und den Anhängen abgelehnt',
            'subject' => ':owner hat Ihre Anfrage nach dem Betreff abgelehnt',
        ],
        'expired' => [
            'full' => 'Ihre Anfrage an :owner nach der E-Mail und den Anhängen ist abgelaufen',
            'subject' => 'Ihre Anfrage an :owner nach dem Betreff ist abgelaufen',
        ],
    ],
    'changed' => 'Die Zugriffsrechte haben sich seit der Genehmigung geändert.',
    'unavailable' => 'Diese E-Mail ist nicht verfügbar.',
    'view_request' => 'Anfrage ansehen',
    'retry' => 'Erneut anfragen',
    'approved' => [
        'title' => 'E-Mail-Zugriff genehmigt',
        'body' => ':owner hat Ihre Anfrage genehmigt.',
        'body_without_owner' => 'Ihre Anfrage wurde genehmigt.',
    ],

    'denied' => [
        'title' => 'E-Mail-Zugriff abgelehnt',
        'body' => ':owner hat Ihre Anfrage abgelehnt.',
        'body_without_owner' => 'Ihre Anfrage wurde abgelehnt.',
    ],

    'expired' => [
        'title' => 'Anfrage für E-Mail-Zugriff abgelaufen',
        'body' => ':owner hat nicht rechtzeitig geantwortet.',
        'body_without_owner' => 'Ihre Anfrage ist ohne Antwort abgelaufen.',
    ],

    'mail' => [
        'subject_line' => 'Betreff: :subject',
        'action_view' => 'E-Mail ansehen',
    ],
];
