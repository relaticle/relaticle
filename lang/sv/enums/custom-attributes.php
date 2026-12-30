<?php

declare(strict_types=1);

return [
    'company' => [
        'icp' => ['name' => 'ICP'],
        'domains' => ['name' => 'Domäner'],
        'linkedin' => ['name' => 'LinkedIn'],
    ],
    'people' => [
        'emails' => ['name' => 'E-postadresser'],
        'phone_number' => ['name' => 'Telefonnummer'],
        'job_title' => ['name' => 'Yrkestitel'],
        'linkedin' => ['name' => 'LinkedIn'],
    ],
    'opportunity' => [
        'amount' => ['name' => 'Belopp'],
        'close_date' => ['name' => 'Avslutsdatum'],
        'stage' => [
            'name' => 'Steg',
            'options' => [
                'prospecting' => 'Prospektering',
                'qualification' => 'Kvalificering',
                'needs_analysis' => 'Behovsanalys',
                'value_proposition' => 'Värdeerbjudande',
                'id_decision_makers' => 'Identifiera beslutsfattare',
                'perception_analysis' => 'Uppfattningsanalys',
                'proposal_price_quote' => 'Förslag / Offert',
                'negotiation_review' => 'Förhandling / Granskning',
                'closed_won' => 'Stängd vunnen',
                'closed_lost' => 'Stängd förlorad',
            ],
        ],
    ],
    'task' => [
        'status' => [
            'name' => 'Status',
            'options' => [
                'to_do' => 'Att göra',
                'in_progress' => 'Pågår',
                'done' => 'Klart',
            ],
        ],
        'priority' => [
            'name' => 'Prioritet',
            'options' => [
                'low' => 'Låg',
                'medium' => 'Medel',
                'high' => 'Hög',
            ],
        ],
        'description' => ['name' => 'Beskrivning'],
        'due_date' => ['name' => 'Förfallodatum'],
    ],
    'note' => [
        'body' => ['name' => 'Innehåll'],
    ],
];
