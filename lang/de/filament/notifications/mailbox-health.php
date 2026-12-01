<?php

declare(strict_types=1);

return [
    'stale' => [
        'owner' => [
            'title' => 'Ihr Postfach synchronisiert nicht mehr',
            'body' => 'Ihr Postfach :mailbox wurde seit einem Tag nicht synchronisiert. Verbinden Sie es neu, um neue E-Mails zu empfangen.',
        ],
        'admin' => [
            'title' => 'Ein Postfach synchronisiert nicht mehr',
            'body' => ':owner hat :mailbox verbunden, und es wurde seit Tagen nicht synchronisiert. Bitten Sie :owner, es neu zu verbinden.',
        ],
    ],
    'reauth_required' => [
        'owner' => [
            'title' => 'Verbinden Sie Ihr Postfach neu',
            'body' => 'Verbinden Sie :mailbox neu. Relaticle hat den Zugriff darauf verloren.',
        ],
        'admin' => [
            'title' => 'Ein Postfach muss neu verbunden werden',
            'body' => 'Relaticle hat den Zugriff auf :mailbox verloren, das :owner verbunden hat. Bitten Sie :owner, es neu zu verbinden.',
        ],
    ],
    'error' => [
        'owner' => [
            'title' => 'Ihr Postfach synchronisiert nicht mehr',
            'body' => 'Die E-Mail-Synchronisierung für :mailbox ist fehlgeschlagen. Verbinden Sie es neu, um neue E-Mails zu empfangen.',
        ],
        'admin' => [
            'title' => 'Ein Postfach synchronisiert nicht mehr',
            'body' => 'Die E-Mail-Synchronisierung für :mailbox, verbunden von :owner, schlägt immer wieder fehl. Bitten Sie :owner, es neu zu verbinden.',
        ],
    ],
    'paused_billing' => [
        'owner' => [
            'title' => 'Die E-Mail-Synchronisierung ist pausiert',
            'body' => 'Die E-Mail-Synchronisierung für :mailbox ist pausiert, bis die Abrechnung wieder aufgenommen wird.',
        ],
        'admin' => [
            'title' => 'Die E-Mail-Synchronisierung ist pausiert',
            'body' => 'Die E-Mail-Synchronisierung für :mailbox, verbunden von :owner, ist pausiert, bis die Abrechnung wieder aufgenommen wird.',
        ],
    ],
    'actions' => [
        'reconnect' => 'Postfach neu verbinden',
        'billing' => 'Abrechnung ansehen',
    ],
    'mail' => [
        'greeting' => 'Hallo :name,',
    ],
];
