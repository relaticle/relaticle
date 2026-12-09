<?php

declare(strict_types=1);

return [
    'sales' => 'Vendite',
    'customer_success' => 'Customer success',
    'recruiting' => 'Selezione del personale',
    'marketing' => 'Marketing',
    'fundraising' => 'Raccolta di capitali',
    'investing' => 'Investimenti',
    'other' => 'Altro',
    'descriptions' => [
        'sales' => 'Segui le trattative, gestisci le fasi della pipeline e chiudi le vendite',
        'customer_success' => 'Gestisci rinnovi, indici di salute e relazioni con i clienti',
        'recruiting' => 'Gestisci candidati, colloqui e processi di assunzione',
        'marketing' => 'Segui campagne, lead e risultati di marketing',
        'fundraising' => 'Gestisci i contatti con gli investitori, i round e la due diligence',
        'investing' => 'Segui il flusso di trattative, le aziende in portafoglio e la pipeline di investimento',
        'other' => 'Organizza persone, aziende e attività a modo tuo',
    ],
    'sub_options' => [
        'sales' => [
            'outbound' => 'Outbound',
            'inbound' => 'Inbound',
            'product_led' => 'Guidato dal prodotto',
            'partner_led' => 'Guidato dai partner',
        ],
        'customer_success' => [
            'high_touch' => 'Alto coinvolgimento',
            'low_touch' => 'Basso coinvolgimento',
        ],
        'recruiting' => [
            'applications' => 'Candidature',
            'sourcing' => 'Ricerca candidati',
        ],
        'marketing' => [
            'content' => 'Contenuti',
            'demand_gen' => 'Generazione della domanda',
            'events' => 'Eventi',
            'partnerships' => 'Partnership',
        ],
        'fundraising' => [
            'early_stage' => 'Fase iniziale',
            'growth_stage' => 'Fase di crescita',
            'late_stage' => 'Fase avanzata',
        ],
        'investing' => [
            'early_stage' => 'Fase iniziale',
            'growth_stage' => 'Fase di crescita',
            'late_stage' => 'Fase avanzata',
        ],
    ],
    'stages' => [
        'customer_success' => [
            'onboarding' => 'Onboarding',
            'active' => 'Attivo',
            'renewal_due' => 'Rinnovo in scadenza',
            'at_risk' => 'A rischio',
            'renewed' => 'Rinnovato',
            'churned' => 'Perso',
        ],
        'recruiting' => [
            'sourced' => 'Individuato',
            'applied' => 'Candidatura ricevuta',
            'screen' => 'Preselezione',
            'interview' => 'Colloquio',
            'offer' => 'Offerta',
            'hired' => 'Assunto',
            'declined' => 'Rifiutato',
        ],
        'fundraising' => [
            'target' => 'Da contattare',
            'intro' => 'Presentazione',
            'first_meeting' => 'Prima riunione',
            'partner_meeting' => 'Riunione con i partner',
            'term_sheet' => 'Term sheet',
            'closed' => 'Chiuso',
            'passed' => 'Non interessato',
        ],
    ],
];
