<?php

declare(strict_types=1);

return [
    'stale' => [
        'owner' => [
            'title' => 'Su buzón dejó de sincronizarse',
            'body' => 'Su buzón :mailbox no se sincroniza desde hace un día. Vuelva a conectarlo para recibir el correo nuevo.',
        ],
        'admin' => [
            'title' => 'Un buzón dejó de sincronizarse',
            'body' => ':owner conectó :mailbox y no se sincroniza desde hace días. Pida a :owner que lo vuelva a conectar.',
        ],
    ],
    'reauth_required' => [
        'owner' => [
            'title' => 'Vuelva a conectar su buzón',
            'body' => 'Vuelva a conectar :mailbox. Relaticle perdió el acceso a él.',
        ],
        'admin' => [
            'title' => 'Hay que volver a conectar un buzón',
            'body' => 'Relaticle perdió el acceso a :mailbox, conectado por :owner. Pida a :owner que lo vuelva a conectar.',
        ],
    ],
    'error' => [
        'owner' => [
            'title' => 'Su buzón dejó de sincronizarse',
            'body' => 'La sincronización del correo de :mailbox falló. Vuelva a conectarlo para recibir el correo nuevo.',
        ],
        'admin' => [
            'title' => 'Un buzón dejó de sincronizarse',
            'body' => 'La sincronización del correo de :mailbox, conectado por :owner, sigue fallando. Pida a :owner que lo vuelva a conectar.',
        ],
    ],
    'paused_billing' => [
        'owner' => [
            'title' => 'La sincronización del correo está en pausa',
            'body' => 'La sincronización del correo de :mailbox está en pausa hasta que se reanude la facturación.',
        ],
        'admin' => [
            'title' => 'La sincronización del correo está en pausa',
            'body' => 'La sincronización del correo de :mailbox, conectado por :owner, está en pausa hasta que se reanude la facturación.',
        ],
    ],
    'actions' => [
        'reconnect' => 'Volver a conectar el buzón',
        'billing' => 'Ver facturación',
    ],
    'mail' => [
        'greeting' => 'Hola, :name:',
    ],
];
