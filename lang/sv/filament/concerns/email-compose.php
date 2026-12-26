<?php

declare(strict_types=1);

return [
    'actions' => [
        'compose' => [
            'label' => 'Skriv',
            'tooltip' => 'Kortkommando: C',
        ],
        'compose_email' => [
            'label' => 'Skriv e-post',
        ],
        'undo' => [
            'label' => 'Ångra',
        ],
        'cancel_send' => [
            'label' => 'Avbryt utskick',
        ],
    ],
    'notifications' => [
        'queued' => [
            'title' => 'E-post köat',
            'body' => 'Ditt e-postmeddelande skickas.',
        ],
        'cancelled' => [
            'title' => 'Utskicket avbröts',
        ],
        'held' => [
            'title' => ':via köade ett e-postmeddelande',
            'rescheduled_title' => ':via bokade om ett e-postmeddelande',
            'body' => '":subject" skickas till :recipients om :minutes. Arbetsyta: :workspace. Avbryt det om du inte bad om det.',
            'scheduled_body' => '":subject" skickas till :recipients den :date. Arbetsyta: :workspace. Avbryt det om du inte bad om det.',
            'sent_body' => '":subject" skickades till :recipients. Arbetsyta: :workspace.',
            'cancelled_body' => '":subject" till :recipients avbröts och skickades inte. Arbetsyta: :workspace.',
            'failed_body' => '":subject" till :recipients kunde inte skickas. Arbetsyta: :workspace.',
            'sending_body' => '":subject" skickas till :recipients. Arbetsyta: :workspace.',
            'waiting_body' => '":subject" till :recipients väntar på att skickas. Arbetsyta: :workspace. Avbryt det om du inte bad om det.',
            'minutes' => ':count minut|:count minuter',
        ],
        'too_late' => [
            'title' => 'För sent, e-postmeddelandet har redan skickats',
        ],
        'not_found' => [
            'title' => 'Det gick inte att hitta e-postmeddelandet',
        ],
    ],
    'fields' => [
        'template' => [
            'label' => 'Mall',
            'placeholder' => 'Använd en mall…',
        ],
        'body' => [
            'label' => 'Innehåll',
        ],
        'signature' => [
            'label' => 'Signatur',
            'placeholder' => 'Ingen signatur',
        ],
    ],
    'sections' => [
        'settings' => [
            'description' => 'Alternativ för integritet, schemaläggning och signatur för det här e-postmeddelandet.',
        ],
    ],
];
