<?php

declare(strict_types=1);

return [
    'navigation_label' => 'Riunioni',
    'view' => [
        'heading' => 'Riunione',
    ],
    'time' => [
        'all_day' => 'Tutto il giorno',
    ],
    'sections' => [
        'participants' => [
            'heading' => 'Partecipanti',
            'empty' => 'Nessun partecipante',
        ],
        'linked_records' => [
            'heading' => 'Record collegati',
            'empty' => [
                'heading' => 'Nessun record collegato',
                'description' => 'Collega persone, aziende o opportunità a questa riunione.',
            ],
        ],
        'description' => [
            'heading' => 'Descrizione',
        ],
    ],
    'attendees' => [
        'host' => 'Organizzatore',
        'guest' => 'Invitato',
        'show_more' => 'Mostra altro',
        'show_less' => 'Mostra meno',
    ],
    'actions' => [
        'link_records' => [
            'label' => 'Collega record',
        ],
        'unlink_record' => [
            'label' => 'Scollega :name',
            'heading' => 'Scollegare :name da questa riunione?',
            'submit' => 'Scollega',
            'description' => 'La riunione resta nel calendario, ma non compare più su questo record.',
        ],
        'join' => [
            'label' => 'Partecipa',
        ],
        'rsvp' => [
            'label' => 'Rispondi',
            'accepted' => [
                'label' => 'Accetta',
            ],
            'tentative' => [
                'label' => 'Forse',
            ],
            'declined' => [
                'label' => 'Rifiuta',
                'heading' => 'Rifiutare questa riunione?',
                'description' => 'Nel tuo calendario la riunione risulterà rifiutata. Resta nel calendario degli altri invitati.',
            ],
        ],
    ],
    'linked_record_types' => [
        'people' => 'Persona',
        'companies' => 'Azienda',
        'opportunities' => 'Opportunità',
    ],
    'fields' => [
        'record_type' => [
            'label' => 'Tipo',
        ],
        'record' => [
            'label' => 'Record',
        ],
        'organizer' => [
            'label' => 'Organizzatore',
        ],
        'email_address' => [
            'label' => 'Email',
        ],
        'html_link' => [
            'label' => 'Apri nel calendario',
        ],
    ],
    'columns' => [
        'starts_at' => [
            'label' => 'Orario',
        ],
        'organizer_name' => [
            'label' => 'Organizzatore',
        ],
        'attendees_count' => [
            'label' => 'Partecipanti',
        ],
        'people_count' => [
            'label' => 'Persone',
        ],
        'companies_count' => [
            'label' => 'Aziende',
        ],
        'opportunities_count' => [
            'label' => 'Opportunità',
        ],
        'response_status' => [
            'label' => 'La mia risposta',
        ],
    ],
    'filters' => [
        'response_status' => [
            'label' => 'La mia risposta',
        ],
    ],
    'notifications' => [
        'rsvp' => [
            'accepted' => [
                'title' => 'Invito accettato. Il tuo calendario è aggiornato.',
            ],
            'tentative' => [
                'title' => 'Risposta "Forse" registrata. Il tuo calendario è aggiornato.',
            ],
            'declined' => [
                'title' => 'Invito rifiutato. Il tuo calendario è aggiornato.',
            ],
            'failed' => [
                'title' => 'Impossibile aggiornare la tua risposta.',
                'body' => 'Ricollega la casella di posta e riprova.',
            ],
            'not_synced' => [
                'title' => 'Impossibile aggiornare la tua risposta.',
                'body' => 'Questa riunione non è ancora comparsa nel tuo calendario. Riprova tra un attimo.',
            ],
        ],
    ],
    'empty_state' => [
        'heading' => 'Ancora nessuna riunione',
        'description' => 'Le riunioni del calendario sincronizzato compaiono qui.',
    ],
];
