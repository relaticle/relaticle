<?php

declare(strict_types=1);

return [
    'heading' => 'コミュニケーションインテリジェンス',
    'fields' => [
        'first_interaction' => [
            'label' => '最初のやり取り',
            'placeholder' => 'なし',
        ],
        'last_interaction' => [
            'label' => '最後のやり取り',
            'placeholder' => 'なし',
        ],
        'connection_strength' => [
            'label' => 'つながりの強さ',
        ],
        'strongest_connection' => [
            'label' => '最も親しい同僚',
            'placeholder' => '該当者なし',
        ],
        'first_email' => [
            'label' => '最初のメール',
            'placeholder' => 'なし',
        ],
        'last_email' => [
            'label' => '最後のメール',
            'placeholder' => 'なし',
        ],
        'first_calendar' => [
            'label' => '最初のミーティング',
            'placeholder' => 'なし',
        ],
        'last_calendar' => [
            'label' => '最後のミーティング',
            'placeholder' => 'なし',
        ],
        'next_calendar' => [
            'label' => '次のミーティング',
            'placeholder' => 'なし',
        ],
    ],
    'connection_strength' => [
        'none' => 'つながりなし',
        'very_weak' => '非常に弱い',
        'weak' => '弱い',
        'good' => '良好',
        'strong' => '強い',
        'very_strong' => '非常に強い',
    ],
];
