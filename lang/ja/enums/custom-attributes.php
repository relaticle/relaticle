<?php

declare(strict_types=1);

return [
    'company' => [
        'icp' => ['name' => 'ICP'],
        'domains' => ['name' => 'ドメイン'],
        'linkedin' => ['name' => 'LinkedIn'],
    ],
    'people' => [
        'emails' => ['name' => 'メールアドレス'],
        'phone_number' => ['name' => '電話番号'],
        'job_title' => ['name' => '役職'],
        'linkedin' => ['name' => 'LinkedIn'],
    ],
    'opportunity' => [
        'amount' => ['name' => '金額'],
        'close_date' => ['name' => 'クローズ日'],
        'stage' => [
            'name' => 'ステージ',
            'options' => [
                'prospecting' => '見込み開拓',
                'qualification' => '適格性確認',
                'needs_analysis' => 'ニーズ分析',
                'value_proposition' => '価値提案',
                'id_decision_makers' => '意思決定者の特定',
                'perception_analysis' => '認識分析',
                'proposal_price_quote' => '提案/見積り',
                'negotiation_review' => '交渉/レビュー',
                'closed_won' => '受注',
                'closed_lost' => '失注',
            ],
        ],
    ],
    'task' => [
        'status' => [
            'name' => 'ステータス',
            'options' => [
                'to_do' => '未着手',
                'in_progress' => '進行中',
                'done' => '完了',
            ],
        ],
        'priority' => [
            'name' => '優先度',
            'options' => [
                'low' => '低',
                'medium' => '中',
                'high' => '高',
            ],
        ],
        'description' => ['name' => '説明'],
        'due_date' => ['name' => '期限'],
    ],
    'note' => [
        'body' => ['name' => '本文'],
    ],
];
