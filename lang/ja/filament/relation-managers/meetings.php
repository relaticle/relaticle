<?php

declare(strict_types=1);

return [
    'title' => 'ミーティング',
    'label' => 'ミーティング',
    'plural_label' => 'ミーティング',

    'columns' => [
        'title' => [
            'label' => 'タイトル',
        ],
        'starts_at' => [
            'label' => '時間',
        ],
        'attendees_count' => [
            'label' => '参加者',
        ],
        'status' => [
            'label' => 'ステータス',
        ],
        'response_status' => [
            'label' => '自分の出欠',
        ],
    ],

    'actions' => [
        'link_to_record' => [
            'label' => 'レコードにリンク',
        ],
        'unlink_from_record' => [
            'label' => 'このレコードとのリンクを解除',
        ],
    ],

    'notifications' => [
        'linked' => [
            'title' => 'ミーティングをリンクしました。',
        ],
        'unlinked' => [
            'title' => 'ミーティングのリンクを解除しました。',
        ],
    ],
];
