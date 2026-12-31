<?php

declare(strict_types=1);

return [
    'title' => 'Bandeja de salida',
    'columns' => [
        'recipients' => 'Destinatarios',
        'scheduled_for' => 'Programado para',
        'type' => 'Tipo',
        'last_error' => 'Último error',
    ],
    'priorities' => [
        'priority' => 'Correo individual',
        'bulk' => 'Envío masivo',
    ],
    'batch_statuses' => [
        'queued' => 'En cola',
        'sending' => 'Enviando',
        'completed' => 'Completado',
        'partial_failure' => 'Fallo parcial',
    ],
    'filters' => [
        'status' => 'Estado',
        'status_indicator' => 'Estado: :status',
    ],
    'tabs' => [
        'queued' => 'En cola',
        'scheduled' => 'Programados',
        'sending' => 'Enviando',
        'failed' => 'Fallidos',
        'sent' => 'Enviados en las últimas 24 horas',
    ],
    'actions' => [
        'reschedule_field' => 'Enviar el',
        'bulk_cancel' => 'Cancelar seleccionados',
        'cancel' => 'Cancelar',
        'reschedule' => 'Reprogramar',
        'retry' => 'Reintentar',
    ],
    'reschedule_past' => 'Elija una hora futura.',
    'cancel_confirmation' => [
        'heading' => '¿Cancelar este correo?',
        'description' => 'No se enviará.',
        'submit' => 'Cancelar correo',
        'keep' => 'Conservar correo',
    ],
    'notifications' => [
        'cancelled' => 'Cancelado',
        'rescheduled' => 'Reprogramado',
        'retry_queued' => 'Reintento en cola',
        'status_changed' => 'El estado de este correo ya ha cambiado',
        'bulk_cancelled' => '{1}1 correo cancelado|[2,*]:count correos cancelados',
        'bulk_cancelled_with_skipped' => 'Cancelados: :cancelled. Omitidos por estar ya en envío: :skipped',
    ],
];
