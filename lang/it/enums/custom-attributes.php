<?php

declare(strict_types=1);

return [
    'company' => [
        'icp' => [
            'name' => 'ICP',
        ],
        'domains' => [
            'name' => 'Domini',
        ],
        'linkedin' => [
            'name' => 'LinkedIn',
        ],
    ],
    'people' => [
        'emails' => [
            'name' => 'Email',
        ],
        'phone_number' => [
            'name' => 'Telefono',
        ],
        'job_title' => [
            'name' => 'Qualifica',
        ],
        'linkedin' => [
            'name' => 'LinkedIn',
        ],
    ],
    'opportunity' => [
        'amount' => [
            'name' => 'Importo',
        ],
        'close_date' => [
            'name' => 'Data di chiusura',
        ],
        'stage' => [
            'name' => 'Fase',
            'options' => [
                'prospecting' => 'Prospezione',
                'qualification' => 'Qualificazione',
                'needs_analysis' => 'Analisi delle esigenze',
                'value_proposition' => 'Proposta di valore',
                'id_decision_makers' => 'Identificazione dei decisori',
                'perception_analysis' => 'Analisi della percezione',
                'proposal_price_quote' => 'Proposta/Preventivo',
                'negotiation_review' => 'Negoziazione/Revisione',
                'closed_won' => 'Chiusa vinta',
                'closed_lost' => 'Chiusa persa',
            ],
        ],
    ],
    'task' => [
        'status' => [
            'name' => 'Stato',
            'options' => [
                'to_do' => 'Da fare',
                'in_progress' => 'In corso',
                'done' => 'Completata',
            ],
        ],
        'priority' => [
            'name' => 'Priorità',
            'options' => [
                'low' => 'Bassa',
                'medium' => 'Media',
                'high' => 'Alta',
            ],
        ],
        'description' => [
            'name' => 'Descrizione',
        ],
        'due_date' => [
            'name' => 'Scadenza',
        ],
    ],
    'note' => [
        'body' => [
            'name' => 'Testo',
        ],
    ],
];
