<?php

declare(strict_types=1);

return [
    'title' => 'Bandeja de salida',
    'columns' => [
        'recipients' => 'Destinatarios',
        'scheduled_for' => 'Programado para',
        'type' => 'Tipo',
        'subject' => 'Asunto',
        'status' => 'Estado',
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
        'aria' => 'Estado de la bandeja de salida',
    ],
    'actions' => [
        'reschedule_field' => 'Enviar el',
        'bulk_cancel' => 'Cancelar seleccionados',
        'cancel' => 'Cancelar',
        'reschedule' => 'Reprogramar',
        'retry' => 'Reintentar',
    ],
    'notifications' => [
        'cancelled' => 'Cancelado',
        'rescheduled' => 'Reprogramado',
        'retry_queued' => 'Reintento en cola',
        'bulk_cancelled' => '{1}1 correo cancelado|[2,*]:count correos cancelados',
        'bulk_cancelled_with_skipped' => 'Cancelados: :cancelled. Omitidos por estar ya en envío: :skipped',
    ],
    'empty' => [
        'queued' => [
            'heading' => 'Nada en cola',
            'description' => 'Los correos que envía esperan aquí un momento antes de salir.',
        ],
        'scheduled' => [
            'heading' => 'No hay correos programados',
            'description' => 'Los correos que programa para más tarde esperan aquí hasta su hora de envío.',
        ],
        'sending' => [
            'heading' => 'No se está enviando nada ahora',
            'description' => 'Los correos aparecen aquí mientras su buzón los entrega.',
        ],
        'sent' => [
            'heading' => 'No se envió nada en las últimas 24 horas',
            'description' => 'Los correos que envía se quedan aquí un día después de salir.',
        ],
    ],
];
