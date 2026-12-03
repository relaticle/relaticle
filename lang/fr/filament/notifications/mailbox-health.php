<?php

declare(strict_types=1);

return [
    'stale' => [
        'owner' => [
            'title' => 'Votre boîte mail ne se synchronise plus',
            'body' => 'Votre boîte mail :mailbox ne s\'est pas synchronisée depuis un jour. Reconnectez-la pour recevoir les nouveaux e-mails.',
        ],
        'admin' => [
            'title' => 'Une boîte mail ne se synchronise plus',
            'body' => ':owner a connecté :mailbox, qui ne s\'est pas synchronisée depuis plusieurs jours. Demandez à :owner de la reconnecter.',
        ],
    ],
    'reauth_required' => [
        'owner' => [
            'title' => 'Reconnectez votre boîte mail',
            'body' => 'Reconnectez :mailbox. Relaticle n\'y a plus accès.',
        ],
        'admin' => [
            'title' => 'Une boîte mail doit être reconnectée',
            'body' => 'Relaticle n\'a plus accès à :mailbox, connectée par :owner. Demandez à :owner de la reconnecter.',
        ],
    ],
    'error' => [
        'owner' => [
            'title' => 'Votre boîte mail ne se synchronise plus',
            'body' => 'La synchronisation des e-mails de :mailbox a échoué. Reconnectez-la pour recevoir les nouveaux e-mails.',
        ],
        'admin' => [
            'title' => 'Une boîte mail ne se synchronise plus',
            'body' => 'La synchronisation des e-mails de :mailbox, connectée par :owner, échoue sans cesse. Demandez à :owner de la reconnecter.',
        ],
    ],
    'paused_billing' => [
        'owner' => [
            'title' => 'La synchronisation des e-mails est en pause',
            'body' => 'La synchronisation des e-mails de :mailbox est en pause jusqu\'à la reprise de la facturation.',
        ],
        'admin' => [
            'title' => 'La synchronisation des e-mails est en pause',
            'body' => 'La synchronisation des e-mails de :mailbox, connectée par :owner, est en pause jusqu\'à la reprise de la facturation.',
        ],
    ],
    'actions' => [
        'reconnect' => 'Reconnecter la boîte mail',
        'billing' => 'Voir la facturation',
    ],
    'mail' => [
        'greeting' => 'Bonjour :name,',
    ],
];
