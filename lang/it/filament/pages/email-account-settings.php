<?php

declare(strict_types=1);

return [
    'subheading' => 'Aggiorna le autorizzazioni e le impostazioni del tuo account.',
    'tabs' => [
        'general' => 'Generali',
        'blocklist' => 'Elenco dei bloccati della casella',
        'signatures' => 'Firme',
    ],
    'general' => [
        'sync_heading' => 'Sincronizzazione e invio',
    ],
    'sharing' => [
        'label' => 'Condivisione delle email',
        'hint' => 'Cosa vede il tuo spazio di lavoro di questa casella di posta. Le altre caselle mantengono il proprio livello.',
    ],
    'blocklist' => [
        'label' => 'Indirizzi e domini bloccati',
        'emails_label' => 'Indirizzi bloccati',
        'emails_placeholder' => 'noisy@example.com',
        'emails_after_label' => 'Premi Invio per aggiungere ogni indirizzo.',
        'domains_label' => 'Domini bloccati',
        'domains_placeholder' => 'example.com',
        'domains_after_label' => 'Premi Invio per aggiungere ogni dominio.',
        'include_subdomains_label' => 'Includi sottodomini',
        'include_subdomains_hint' => 'Nasconde anche la posta di indirizzi come user@mail.example.com quando blocchi example.com.',
        'include_subdomains_column' => 'Sottodomini',
        'include_subdomains_short' => 'Includi sottodomini',
        'hint' => 'Nascosti solo in questa casella di posta. Gli altri account collegati non sono interessati.',
        'add' => 'Aggiungi all\'elenco dei bloccati',
        'empty_heading' => 'Ancora nessun indirizzo o dominio',
        'empty_description' => 'Le email di domini e indirizzi bloccati non compariranno in questa casella di posta.',
        'notifications' => [
            'added' => 'Elenco dei bloccati aggiornato.',
            'deleted' => 'Voce rimossa dall\'elenco dei bloccati.',
        ],
    ],
    'signatures' => [
        'label' => 'Firme',
        'hint' => 'Usate quando scrivi da questo account.',
        'add' => 'Aggiungi firma',
        'empty_heading' => 'Ancora nessuna firma',
        'empty_description' => 'Crea una firma da aggiungere alle email che invii da questo account.',
    ],
    'actions' => [
        'save' => 'Salva modifiche',
    ],
    'notifications' => [
        'saved' => 'Impostazioni dell\'account salvate.',
    ],
];
