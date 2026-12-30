<?php

declare(strict_types=1);

return [
    'title' => 'Aviseringar',

    'throttled' => [
        'title' => 'För många förfrågningar',
        'body' => 'Vänta :seconds sekunder innan du försöker igen.',
    ],

    'digest' => [
        'heading' => 'Daglig sammanfattning',
        'title' => 'Aktivera daglig sammanfattning',
        'description' => 'Innehåller försenade uppgifter och uppgifter som förfaller idag. Varje arbetsyta skickar sitt eget mejl varje morgon när det finns uppgifter som förfaller eller är försenade.',
    ],

    'collaboration' => [
        'heading' => 'Samarbetsaviseringar',
        'notify_me_about' => 'Meddela mig om',
    ],

    'channels' => [
        'in_app' => 'App',
        'email' => 'E-post',
    ],

    'types' => [
        'task_assigned' => [
            'label' => 'Tilldelade uppgifter',
            'description' => 'Meddela mig när jag tilldelas en uppgift.',
        ],
        'email_access' => [
            'label' => 'E-poståtkomst',
            'description' => 'Mejla mig när någon ber om att få läsa ett e-postmeddelande som jag äger. Meddela mig när min egen förfrågan godkänns, nekas eller går ut.',
        ],
        'email_shared' => [
            'label' => 'Delad e-post',
            'description' => 'Meddela mig när någon delar ett e-postmeddelande med mig.',
        ],
        'task_digest' => [
            'label' => 'Daglig sammanfattning',
            'description' => 'Meddela mig varje morgon om uppgifter som är försenade eller förfaller idag.',
        ],
    ],

    'events' => [
        'task_assigned' => [
            'title' => ':actor tilldelade dig en uppgift',
            'title_without_actor' => 'Du har en ny uppgift',
            'action' => 'Visa uppgift',
        ],
    ],

    'panel' => [
        'heading' => 'Inkorg',
        'open' => 'Öppna inkorgen',
        'open_with_count' => 'Öppna inkorgen, :count objekt kräver din uppmärksamhet|Öppna inkorgen, :count objekt kräver din uppmärksamhet',
        'close' => 'Stäng inkorgen',
        'settings' => 'Aviseringsinställningar',
        'announce' => ':count ny avisering|:count nya aviseringar',
        'announcements' => [
            'archived' => 'Arkiverad: :title',
            'approved' => 'Delad: :title',
            'denied' => 'Nekad: :title',
            'already_decided' => 'Den här förfrågan har redan behandlats: :title',
        ],
        'footer' => 'Visar de senaste :count aviseringarna.',
        'tabs' => [
            'label' => 'Inkorgsavsnitt',
            'notifications' => 'Aviseringar',
            'requests' => 'Förfrågningar',
        ],
        'mark_all_read' => 'Markera alla som lästa',
        'groups' => [
            'today' => 'Idag',
            'yesterday' => 'Igår',
            'earlier' => 'Tidigare',
        ],
        'row' => [
            'unread' => 'Oläst',
            'mark_read' => 'Markera som läst',
            'mark_unread' => 'Markera som oläst',
            'archive' => 'Arkivera',
        ],
        'requests' => [
            'deny' => 'Neka',
            'approved' => 'Delad',
            'denied' => 'Nekad',
            'already_decided' => 'Den här förfrågan har redan behandlats.',
            'expires' => 'Går ut :when',
        ],
        'empty' => [
            'notifications' => [
                'heading' => 'Du är helt ikapp',
                'description' => 'Tilldelade uppgifter, importer, exporter och andra uppdateringar i den här arbetsytan hamnar här.',
            ],
            'requests' => [
                'heading' => 'Inga väntande förfrågningar',
                'description' => 'När en kollega ber om åtkomst till något du äger tar du ställning här.',
            ],
            'settings' => 'Inställningar',
        ],
    ],

    'saved' => 'Aviseringsinställningarna uppdaterades.',
];
