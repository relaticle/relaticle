<?php

declare(strict_types=1);

return [
    'title' => '通知',

    'throttled' => [
        'title' => 'リクエストが多すぎます',
        'body' => ':seconds秒待ってから、もう一度お試しください。',
    ],

    'digest' => [
        'heading' => '日次ダイジェスト',
        'title' => '日次ダイジェストを有効にする',
        'description' => '期限切れと本日期限のタスクが含まれます。期限切れまたは本日期限のタスクがある各ワークスペースから、毎朝それぞれメールが届きます。',
    ],

    'collaboration' => [
        'heading' => '共同作業の通知',
        'notify_me_about' => '通知する内容',
    ],

    'channels' => [
        'in_app' => 'アプリ',
        'email' => 'メール',
    ],

    'types' => [
        'task_assigned' => [
            'label' => 'タスクの割り当て',
            'description' => '自分にタスクが割り当てられたときに通知します。',
        ],
        'email_access' => [
            'label' => 'メールアクセス',
            'description' => '自分のメールの閲覧をほかの人がリクエストしたときにメールで通知します。自分のリクエストが承認、拒否、または期限切れになったときも通知します。',
        ],
        'email_shared' => [
            'label' => '共有されたメール',
            'description' => 'メールが自分に共有されたときに通知します。',
        ],
        'task_digest' => [
            'label' => '日次ダイジェスト',
            'description' => '期限切れと本日期限のタスクを毎朝通知します。',
        ],
    ],

    'events' => [
        'task_assigned' => [
            'title' => ':actorがタスクをあなたに割り当てました',
            'title_without_actor' => '新しいタスクがあります',
            'action' => 'タスクを表示',
        ],
    ],

    'panel' => [
        'heading' => '受信トレイ',
        'open' => '受信トレイを開く',
        'open_with_count' => '受信トレイを開く（:count件の対応待ちがあります）|受信トレイを開く（:count件の対応待ちがあります）',
        'close' => '受信トレイを閉じる',
        'settings' => '通知設定',
        'announce' => '新しい通知が:count件あります|新しい通知が:count件あります',
        'announcements' => [
            'archived' => 'アーカイブしました：:title',
            'approved' => '承認しました：:title',
            'denied' => '拒否しました：:title',
            'already_decided' => 'このリクエストはすでに処理されています：:title',
        ],
        'footer' => '最新の:count件の通知を表示しています。',
        'tabs' => [
            'label' => '受信トレイのセクション',
            'notifications' => '通知',
            'requests' => 'リクエスト',
        ],
        'mark_all_read' => 'すべて既読にする',
        'groups' => [
            'today' => '今日',
            'yesterday' => '昨日',
            'earlier' => 'それ以前',
        ],
        'row' => [
            'unread' => '未読',
            'mark_read' => '既読にする',
            'mark_unread' => '未読にする',
            'archive' => 'アーカイブ',
        ],
        'requests' => [
            'view' => '表示',
            'approve' => '承認',
            'deny' => '拒否',
            'approved' => '承認済み',
            'denied' => '拒否済み',
            'already_decided' => 'このリクエストはすでに処理されています。',
            'expires' => '有効期限：:when',
        ],
        'empty' => [
            'notifications' => [
                'heading' => 'すべて確認済みです',
                'description' => 'タスクの割り当て、インポートとエクスポート、このワークスペースのその他の更新がここに届きます。',
            ],
            'requests' => [
                'heading' => '待機中のリクエストはありません',
                'description' => 'あなたが管理しているものを同僚がリクエストすると、ここで承認や拒否を決められます。',
            ],
            'settings' => '設定',
        ],
    ],

    'saved' => '通知設定を更新しました。',
];
