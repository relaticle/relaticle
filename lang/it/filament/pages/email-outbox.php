<?php

declare(strict_types=1);

return [
    'title' => 'Posta in uscita',
    'columns' => [
        'recipients' => 'Destinatari',
        'scheduled_for' => 'Programmata per',
        'type' => 'Tipo',
        'last_error' => 'Ultimo errore',
    ],
    'priorities' => [
        'priority' => 'Email singola',
        'bulk' => 'Invio massivo',
    ],
    'batch_statuses' => [
        'queued' => 'In coda',
        'sending' => 'Invio in corso',
        'completed' => 'Completato',
        'partial_failure' => 'Errore parziale',
    ],
    'filters' => [
        'status' => 'Stato',
        'status_indicator' => 'Stato: :status',
    ],
    'tabs' => [
        'queued' => 'In coda',
        'scheduled' => 'Programmate',
        'sending' => 'Invio in corso',
        'failed' => 'Non riuscite',
        'sent' => 'Inviate nelle ultime 24 ore',
    ],
    'actions' => [
        'reschedule_field' => 'Data e ora di invio',
        'bulk_cancel' => 'Annulla selezionate',
        'cancel' => 'Annulla',
        'reschedule' => 'Riprogramma',
        'retry' => 'Riprova',
    ],
    'reschedule_past' => 'Scegli un orario futuro.',
    'cancel_confirmation' => [
        'heading' => 'Annullare questa email?',
        'description' => 'Non verrà inviata.',
        'submit' => 'Annulla email',
        'keep' => 'Mantieni email',
    ],
    'notifications' => [
        'cancelled' => 'Invio annullato',
        'rescheduled' => 'Invio riprogrammato',
        'retry_queued' => 'Nuovo tentativo in coda',
        'status_changed' => 'Lo stato di questa email è già cambiato',
        'bulk_cancelled' => '{1}1 email annullata|[2,*]:count email annullate',
        'bulk_cancelled_with_skipped' => ':cancelled annullate, :skipped saltate perché già in invio',
    ],
];
