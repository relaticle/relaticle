<?php

declare(strict_types=1);

return [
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
        'action_open' => 'Apri Relaticle',
    ],
];
