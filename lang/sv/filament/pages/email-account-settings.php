<?php

declare(strict_types=1);

return [
    'subheading' => 'Uppdatera dina kontobehörigheter och inställningar.',
    'tabs' => [
        'general' => 'Allmänt',
        'blocklist' => 'Brevlådans blockeringslista',
        'signatures' => 'Signaturer',
    ],
    'general' => [
        'sync_heading' => 'Synkronisering och utskick',
    ],
    'sharing' => [
        'label' => 'E-postdelning',
        'hint' => 'Vad din arbetsyta ser från den här brevlådan. Andra brevlådor behåller sin egen nivå.',
    ],
    'blocklist' => [
        'label' => 'Blockerade adresser och domäner',
        'emails_label' => 'Blockerade adresser',
        'emails_placeholder' => 'brus@example.com',
        'emails_after_label' => 'Tryck på Enter för att lägga till varje adress.',
        'domains_label' => 'Blockerade domäner',
        'domains_placeholder' => 'example.com',
        'domains_after_label' => 'Tryck på Enter för att lägga till varje domän.',
        'include_subdomains_label' => 'Inkludera underdomäner',
        'include_subdomains_hint' => 'Dölj även e-post från adresser som anvandare@mail.example.com när du blockerar example.com.',
        'include_subdomains_column' => 'Underdomäner',
        'include_subdomains_short' => 'Inkludera underdomäner',
        'hint' => 'Döljs endast i den här brevlådan. Andra anslutna konton påverkas inte.',
        'add' => 'Lägg till i blockeringslistan',
        'empty_heading' => 'Inga adresser eller domäner ännu',
        'empty_description' => 'E-post från blockerade domäner och adresser visas inte i den här brevlådan.',
        'notifications' => [
            'added' => 'Blockeringslistan uppdaterades.',
            'deleted' => 'Posten togs bort från blockeringslistan.',
        ],
    ],
    'signatures' => [
        'label' => 'Signaturer',
        'hint' => 'Används när du skriver från det här kontot.',
        'add' => 'Lägg till signatur',
        'empty_heading' => 'Inga signaturer ännu',
        'empty_description' => 'Skapa en signatur som läggs till i e-post du skickar från det här kontot.',
    ],
    'actions' => [
        'save' => 'Spara ändringar',
    ],
    'notifications' => [
        'saved' => 'Kontoinställningarna sparades.',
    ],
];
