<?php

declare(strict_types=1);

return [
    'actions' => [
        'manage_sharing' => [
            'label' => 'Delning',
            'modal_heading' => 'Delningsinställningar',
            'submit' => 'Spara',
        ],
        'summarize_thread' => [
            'label' => 'Sammanfatta tråd',
            'modal_heading' => 'AI-sammanfattning av tråd',
            'empty' => 'Det finns ingen sammanfattning tillgänglig för den här tråden.',
            'failed' => 'AI-leverantören kunde inte generera en sammanfattning. Försök igen senare.',
            'generated' => 'Genererad :time',
            'copy' => 'Kopiera',
            'copied' => 'Kopierat',
        ],
        'request_access' => [
            'label' => 'Begär åtkomst',
            'modal_heading' => 'Begär åtkomst',
            'scope' => 'Om det godkänns får bara du åtkomst till just det här e-postmeddelandet.',
            'recipient' => ':name kommer att få din förfrågan.',
            'submit' => 'Skicka förfrågan',
            'waiting' => 'Väntar på :name',
        ],
        'approve_access_request' => [
            'modal_heading' => 'Godkänn åtkomstförfrågan',
        ],
        'deny_access_request' => [
            'modal_heading' => 'Neka åtkomstförfrågan',
        ],
    ],
    'fields' => [
        'privacy_tier' => [
            'label' => 'Vem kan se det här e-postmeddelandet?',
        ],
        'shares' => [
            'label' => 'Dela med specifika kollegor',
        ],
        'shared_with' => [
            'label' => 'Kollega',
        ],
        'tier' => [
            'label' => 'Åtkomstnivå',
        ],
        'tier_requested' => [
            'label' => 'Begärd åtkomstnivå',
            'descriptions' => [
                'subject' => 'Du kan se ämnet, men inte brödtexten eller bilagor.',
                'full' => 'Du kan läsa ämne och brödtext och öppna bilagor.',
            ],
        ],
    ],
    'empty' => [
        'heading' => 'Ingen e-post',
        'description' => 'Den här posten har inga e-postmeddelanden, eller så är de dolda på grund av behörigheter.',
        'compose' => 'Skriv',
    ],
    'protected' => [
        'heading' => 'Inget att visa här',
        'description' => 'Den här posten är skyddad. Dess e-post och möten förblir dolda här.',
    ],
    'blocked' => [
        'heading' => 'Inget att visa här',
        'description' => 'Den här posten är blockerad. Dess e-post och möten förblir dolda här.',
    ],

    'notifications' => [
        'sharing_saved' => [
            'title' => 'Delningsinställningarna sparades.',
        ],
        'sharing_unavailable' => [
            'title' => 'Integritetsinställningar hindrar delning av det här e-postmeddelandet.',
        ],
        'pending_request' => [
            'title' => 'Du har redan en väntande förfrågan för det här e-postmeddelandet.',
        ],
        'access_request_sent' => [
            'title' => 'Åtkomstförfrågan skickad.',
        ],
        'access_request_approved' => [
            'title' => 'Åtkomstförfrågan godkänd.',
        ],
        'access_request_denied' => [
            'title' => 'Åtkomstförfrågan nekad.',
        ],
    ],
];
