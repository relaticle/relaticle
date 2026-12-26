<?php

declare(strict_types=1);

return [
    'summary' => [
        'approved' => [
            'full' => ':owner delade e-postmeddelandet och bilagorna',
            'subject' => ':owner delade ämnesraden',
        ],
        'denied' => [
            'full' => ':owner nekade din förfrågan om e-postmeddelandet och bilagorna',
            'subject' => ':owner nekade din förfrågan om ämnesraden',
        ],
        'expired' => [
            'full' => 'Din förfrågan till :owner om e-postmeddelandet och bilagorna gick ut',
            'subject' => 'Din förfrågan till :owner om ämnesraden gick ut',
        ],
    ],
    'changed' => 'Åtkomsten har ändrats sedan godkännandet.',
    'unavailable' => 'Det här e-postmeddelandet är inte tillgängligt.',
    'view_request' => 'Visa förfrågan',
    'retry' => 'Begär igen',
    'approved' => [
        'title' => 'E-poståtkomst godkänd',
        'body' => ':owner godkände din förfrågan.',
        'body_without_owner' => 'Din förfrågan godkändes.',
    ],

    'denied' => [
        'title' => 'E-poståtkomst nekad',
        'body' => ':owner nekade din förfrågan.',
        'body_without_owner' => 'Din förfrågan nekades.',
    ],

    'expired' => [
        'title' => 'Förfrågan om e-poståtkomst gick ut',
        'body' => ':owner svarade inte i tid.',
        'body_without_owner' => 'Din förfrågan gick ut utan svar.',
    ],

    'mail' => [
        'subject_line' => 'Ämne: :subject',
        'action_view' => 'Visa e-post',
    ],
];
