<?php

declare(strict_types=1);

return [
    'actions' => [
        'manage_sharing' => [
            'label' => '共有',
            'modal_heading' => '共有設定',
            'submit' => '保存',
        ],
        'summarize_thread' => [
            'label' => 'スレッドを要約',
            'modal_heading' => 'AI によるスレッドの要約',
            'empty' => 'このスレッドで利用できる要約はありません。',
            'failed' => 'AI プロバイダーが要約を生成できませんでした。後でもう一度お試しください。',
            'generated' => ':timeに生成',
            'copy' => 'コピー',
            'copied' => 'コピーしました',
        ],
        'request_access' => [
            'label' => 'アクセスをリクエスト',
            'modal_heading' => 'アクセスをリクエスト',
        ],
        'approve_access_request' => [
            'modal_heading' => 'アクセスリクエストを承認',
        ],
        'deny_access_request' => [
            'modal_heading' => 'アクセスリクエストを拒否',
        ],
    ],
    'fields' => [
        'privacy_tier' => [
            'label' => 'このメールを見られるのは誰ですか？',
        ],
        'shares' => [
            'label' => '特定のメンバーと共有',
        ],
        'shared_with' => [
            'label' => 'メンバー',
        ],
        'tier' => [
            'label' => 'アクセスレベル',
        ],
        'tier_requested' => [
            'label' => 'リクエストするアクセスレベル',
        ],
    ],
    'empty' => [
        'heading' => 'メールはありません',
        'description' => 'このレコードにはメールがないか、権限により非表示になっている可能性があります。',
        'compose' => '作成',
    ],
    'protected' => [
        'heading' => 'ここに表示できるものはありません',
        'description' => 'このレコードは保護されています。メールとミーティングはここでは非表示のままです。',
    ],
    'blocked' => [
        'heading' => 'ここに表示できるものはありません',
        'description' => 'このレコードはブロックされています。メールとミーティングはここでは非表示のままです。',
    ],

    'notifications' => [
        'sharing_saved' => [
            'title' => '共有設定を保存しました。',
        ],
        'pending_request' => [
            'title' => 'このメールには、すでに保留中のリクエストがあります。',
        ],
        'access_request_sent' => [
            'title' => 'アクセスリクエストを送信しました。',
        ],
        'access_request_approved' => [
            'title' => 'アクセスリクエストを承認しました。',
        ],
        'access_request_denied' => [
            'title' => 'アクセスリクエストを拒否しました。',
        ],
    ],
];
