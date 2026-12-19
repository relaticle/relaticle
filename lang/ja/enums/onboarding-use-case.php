<?php

declare(strict_types=1);

return [
    'sales' => '営業',
    'customer_success' => 'カスタマーサクセス',
    'recruiting' => '採用',
    'marketing' => 'マーケティング',
    'fundraising' => '資金調達',
    'investing' => '投資',
    'other' => 'その他',
    'descriptions' => [
        'sales' => '商談を追跡し、パイプラインのステージを管理して、売上を獲得します',
        'customer_success' => '更新、ヘルススコア、お客様との関係を管理します',
        'recruiting' => '候補者、面接、採用ワークフローを管理します',
        'marketing' => 'キャンペーン、リード、マーケティングの成果を追跡します',
        'fundraising' => '投資家へのアプローチ、ラウンド、デューデリジェンスを管理します',
        'investing' => '商談の流れ、投資先の会社、投資パイプラインを追跡します',
        'other' => '人物、会社、タスクを自分のやり方で整理します',
    ],
    'sub_options' => [
        'sales' => [
            'outbound' => 'アウトバウンド',
            'inbound' => 'インバウンド',
            'product_led' => 'プロダクト主導',
            'partner_led' => 'パートナー主導',
        ],
        'customer_success' => [
            'high_touch' => 'ハイタッチ',
            'low_touch' => 'ロータッチ',
        ],
        'recruiting' => [
            'applications' => '応募',
            'sourcing' => 'ソーシング',
        ],
        'marketing' => [
            'content' => 'コンテンツ',
            'demand_gen' => 'デマンドジェネレーション',
            'events' => 'イベント',
            'partnerships' => 'パートナーシップ',
        ],
        'fundraising' => [
            'early_stage' => 'アーリーステージ',
            'growth_stage' => 'グロースステージ',
            'late_stage' => 'レイターステージ',
        ],
        'investing' => [
            'early_stage' => 'アーリーステージ',
            'growth_stage' => 'グロースステージ',
            'late_stage' => 'レイターステージ',
        ],
    ],
    'stages' => [
        'customer_success' => [
            'onboarding' => 'オンボーディング',
            'active' => 'アクティブ',
            'renewal_due' => '更新期限',
            'at_risk' => 'リスクあり',
            'renewed' => '更新済み',
            'churned' => '解約',
        ],
        'recruiting' => [
            'sourced' => 'ソーシング済み',
            'applied' => '応募済み',
            'screen' => '書類選考',
            'interview' => '面接',
            'offer' => '内定',
            'hired' => '採用',
            'declined' => '辞退',
        ],
        'fundraising' => [
            'target' => 'ターゲット',
            'intro' => '紹介',
            'first_meeting' => '初回ミーティング',
            'partner_meeting' => 'パートナーミーティング',
            'term_sheet' => 'タームシート',
            'closed' => 'クローズ',
            'passed' => '見送り',
        ],
    ],
];
