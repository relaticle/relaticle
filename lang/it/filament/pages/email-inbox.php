<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Email',
    'account_filter' => [
        'label' => 'Account',
    ],
    'tabs' => [
        'drafts' => 'Bozze',
        'outbox' => 'Posta in uscita',
        'templates' => 'Modelli',
    ],
    'drafts' => [
        'columns' => [
            'subject' => 'Bozza',
            'last_edited' => 'Ultima modifica',
        ],
        'actions' => [
            'open' => 'Continua a scrivere',
            'delete' => 'Elimina bozza',
            'delete_selected' => 'Elimina bozze',
        ],
        'empty' => [
            'heading' => 'Nessuna bozza',
            'description' => 'I messaggi che chiudi prima di inviarli vengono salvati qui.',
        ],
        'notifications' => [
            'deleted' => 'Bozza eliminata',
            'bulk_deleted' => '{1}1 bozza eliminata|[2,*]:count bozze eliminate',
        ],
    ],
    'outbox' => [
        'empty' => [
            'heading' => 'Nessuna email nella posta in uscita',
            'description' => 'Le email in coda e programmate compaiono qui finché non vengono inviate.',
        ],
    ],
    'search' => [
        'placeholder' => 'Cerca email…',
        'clear' => 'Cancella ricerca',
    ],
    'subject' => [
        'none' => '(nessun oggetto)',
        'hidden' => '(oggetto nascosto)',
    ],
    'pagination' => [
        'previous' => 'Precedente',
        'next' => 'Successiva',
        'range' => ':first–:last di :total',
    ],
    'list_empty' => [
        'no_results' => 'Nessun risultato per ":search"',
        'all' => 'Nessuna email',
        'sent' => 'Nessuna email inviata',
        'inbox' => 'Nessuna email ricevuta',
    ],
    'list_row' => [
        'via' => 'tramite :name',
        'via_mailboxes' => '{1}tramite 1 casella di posta|[2,*]tramite :count caselle di posta',
        'access_granted_via' => 'Accesso concesso tramite',
        'timestamp_yesterday' => 'Ieri, :time',
        'request_access' => 'Richiedi l\'accesso a :name',
        'requested' => 'Richiesto',
        'requested_level' => 'Richiesto: :level',
        'opening' => 'Apertura…',
    ],
    'pending_access' => [
        'heading' => '{1}1 richiesta di accesso in attesa|[2,*]:count richieste di accesso in attesa',
        'unknown_user' => 'Utente sconosciuto',
        'approve' => 'Approva',
        'deny' => 'Rifiuta',
    ],
    'compose' => [
        'label' => 'Scrivi',
        'notifications' => [
            'queued' => [
                'title' => 'Email in coda',
                'body' => 'La tua email è in fase di invio.',
            ],
        ],
    ],
    'privacy_gate' => [
        'metadata_only' => [
            'heading' => 'Il corpo e l\'oggetto dell\'email sono riservati',
            'description' => 'Puoi vedere i partecipanti e la data. Richiedi l\'accesso per visualizzare l\'oggetto e il corpo.',
        ],
        'subject_only' => [
            'heading' => 'Il corpo dell\'email è riservato',
            'description' => 'Puoi vedere l\'oggetto. Il corpo completo dell\'email è nascosto. Richiedi l\'accesso per vedere di più.',
        ],
        'private' => [
            'heading' => 'Questa email è privata',
            'description' => 'Solo il proprietario dell\'email può visualizzare questo contenuto.',
        ],
        'request_hint' => 'Seleziona :action qui sopra per chiedere un accesso più ampio.',
        'request_pending' => 'La tua richiesta di accesso è in attesa.',
    ],
    'reader' => [
        'heading' => 'Visualizza email',
        'internal' => 'Email interna. Solo i membri dello spazio di lavoro possono vederla.',
        'unknown_sender' => '(mittente sconosciuto)',
        'no_body' => '(messaggio senza testo)',
        'attachments' => [
            'unnamed' => 'File senza nome',
            'processing' => 'elaborazione…',
        ],
    ],
    'back_to_list' => 'Torna all\'elenco',
    'recipients' => [
        'from' => 'Da',
        'to' => 'a',
        'to_heading' => 'A',
        'cc' => 'cc',
        'cc_heading' => 'Cc',
        'more' => '{1}e 1 altro|[2,*]e altri :count',
        'details' => 'Mittente e destinatari',
    ],
    'row_actions' => [
        'label' => 'Azioni sull\'email',
    ],
    'mark_all_read' => [
        'label' => 'Segna tutte come lette',
    ],
    'reply_forward' => [
        'modal_headings' => [
            'reply_all' => 'Rispondi a tutti',
            'forward' => 'Inoltra',
            'reply' => 'Rispondi',
        ],
        'notifications' => [
            'queued' => [
                'title' => 'Email in coda',
            ],
        ],
    ],
    'sharing' => [
        'label' => 'Condivisione',
        'modal_heading' => 'Impostazioni di condivisione',
        'fields' => [
            'privacy_tier' => [
                'label' => 'Chi può vedere questa email?',
            ],
            'shares' => [
                'label' => 'Condividi con colleghi specifici',
                'description' => 'Concedi a persone specifiche un accesso più ampio di quello consentito dall\'impostazione qui sopra.',
                'add_action_label' => 'Aggiungi collega',
                'new_item' => 'Nuovo collega',
            ],
            'shared_with' => [
                'label' => 'Membro del team',
                'placeholder' => 'Scegli un collega…',
            ],
            'tier' => [
                'label' => 'Livello di accesso',
            ],
        ],
        'notifications' => [
            'saved' => [
                'title' => 'Impostazioni di condivisione salvate.',
            ],
        ],
    ],
    'request_access' => [
        'label' => 'Richiedi l\'accesso',
        'fields' => [
            'tier_requested' => [
                'label' => 'Livello di accesso richiesto',
            ],
        ],
        'notifications' => [
            'pending' => [
                'title' => 'Hai già una richiesta in attesa per questa email.',
            ],
            'sent' => [
                'title' => 'Richiesta di accesso inviata.',
            ],
        ],
    ],
    'compose_form' => [
        'signature' => [
            'label' => 'Firma',
        ],
    ],
];
