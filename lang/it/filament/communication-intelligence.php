<?php

declare(strict_types=1);

return [
    'heading' => 'Analisi delle comunicazioni',
    'fields' => [
        'first_interaction' => [
            'label' => 'Prima interazione',
            'placeholder' => 'Mai',
        ],
        'last_interaction' => [
            'label' => 'Ultima interazione',
            'placeholder' => 'Mai',
        ],
        'connection_strength' => [
            'label' => 'Intensità',
        ],
        'strongest_connection' => [
            'label' => 'Collega più vicino',
            'placeholder' => 'Nessuno',
        ],
        'first_email' => [
            'label' => 'Prima email',
            'placeholder' => 'Mai',
        ],
        'last_email' => [
            'label' => 'Ultima email',
            'placeholder' => 'Mai',
        ],
        'first_calendar' => [
            'label' => 'Prima riunione',
            'placeholder' => 'Mai',
        ],
        'last_calendar' => [
            'label' => 'Ultima riunione',
            'placeholder' => 'Mai',
        ],
        'next_calendar' => [
            'label' => 'Prossima riunione',
            'placeholder' => 'Nessuna',
        ],
    ],
    'connection_strength' => [
        'none' => 'Nessun legame',
        'very_weak' => 'Molto debole',
        'weak' => 'Debole',
        'good' => 'Buono',
        'strong' => 'Forte',
        'very_strong' => 'Molto forte',
    ],
];
