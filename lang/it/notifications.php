<?php

declare(strict_types=1);

return [
    'title' => 'Notifiche',
    'throttled' => [
        'title' => 'Troppe richieste',
        'body' => 'Attendi :seconds secondi prima di riprovare.',
    ],
    'digest' => [
        'heading' => 'Riepilogo giornaliero',
        'title' => 'Attiva il riepilogo giornaliero',
        'description' => 'Include le attività scadute e in scadenza oggi. Ogni spazio di lavoro invia la propria email ogni mattina quando ha attività in scadenza o scadute.',
    ],
    'collaboration' => [
        'heading' => 'Notifiche di collaborazione',
        'notify_me_about' => 'Avvisami per',
    ],
    'channels' => [
        'in_app' => 'App',
        'email' => 'Email',
    ],
    'types' => [
        'task_assigned' => [
            'label' => 'Attività assegnate',
            'description' => 'Avvisami quando mi viene assegnata un\'attività.',
        ],
        'email_access' => [
            'label' => 'Accesso alle email',
            'description' => 'Inviami un\'email quando qualcuno chiede di leggere un\'email di mia proprietà. Avvisami quando una mia richiesta viene approvata, rifiutata o scade.',
        ],
        'email_shared' => [
            'label' => 'Email condivise',
            'description' => 'Avvisami quando qualcuno condivide un\'email con me.',
        ],
        'task_digest' => [
            'label' => 'Riepilogo giornaliero',
            'description' => 'Avvisami ogni mattina delle attività scadute e in scadenza oggi.',
        ],
    ],
    'events' => [
        'task_assigned' => [
            'title' => ':actor ti ha assegnato un\'attività',
            'title_without_actor' => 'Hai una nuova attività',
            'action' => 'Visualizza attività',
        ],
    ],
    'panel' => [
        'heading' => 'Notifiche',
        'open' => 'Apri le notifiche',
        'open_with_count' => 'Apri le notifiche, :count elemento richiede la tua attenzione|Apri le notifiche, :count elementi richiedono la tua attenzione',
        'close' => 'Chiudi le notifiche',
        'settings' => 'Impostazioni delle notifiche',
        'announce' => ':count nuova notifica|:count nuove notifiche',
        'announcements' => [
            'archived' => 'Archiviata: :title',
            'approved' => 'Approvata: :title',
            'denied' => 'Rifiutata: :title',
            'already_decided' => 'Questa richiesta è già stata gestita: :title',
        ],
        'footer' => 'Vengono mostrate le ultime :count notifiche.',
        'tabs' => [
            'label' => 'Sezioni delle notifiche',
            'notifications' => 'Notifiche',
            'requests' => 'Richieste',
        ],
        'mark_all_read' => 'Segna tutte come lette',
        'groups' => [
            'today' => 'Oggi',
            'yesterday' => 'Ieri',
            'earlier' => 'Meno recenti',
        ],
        'row' => [
            'unread' => 'Non letta',
            'mark_read' => 'Segna come letta',
            'mark_unread' => 'Segna come non letta',
            'archive' => 'Archivia',
        ],
        'requests' => [
            'view' => 'Visualizza',
            'approve' => 'Approva',
            'deny' => 'Rifiuta',
            'approved' => 'Approvata',
            'denied' => 'Rifiutata',
            'already_decided' => 'Questa richiesta è già stata gestita.',
            'expires' => 'Scade :when',
        ],
        'empty' => [
            'notifications' => [
                'heading' => 'Sei in pari',
                'description' => 'Qui arrivano le assegnazioni di attività, le importazioni, le esportazioni e gli altri aggiornamenti di questo spazio di lavoro.',
            ],
            'requests' => [
                'heading' => 'Nessuna richiesta in attesa',
                'description' => 'Quando un membro del team chiede qualcosa di tua proprietà, decidi tu da qui.',
            ],
            'settings' => 'Impostazioni',
        ],
    ],
    'saved' => 'Preferenze di notifica aggiornate.',
];
