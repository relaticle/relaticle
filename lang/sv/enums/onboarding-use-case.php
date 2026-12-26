<?php

declare(strict_types=1);

return [
    'sales' => 'Försäljning',
    'customer_success' => 'Kundframgång',
    'recruiting' => 'Rekrytering',
    'marketing' => 'Marknadsföring',
    'fundraising' => 'Kapitalanskaffning',
    'investing' => 'Investeringar',
    'other' => 'Annat',
    'descriptions' => [
        'sales' => 'Följ affärer, hantera säljprocessens steg och stäng intäkter',
        'customer_success' => 'Hantera förnyelser, kundhälsa och kundrelationer',
        'recruiting' => 'Hantera kandidater, intervjuer och rekryteringsflöden',
        'marketing' => 'Följ kampanjer, leads och marknadsföringsresultat',
        'fundraising' => 'Hantera investerarkontakter, rundor och due diligence',
        'investing' => 'Följ affärsflöde, portföljbolag och investeringspipeline',
        'other' => 'Organisera personer, företag och uppgifter på ditt sätt',
    ],
    'sub_options' => [
        'sales' => [
            'outbound' => 'Utgående (outbound)',
            'inbound' => 'Inkommande (inbound)',
            'product_led' => 'Produktdriven',
            'partner_led' => 'Partnerdriven',
        ],
        'customer_success' => [
            'high_touch' => 'Hög personlig kontakt',
            'low_touch' => 'Låg personlig kontakt',
        ],
        'recruiting' => [
            'applications' => 'Ansökningar',
            'sourcing' => 'Uppsökande rekrytering',
        ],
        'marketing' => [
            'content' => 'Innehåll',
            'demand_gen' => 'Efterfrågegenerering',
            'events' => 'Evenemang',
            'partnerships' => 'Partnerskap',
        ],
        'fundraising' => [
            'early_stage' => 'Tidigt skede',
            'growth_stage' => 'Tillväxtskede',
            'late_stage' => 'Sent skede',
        ],
        'investing' => [
            'early_stage' => 'Tidigt skede',
            'growth_stage' => 'Tillväxtskede',
            'late_stage' => 'Sent skede',
        ],
    ],
    'stages' => [
        'customer_success' => [
            'onboarding' => 'Introduktion',
            'active' => 'Aktiv',
            'renewal_due' => 'Dags för förnyelse',
            'at_risk' => 'I riskzonen',
            'renewed' => 'Förnyad',
            'churned' => 'Avslutad kund',
        ],
        'recruiting' => [
            'sourced' => 'Identifierad',
            'applied' => 'Ansökt',
            'screen' => 'Urval',
            'interview' => 'Intervju',
            'offer' => 'Erbjudande',
            'hired' => 'Anställd',
            'declined' => 'Avböjd',
        ],
        'fundraising' => [
            'target' => 'Mål',
            'intro' => 'Introduktion',
            'first_meeting' => 'Första möte',
            'partner_meeting' => 'Partnermöte',
            'term_sheet' => 'Term sheet',
            'closed' => 'Stängd',
            'passed' => 'Avstod',
        ],
    ],
];
