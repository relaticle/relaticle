<?php

declare(strict_types=1);

return [
    'title' => ':name solicitó acceso a un correo',
    'title_without_requester' => 'Alguien solicitó acceso a un correo',
    'requested_by_subject' => ':name solicitó ver el asunto',
    'requested_by_full' => ':name solicitó ver el correo y los archivos adjuntos',
    'from' => 'De :name',
    'to' => 'Para :name',
    'level' => [
        'full' => 'Correo completo y archivos adjuntos',
        'subject' => 'Solo el asunto',
    ],
    'review' => 'Revisar correo',
    'share' => 'Compartir el asunto',
    'share_email' => 'Compartir el correo y los archivos adjuntos',
    'share_full' => 'Compartir el correo y los archivos adjuntos con :name',
    'share_subject' => 'Compartir el asunto con :name',
    'deny_request' => 'Denegar la solicitud de :name',
    'sent' => 'Solicitudes enviadas',

    'mail' => [
        'subject' => ':name solicitó acceso a un correo',
        'line' => ':name pidió acceso a uno de sus correos.',
        'level_line' => 'Solicitado: :level',
        'subject_line' => 'Asunto: :subject',
        'action' => 'Revisar correo',
    ],
];
