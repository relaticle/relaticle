<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Åtkomstförfrågningar',
    'filters' => [
        'direction' => 'Riktning',
        'incoming' => 'Inkommande',
        'outgoing' => 'Skickade',
        'status' => 'Status',
    ],
    'statuses' => [
        'pending' => 'Väntande',
        'approved' => 'Godkänd',
        'denied' => 'Nekad',
        'cancelled' => 'Avbruten',
        'expired' => 'Utgången',
    ],
    'columns' => [
        'requested_by' => 'Begärd av',
        'sent_to' => 'Skickad till',
        'email' => 'E-post',
        'access' => 'Åtkomst',
        'requested' => 'Begärd',
    ],
    'search' => [
        'placeholder' => 'Sök förfrågningar…',
    ],
    'request' => [
        'requested_incoming' => 'begärde åtkomst',
        'requested_outgoing' => 'du begärde åtkomst',
        'unknown_user' => 'Okänd användare',
        'email_unavailable' => 'Det tillhörande e-postmeddelandet är inte längre tillgängligt.',
    ],
    'empty' => [
        'filtered_heading' => [
            'pending' => 'Inga väntande förfrågningar',
            'approved' => 'Inga godkända förfrågningar',
            'denied' => 'Inga nekade förfrågningar',
            'cancelled' => 'Inga avbrutna förfrågningar',
            'expired' => 'Inga utgångna förfrågningar',
        ],
        'filtered_description' => 'Prova ett annat filter eller rensa det aktiva filtret.',
        'show_all' => 'Visa alla',
        'show_sent' => 'Visa skickade förfrågningar',
        'unavailable' => 'Den här förfrågan är inte tillgänglig.',
        'incoming_heading' => 'Inga inkommande förfrågningar',
        'outgoing_heading' => 'Inga skickade förfrågningar',
        'incoming_description' => 'När någon ber om åtkomst till ett av dina privata e-postmeddelanden visas det här.',
        'outgoing_description' => 'Du har inte begärt åtkomst till något e-postmeddelande ännu.',
    ],
    'actions' => [
        'all_sent' => 'Alla skickade förfrågningar',
        'open_email' => 'Öppna e-post',
        'deny' => [
            'label' => 'Neka',
            'modal_heading' => 'Neka åtkomstförfrågan',
            'modal_description' => 'Neka åtkomstförfrågan från :name?',
            'modal_submit_label' => 'Neka',
        ],
        'cancel' => [
            'label' => 'Avbryt förfrågan',
            'modal_heading' => 'Avbryt åtkomstförfrågan',
            'modal_description' => 'Dra tillbaka din åtkomstförfrågan för e-post från :name?',
            'keep' => 'Behåll förfrågan',
            'modal_submit_label' => 'Avbryt förfrågan',
        ],
        'fallback_user' => 'den här användaren',
    ],
    'notifications' => [
        'approved' => 'Åtkomstförfrågan godkänd.',
        'denied' => 'Åtkomstförfrågan nekad.',
        'cancelled' => 'Åtkomstförfrågan avbruten.',
        'no_longer_pending' => 'Den här förfrågan väntar inte längre.',
    ],
];
