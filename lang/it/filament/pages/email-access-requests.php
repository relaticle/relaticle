<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Richieste di accesso',
    'tabs' => [
        'aria' => 'Schede delle richieste di accesso',
        'incoming' => 'In arrivo',
        'outgoing' => 'Inviate',
    ],
    'filters' => [
        'label' => 'Stato',
        'all' => 'Tutte',
    ],
    'statuses' => [
        'pending' => 'In attesa',
        'approved' => 'Approvata',
        'denied' => 'Rifiutata',
        'cancelled' => 'Annullata',
        'expired' => 'Scaduta',
    ],
    'columns' => [
        'requested_by' => 'Richiesta da',
        'sent_to' => 'Inviata a',
        'email' => 'Email',
        'access' => 'Accesso',
        'requested' => 'Data richiesta',
    ],
    'search' => [
        'placeholder' => 'Cerca per nome o oggetto…',
    ],
    'request' => [
        'requested_incoming' => 'ha richiesto l\'accesso',
        'requested_outgoing' => 'hai richiesto l\'accesso',
        'unknown_user' => 'Utente sconosciuto',
        'email_unavailable' => 'L\'email associata non è più disponibile.',
    ],
    'empty' => [
        'filtered_heading' => [
            'pending' => 'Nessuna richiesta in attesa',
            'approved' => 'Nessuna richiesta approvata',
            'denied' => 'Nessuna richiesta rifiutata',
            'cancelled' => 'Nessuna richiesta annullata',
            'expired' => 'Nessuna richiesta scaduta',
        ],
        'filtered_description' => 'Prova un altro filtro o rimuovi quello attivo.',
        'show_all' => 'Mostra tutte',
        'incoming_heading' => 'Nessuna richiesta in arrivo',
        'outgoing_heading' => 'Nessuna richiesta inviata',
        'incoming_description' => 'Quando qualcuno chiede di accedere a una delle tue email private, la richiesta comparirà qui.',
        'outgoing_description' => 'Non hai ancora chiesto l\'accesso a nessuna email.',
    ],
    'actions' => [
        'open_email' => 'Apri email',
        'approve' => [
            'label' => 'Approva',
            'modal_heading' => 'Approva la richiesta di accesso',
            'modal_description' => 'Vuoi concedere a :name l\'accesso a questa email?',
            'modal_submit_label' => 'Approva',
        ],
        'deny' => [
            'label' => 'Rifiuta',
            'modal_heading' => 'Rifiuta la richiesta di accesso',
            'modal_description' => 'Vuoi rifiutare la richiesta di accesso di :name?',
            'modal_submit_label' => 'Rifiuta',
        ],
        'cancel' => [
            'label' => 'Annulla richiesta',
            'modal_heading' => 'Annulla la richiesta di accesso',
            'modal_description' => 'Vuoi ritirare la tua richiesta di accesso all\'email di :name?',
            'modal_submit_label' => 'Annulla richiesta',
        ],
        'fallback_user' => 'questo utente',
    ],
    'notifications' => [
        'approved' => 'Richiesta di accesso approvata.',
        'denied' => 'Richiesta di accesso rifiutata.',
        'cancelled' => 'Richiesta di accesso annullata.',
        'no_longer_pending' => 'Questa richiesta non è più in attesa.',
    ],
];
