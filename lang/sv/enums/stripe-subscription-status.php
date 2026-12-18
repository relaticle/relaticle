<?php

declare(strict_types=1);

return [
    'active' => 'Aktiv',
    'trialing' => 'Testperiod',
    'past_due' => 'Förfallen',
    'unpaid' => 'Obetald',
    'canceled' => 'Avslutad',
    'incomplete' => 'Ofullständig',
    'incomplete_expired' => 'Ofullständig (utgången)',
    'paused' => 'Pausad',
    'descriptions' => [
        'active' => 'Betald och aktiv. Den senaste fakturan debiterades utan problem.',
        'trialing' => 'Inne i en testperiod hos Stripe. Inget har debiterats ännu.',
        'past_due' => 'Den senaste fakturan misslyckades. Stripe försöker igen och åtkomsten förblir öppen tills försöken avslutas.',
        'unpaid' => 'Stripe har förbrukat sina nya försök och slutat försöka. Åtkomsten har upphört.',
        'canceled' => 'Avslutad. Inga fler fakturor kommer att utfärdas.',
        'incomplete' => 'Den första betalningen slutfördes aldrig, så prenumerationen startade aldrig.',
        'incomplete_expired' => 'Den första betalningen avbröts och Stripe lät försöket gå ut.',
        'paused' => 'Pausad i slutet av en testperiod utan registrerad betalningsmetod.',
    ],
];
