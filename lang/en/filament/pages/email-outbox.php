<?php

declare(strict_types=1);

return [
    'title' => 'Outbox',
    'columns' => [
        'recipients' => 'Recipients',
        'scheduled_for' => 'Scheduled for',
        'type' => 'Type',
        'last_error' => 'Last error',
    ],
    'priorities' => [
        'priority' => 'Single email',
        'bulk' => 'Mass send',
    ],
    'batch_statuses' => [
        'queued' => 'Queued',
        'sending' => 'Sending',
        'completed' => 'Completed',
        'partial_failure' => 'Partial failure',
    ],
    'filters' => [
        'status' => 'Status',
        'status_indicator' => 'Status: :status',
    ],
    'tabs' => [
        'queued' => 'Queued',
        'scheduled' => 'Scheduled',
        'sending' => 'Sending',
        'failed' => 'Failed',
        'sent' => 'Sent in the last 24 hours',
    ],
    'actions' => [
        'reschedule_field' => 'Send at',
        'bulk_cancel' => 'Cancel selected',
        'cancel' => 'Cancel',
        'reschedule' => 'Reschedule',
        'retry' => 'Retry',
    ],
    'reschedule_past' => 'Choose a time in the future.',
    'cancel_confirmation' => [
        'heading' => 'Cancel this email?',
        'description' => 'It will not be sent.',
        'submit' => 'Cancel email',
        'keep' => 'Keep email',
    ],
    'notifications' => [
        'cancelled' => 'Cancelled',
        'rescheduled' => 'Rescheduled',
        'retry_queued' => 'Retry queued',
        'status_changed' => 'The status of this email has already changed',
        'bulk_cancelled' => '{1}Cancelled 1 email|[2,*]Cancelled :count emails',
        'bulk_cancelled_with_skipped' => 'Cancelled :cancelled, skipped :skipped already sending',
    ],
];
