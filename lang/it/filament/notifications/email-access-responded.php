<?php

declare(strict_types=1);

return [
    'summary' => [
        'approved' => [
            'full' => ':owner ha condiviso l\'email e gli allegati',
            'subject' => ':owner ha condiviso l\'oggetto',
        ],
        'denied' => [
            'full' => ':owner ha negato la tua richiesta di vedere l\'email e gli allegati',
            'subject' => ':owner ha negato la tua richiesta di vedere l\'oggetto',
        ],
        'expired' => [
            'full' => 'La tua richiesta di vedere l\'email e gli allegati inviata a :owner è scaduta',
            'subject' => 'La tua richiesta di vedere l\'oggetto inviata a :owner è scaduta',
        ],
    ],
    'changed' => 'I permessi di accesso sono cambiati dopo l\'approvazione della richiesta.',
    'unavailable' => 'Questa email non è disponibile.',
    'view_request' => 'Visualizza la richiesta',
    'retry' => 'Richiedi di nuovo',
    'approved' => [
        'title' => 'Accesso all\'email approvato',
        'body' => ':owner ha approvato la tua richiesta.',
        'body_without_owner' => 'La tua richiesta è stata approvata.',
    ],
    'denied' => [
        'title' => 'Accesso all\'email negato',
        'body' => ':owner ha rifiutato la tua richiesta.',
        'body_without_owner' => 'La tua richiesta è stata rifiutata.',
    ],
    'expired' => [
        'title' => 'Richiesta di accesso all\'email scaduta',
        'body' => ':owner non ha risposto in tempo.',
        'body_without_owner' => 'La tua richiesta è scaduta senza risposta.',
    ],
    'mail' => [
        'subject_line' => 'Oggetto: :subject',
        'action_view' => 'Visualizza email',
    ],
];
