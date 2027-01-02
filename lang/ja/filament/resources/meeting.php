<?php

declare(strict_types=1);

return [
    'navigation_label' => 'ミーティング',
    'view' => [
        'heading' => 'ミーティング',
    ],
    'time' => [
        'all_day' => '終日',
    ],
    'sections' => [
        'participants' => [
            'heading' => '参加者',
            'empty' => '参加者はいません',
        ],
        'linked_records' => [
            'heading' => 'リンクされたレコード',
            'empty' => [
                'heading' => 'リンクされたレコードはありません',
                'description' => '人物、会社、商談をこのミーティングにリンクします。',
            ],
        ],
        'description' => [
            'heading' => '説明',
        ],
    ],
    'attendees' => [
        'host' => 'ホスト',
        'guest' => 'ゲスト',
        'show_more' => 'さらに表示',
        'show_less' => '表示を減らす',
    ],
    'actions' => [
        'link_records' => [
            'label' => 'レコードをリンク',
        ],
        'unlink_record' => [
            'label' => ':nameのリンクを解除',
            'heading' => ':nameとこのミーティングのリンクを解除しますか？',
            'submit' => 'リンクを解除',
            'description' => 'ミーティングはカレンダーに残ります。このレコードには表示されなくなります。',
        ],
        'join' => [
            'label' => '参加',
        ],
        'rsvp' => [
            'label' => '出欠',
            'accepted' => [
                'label' => '承諾',
            ],
            'tentative' => [
                'label' => '未定',
            ],
            'declined' => [
                'label' => '辞退',
                'heading' => 'このミーティングを辞退しますか？',
                'description' => 'カレンダーの出欠が辞退に更新されます。ミーティングは、ほかのゲストのカレンダーには残ります。',
            ],
        ],
    ],
    'linked_record_types' => [
        'people' => '人物',
        'companies' => '会社',
        'opportunities' => '商談',
    ],
    'fields' => [
        'record_type' => [
            'label' => '種類',
        ],
        'record' => [
            'label' => 'レコード',
        ],
        'organizer' => [
            'label' => '主催者',
        ],
        'email_address' => [
            'label' => 'メール',
        ],
        'html_link' => [
            'label' => 'カレンダーで開く',
        ],
    ],

    'columns' => [
        'starts_at' => [
            'label' => '時間',
        ],
        'organizer_name' => [
            'label' => '主催者',
        ],
        'attendees_count' => [
            'label' => '参加者',
        ],
        'people_count' => [
            'label' => '人物',
        ],
        'companies_count' => [
            'label' => '会社',
        ],
        'opportunities_count' => [
            'label' => '商談',
        ],
        'response_status' => [
            'label' => '自分の出欠',
        ],
    ],

    'filters' => [
        'response_status' => [
            'label' => '自分の出欠',
        ],
    ],

    'notifications' => [
        'rsvp' => [
            'accepted' => [
                'title' => '招待を承諾しました。カレンダーを更新しました。',
            ],
            'tentative' => [
                'title' => '「未定」にしました。カレンダーを更新しました。',
            ],
            'declined' => [
                'title' => '招待を辞退しました。カレンダーを更新しました。',
            ],
            'failed' => [
                'title' => '出欠を更新できませんでした。',
                'body' => 'メールボックスを再接続して、もう一度お試しください。',
            ],
            'not_synced' => [
                'title' => '出欠を更新できませんでした。',
                'body' => 'このミーティングは、まだあなたのカレンダーに表示されていません。しばらくしてからもう一度お試しください。',
            ],
        ],
    ],

    'empty_state' => [
        'heading' => 'ミーティングはまだありません',
        'description' => '同期したカレンダーのミーティングがここに表示されます。',
    ],
];
