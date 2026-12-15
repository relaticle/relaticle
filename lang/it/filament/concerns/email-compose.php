<?php

declare(strict_types=1);

return [
    'actions' => [
        'compose' => [
            'label' => 'Scrivi',
            'tooltip' => 'Scorciatoia da tastiera: C',
        ],
        'compose_email' => [
            'label' => 'Scrivi email',
        ],
        'undo' => [
            'label' => 'Annulla',
        ],
        'cancel_send' => [
            'label' => 'Annulla invio',
        ],
    ],
    'notifications' => [
        'queued' => [
            'title' => 'Email in coda',
            'body' => 'La tua email è in fase di invio.',
        ],
        'cancelled' => [
            'title' => 'Invio annullato',
        ],
        'held' => [
            'title' => ':via ha messo in coda un\'email',
            'rescheduled_title' => ':via ha riprogrammato un\'email',
            'body' => '":subject" verrà inviata a :recipients tra :minutes. Spazio di lavoro: :workspace. Annullala se non l\'hai richiesta tu.',
            'scheduled_body' => '":subject" verrà inviata a :recipients il :date. Spazio di lavoro: :workspace. Annullala se non l\'hai richiesta tu.',
            'sent_body' => '":subject" è stata inviata a :recipients. Spazio di lavoro: :workspace.',
            'cancelled_body' => '":subject" per :recipients è stata annullata e non è stata inviata. Spazio di lavoro: :workspace.',
            'failed_body' => 'Non è stato possibile inviare ":subject" a :recipients. Spazio di lavoro: :workspace.',
            'sending_body' => '":subject" è in fase di invio a :recipients. Spazio di lavoro: :workspace.',
            'waiting_body' => '":subject" per :recipients è in attesa di invio. Spazio di lavoro: :workspace. Annullala se non l\'hai richiesta tu.',
            'minutes' => ':count minuto|:count minuti',
        ],
        'too_late' => [
            'title' => 'Troppo tardi, l\'email è già stata inviata',
        ],
        'not_found' => [
            'title' => 'Impossibile trovare l\'email',
        ],
    ],
    'fields' => [
        'template' => [
            'label' => 'Modello',
            'placeholder' => 'Applica un modello…',
        ],
        'body' => [
            'label' => 'Corpo',
        ],
        'signature' => [
            'label' => 'Firma',
            'placeholder' => 'Nessuna firma',
        ],
    ],
    'sections' => [
        'settings' => [
            'description' => 'Opzioni di privacy, programmazione e firma per questa email.',
        ],
    ],
];
