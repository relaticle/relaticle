<?php

declare(strict_types=1);

return [
    'summary' => [
        'approved' => [
            'full' => ':owner compartió el correo y los archivos adjuntos',
            'subject' => ':owner compartió el asunto',
        ],
        'denied' => [
            'full' => ':owner denegó su solicitud para ver el correo y los archivos adjuntos',
            'subject' => ':owner denegó su solicitud para ver el asunto',
        ],
        'expired' => [
            'full' => 'Venció su solicitud para ver el correo y los archivos adjuntos enviada a :owner',
            'subject' => 'Venció su solicitud para ver el asunto enviada a :owner',
        ],
    ],
    'changed' => 'El acceso cambió desde que se aprobó la solicitud.',
    'unavailable' => 'Este correo no está disponible.',
    'view_request' => 'Ver solicitud',
    'retry' => 'Volver a solicitar',
    'approved' => [
        'title' => 'Acceso al correo aprobado',
        'body' => ':owner aprobó su solicitud.',
        'body_without_owner' => 'Su solicitud fue aprobada.',
    ],

    'denied' => [
        'title' => 'Acceso al correo denegado',
        'body' => ':owner denegó su solicitud.',
        'body_without_owner' => 'Su solicitud fue denegada.',
    ],

    'expired' => [
        'title' => 'La solicitud de acceso al correo venció',
        'body' => ':owner no respondió a tiempo.',
        'body_without_owner' => 'Su solicitud venció sin respuesta.',
    ],

    'mail' => [
        'subject_line' => 'Asunto: :subject',
        'action_view' => 'Ver correo',
    ],
];
