<?php

declare(strict_types=1);

return [
    'title' => 'Integritet för arbetsyta',
    'navigation_label' => 'Integritet för arbetsyta',
    'tabs' => [
        'aria' => 'E-postinställningar för arbetsyta',
        'visibility' => 'Synlighet för e-post',
        'record_creation' => 'Postskapande',
    ],
    'actions' => [
        'save' => 'Spara',
    ],
    'visibility' => [
        'invalid_domain' => '":domain" är inte en domän. Ange en domän som acme.com.',
        'heading' => 'Synlighet för e-post',
        'description' => 'Dölj e-postmeddelanden och kalenderhändelser som berör vissa kontakter överallt i Relaticle.',
        'add' => 'Lägg till kontakter',
        'edit_enforcement' => 'Ändra skyddsnivå',
        'search_placeholder' => 'Sök adresser eller domäner',
        'empty_heading' => 'Inga egna kontakter ännu',
        'empty_hint' => 'Systemstandarderna ovan gäller alltid. Lägg till egna adresser eller domäner när du behöver mer täckning.',
        'emails_label' => 'E-postadresser',
        'emails_placeholder' => 't.ex. juridik@acme.com',
        'emails_after_label' => 'Tryck på Enter för att lägga till varje adress.',
        'domains_label' => 'Domäner',
        'domains_placeholder' => 't.ex. acme.com',
        'domains_after_label' => 'Tryck på Enter för att lägga till varje domän.',
        'include_subdomains_label' => 'Inkludera underdomäner',
        'include_subdomains_hint' => 'Dölj även e-post från adresser som anvandare@mail.example.com när du lägger till example.com.',
        'include_subdomains_short' => 'Inkludera underdomäner',
        'enforcement' => [
            'protected' => [
                'label' => 'Skyddad',
                'description' => 'Döljs bara när varje kontakt i e-postmeddelandet eller händelsen är skyddad eller blockerad.',
            ],
            'blocked' => [
                'label' => 'Blockerad',
                'description' => 'Döljs alltid när den här kontakten finns med i e-postmeddelandet eller händelsen.',
            ],
        ],
        'notifications' => [
            'added' => 'Synlighet för e-post uppdaterad.',
            'updated' => 'Skyddsnivå uppdaterad.',
            'deleted' => 'Synlighetspost borttagen.',
        ],
        'table' => [
            'address' => 'E-post / Domän',
            'subdomains' => 'Underdomäner',
            'enforcement' => 'Skyddsnivå',
            'updated' => 'Senast uppdaterad',
            'added_by' => 'Tillagd av',
            'actions' => 'Åtgärder',
            'members_row' => 'E-postadresser för arbetsytans medlemmar',
            'system_default' => 'Systemstandard',
            'unknown_user' => 'Okänd',
        ],
    ],
    'blocklist' => [
        'heading' => 'Arbetsytans blockeringslista',
        'description' => 'E-post från dessa adresser och domäner döljs från varje ansluten brevlåda i den här arbetsytan.',
        'add' => 'Lägg till i blockeringslistan',
        'empty_heading' => 'Inga adresser eller domäner ännu',
        'empty_description' => 'E-post från blockerade domäner och adresser visas inte i Relaticle för någon brevlåda i den här arbetsytan.',
        'emails_label' => 'Blockerade adresser',
        'emails_placeholder' => 'brus@example.com',
        'emails_after_label' => 'Tryck på Enter för att lägga till varje adress.',
        'domains_label' => 'Blockerade domäner',
        'domains_placeholder' => 'example.com',
        'domains_after_label' => 'Tryck på Enter för att lägga till varje domän.',
        'notifications' => [
            'added' => 'Blockeringslistan uppdaterades.',
            'deleted' => 'Posten togs bort från blockeringslistan.',
        ],
        'table' => [
            'address' => 'E-post / Domän',
            'type' => 'Typ',
            'added_by' => 'Tillagd av',
            'actions' => 'Åtgärder',
            'unknown_user' => 'Okänd',
        ],
    ],
    'record_creation' => [
        'heading' => 'Automatiskt postskapande',
        'description' => 'Gäller varje ansluten brevlåda och kalender i arbetsytan. Adresser på dina medlemmars e-postdomäner skapar aldrig poster. En ändring av den här inställningen påverkar bara nysynkroniserad e-post och nya händelser.',
        'recommended' => 'Rekommenderas',
        'modes' => [
            'all' => [
                'label' => 'Alla kontakter',
                'description' => 'Poster skapas för alla kontakter som förekommer i dina medlemmars e-post och kalenderhändelser.',
            ],
            'selective' => [
                'label' => 'Selektivt kontaktskapande',
                'description' => 'Poster skapas bara för kontakter som får e-post från dina medlemmar eller förekommer i deras kalenderhändelser.',
            ],
            'none' => [
                'label' => 'Inget',
                'description' => 'Inga poster skapas automatiskt. E-post och kalenderhändelser länkas ändå till poster som skapats manuellt.',
            ],
        ],
        'companies' => [
            'label' => 'Skapa företagsposter automatiskt',
            'description' => 'När detta är aktiverat skapas ett företag utifrån en persons e-postdomän. Detta följer kontaktinställningen ovan och är otillgängligt när postskapande är satt till Inget.',
        ],
    ],
    'tiers' => [
        'private' => [
            'label' => 'Privat',
            'description' => 'Inget delas. Bara du kan se dessa e-postmeddelanden.',
        ],
        'metadata_only' => [
            'label' => 'Endast deltagare',
            'description' => 'Din arbetsyta ser deltagare och tidsstämpel. Ämne och meddelande förblir privata.',
        ],
        'subject' => [
            'label' => 'Ämnesrad och deltagare',
            'description' => 'Din arbetsyta ser ämnesrad, deltagare och tidsstämpel. Meddelandet förblir privat.',
        ],
        'full' => [
            'label' => 'Full åtkomst',
            'description' => 'Din arbetsyta ser brödtext, ämnesrad och bilagor.',
        ],
    ],
    'notifications' => [
        'saved' => 'Integritetsinställningarna sparades.',
    ],
];
