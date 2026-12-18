<?php

declare(strict_types=1);

return [
    'title' => 'Utkorg',
    'columns' => [
        'recipients' => 'Mottagare',
        'scheduled_for' => 'Schemalagt till',
        'type' => 'Typ',
    ],
    'priorities' => [
        'priority' => 'Enskilt e-postmeddelande',
        'bulk' => 'Massutskick',
    ],
    'batch_statuses' => [
        'queued' => 'Köat',
        'sending' => 'Skickar',
        'completed' => 'Slutfört',
        'partial_failure' => 'Delvis misslyckat',
    ],
    'filters' => [
        'status' => 'Status',
        'status_indicator' => 'Status: :status',
    ],
    'tabs' => [
        'queued' => 'Köade',
        'scheduled' => 'Schemalagda',
        'sending' => 'Skickas',
        'failed' => 'Misslyckade',
        'sent' => 'Skickat senaste 24 timmarna',
    ],
    'actions' => [
        'reschedule_field' => 'Skicka kl.',
        'bulk_cancel' => 'Avbryt valda',
        'cancel' => 'Avbryt',
        'reschedule' => 'Boka om',
        'retry' => 'Försök igen',
    ],
    'notifications' => [
        'cancelled' => 'Avbrutet',
        'rescheduled' => 'Ombokat',
        'retry_queued' => 'Nytt försök köat',
        'bulk_cancelled' => '{1}Avbröt 1 e-postmeddelande|[2,*]Avbröt :count e-postmeddelanden',
        'bulk_cancelled_with_skipped' => 'Avbröt :cancelled, hoppade över :skipped som redan skickas',
    ],
];
