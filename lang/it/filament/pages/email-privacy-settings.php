<?php

declare(strict_types=1);

return [
    'title' => 'Privacy dello spazio di lavoro',
    'navigation_label' => 'Privacy dello spazio di lavoro',
    'tabs' => [
        'aria' => 'Impostazioni email dello spazio di lavoro',
        'visibility' => 'Visibilità delle email',
        'record_creation' => 'Creazione dei record',
    ],
    'actions' => [
        'save' => 'Salva',
    ],
    'visibility' => [
        'invalid_domain' => '":domain" non è un dominio. Inseriscine uno come acme.com.',
        'heading' => 'Visibilità delle email',
        'description' => 'Nascondi le email e gli eventi del calendario che coinvolgono determinati contatti, ovunque in Relaticle.',
        'add' => 'Aggiungi contatti',
        'edit_enforcement' => 'Cambia livello di restrizione',
        'search_placeholder' => 'Cerca indirizzi o domini',
        'empty_heading' => 'Ancora nessun contatto personalizzato',
        'empty_hint' => 'Le impostazioni predefinite di sistema qui sopra si applicano sempre. Aggiungi indirizzi o domini personalizzati quando ti serve una copertura maggiore.',
        'emails_label' => 'Indirizzi email',
        'emails_placeholder' => 'es. legal@acme.com',
        'emails_after_label' => 'Premi Invio per aggiungere ogni indirizzo.',
        'domains_label' => 'Domini',
        'domains_placeholder' => 'es. acme.com',
        'domains_after_label' => 'Premi Invio per aggiungere ogni dominio.',
        'include_subdomains_label' => 'Includi sottodomini',
        'include_subdomains_hint' => 'Nasconde anche la posta di indirizzi come user@mail.example.com quando aggiungi example.com.',
        'include_subdomains_short' => 'Includi sottodomini',
        'enforcement' => [
            'protected' => [
                'label' => 'Protetto',
                'description' => 'Nascosto solo se tutti i contatti dell\'email o dell\'evento sono protetti o bloccati.',
            ],
            'blocked' => [
                'label' => 'Bloccato',
                'description' => 'Nascosto sempre quando questo contatto è presente nell\'email o nell\'evento.',
            ],
        ],
        'notifications' => [
            'added' => 'Visibilità delle email aggiornata.',
            'updated' => 'Livello di restrizione aggiornato.',
            'deleted' => 'Voce di visibilità rimossa.',
        ],
        'table' => [
            'address' => 'Email / Dominio',
            'subdomains' => 'Sottodomini',
            'enforcement' => 'Livello di restrizione',
            'updated' => 'Ultimo aggiornamento',
            'added_by' => 'Aggiunto da',
            'actions' => 'Azioni',
            'members_row' => 'Indirizzi email dei membri dello spazio di lavoro',
            'system_default' => 'Predefinito di sistema',
            'unknown_user' => 'Sconosciuto',
        ],
    ],
    'blocklist' => [
        'heading' => 'Elenco dei bloccati dello spazio di lavoro',
        'description' => 'Le email di questi indirizzi e domini vengono nascoste in tutte le caselle di posta collegate di questo spazio di lavoro.',
        'add' => 'Aggiungi all\'elenco dei bloccati',
        'empty_heading' => 'Ancora nessun indirizzo o dominio',
        'empty_description' => 'Le email di domini e indirizzi bloccati non compariranno in Relaticle per nessuna casella di posta di questo spazio di lavoro.',
        'emails_label' => 'Indirizzi bloccati',
        'emails_placeholder' => 'noisy@example.com',
        'emails_after_label' => 'Premi Invio per aggiungere ogni indirizzo.',
        'domains_label' => 'Domini bloccati',
        'domains_placeholder' => 'example.com',
        'domains_after_label' => 'Premi Invio per aggiungere ogni dominio.',
        'notifications' => [
            'added' => 'Elenco dei bloccati aggiornato.',
            'deleted' => 'Voce rimossa dall\'elenco dei bloccati.',
        ],
        'table' => [
            'address' => 'Email / Dominio',
            'type' => 'Tipo',
            'added_by' => 'Aggiunto da',
            'actions' => 'Azioni',
            'unknown_user' => 'Sconosciuto',
        ],
    ],
    'record_creation' => [
        'heading' => 'Creazione automatica dei record',
        'description' => 'Si applica a tutte le caselle di posta e a tutti i calendari collegati nello spazio di lavoro. Gli indirizzi sui domini email dei membri del tuo spazio di lavoro non creano mai record. La modifica di questa impostazione riguarda solo le email e gli eventi sincronizzati d\'ora in poi.',
        'recommended' => 'Consigliato',
        'modes' => [
            'all' => [
                'label' => 'Tutti i contatti',
                'description' => 'Verranno creati record per tutti i contatti che compaiono nelle email e negli eventi del calendario dei membri del tuo spazio di lavoro.',
            ],
            'selective' => [
                'label' => 'Creazione selettiva dei contatti',
                'description' => 'Verranno creati record solo per i contatti che ricevono email dai membri del tuo spazio di lavoro o che compaiono nei loro eventi del calendario.',
            ],
            'none' => [
                'label' => 'Nessuno',
                'description' => 'Nessun record verrà creato automaticamente. Le email e gli eventi del calendario verranno comunque collegati ai record creati manualmente.',
            ],
        ],
        'companies' => [
            'label' => 'Crea automaticamente i record delle aziende',
            'description' => 'Se l\'opzione è attiva, viene creata un\'azienda a partire dal dominio email di una persona. Segue l\'impostazione dei contatti qui sopra. Non è disponibile quando la creazione dei record è impostata su Nessuno.',
        ],
    ],
    'tiers' => [
        'private' => [
            'label' => 'Privato',
            'description' => 'Nulla viene condiviso. Solo tu puoi vedere queste email.',
        ],
        'metadata_only' => [
            'label' => 'Solo partecipanti',
            'description' => 'Il tuo spazio di lavoro vede i partecipanti, la data e l\'ora. L\'oggetto e il messaggio restano privati.',
        ],
        'subject' => [
            'label' => 'Oggetto e partecipanti',
            'description' => 'Il tuo spazio di lavoro vede l\'oggetto, i partecipanti, la data e l\'ora. Il messaggio resta privato.',
        ],
        'full' => [
            'label' => 'Accesso completo',
            'description' => 'Il tuo spazio di lavoro vede il corpo, l\'oggetto e gli allegati.',
        ],
    ],
    'notifications' => [
        'saved' => 'Impostazioni di privacy salvate.',
    ],
];
