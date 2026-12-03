<?php

declare(strict_types=1);

return [
    'title' => 'Postausgang',
    'columns' => [
        'recipients' => 'Empfänger',
        'scheduled_for' => 'Geplant für',
        'type' => 'Typ',
        'subject' => 'Betreff',
        'status' => 'Status',
        'last_error' => 'Letzter Fehler',
    ],
    'priorities' => [
        'priority' => 'Einzelne E-Mail',
        'bulk' => 'Massenversand',
    ],
    'batch_statuses' => [
        'queued' => 'Eingeplant',
        'sending' => 'Wird gesendet',
        'completed' => 'Abgeschlossen',
        'partial_failure' => 'Teilweise fehlgeschlagen',
    ],
    'filters' => [
        'status' => 'Status',
        'status_indicator' => 'Status: :status',
    ],
    'tabs' => [
        'queued' => 'Eingeplant',
        'scheduled' => 'Terminiert',
        'sending' => 'Wird gesendet',
        'failed' => 'Fehlgeschlagen',
        'sent' => 'In den letzten 24 Stunden gesendet',
        'aria' => 'Status des Postausgangs',
    ],
    'actions' => [
        'reschedule_field' => 'Senden um',
        'bulk_cancel' => 'Ausgewählte abbrechen',
        'cancel' => 'Abbrechen',
        'reschedule' => 'Neu terminieren',
        'retry' => 'Wiederholen',
    ],
    'notifications' => [
        'cancelled' => 'Abgebrochen',
        'rescheduled' => 'Neu terminiert',
        'retry_queued' => 'Neuer Versuch eingeplant',
        'bulk_cancelled' => '{1}1 E-Mail abgebrochen|[2,*]:count E-Mails abgebrochen',
        'bulk_cancelled_with_skipped' => ':cancelled abgebrochen, :skipped übersprungen, weil sie bereits gesendet werden',
    ],
    'empty' => [
        'queued' => [
            'heading' => 'Nichts eingeplant',
            'description' => 'Gesendete E-Mails warten hier einen Moment, bevor sie rausgehen.',
        ],
        'scheduled' => [
            'heading' => 'Keine terminierten E-Mails',
            'description' => 'E-Mails, die Sie für später terminieren, warten hier bis zu ihrer Sendezeit.',
        ],
        'sending' => [
            'heading' => 'Gerade wird nichts gesendet',
            'description' => 'E-Mails erscheinen hier, während Ihr Postfach sie zustellt.',
        ],
        'sent' => [
            'heading' => 'In den letzten 24 Stunden wurde nichts gesendet',
            'description' => 'Gesendete E-Mails bleiben hier einen Tag lang, nachdem sie rausgegangen sind.',
        ],
    ],
];
