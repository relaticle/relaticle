<?php

declare(strict_types=1);

return [
    'navigation_label' => 'アクセスリクエスト',
    'tabs' => [
        'aria' => 'アクセスリクエストのタブ',
        'incoming' => '受信',
        'outgoing' => '送信済み',
    ],
    'filters' => [
        'label' => 'ステータス',
        'all' => 'すべて',
    ],
    'statuses' => [
        'pending' => '保留中',
        'approved' => '承認済み',
        'denied' => '拒否済み',
        'cancelled' => 'キャンセル済み',
        'expired' => '期限切れ',
    ],
    'columns' => [
        'requested_by' => 'リクエスト元',
        'sent_to' => '送信先',
        'email' => 'メール',
        'access' => 'アクセス',
        'requested' => 'リクエスト日時',
    ],
    'search' => [
        'placeholder' => '名前または件名で検索…',
    ],
    'request' => [
        'requested_incoming' => 'がアクセスをリクエストしました',
        'requested_outgoing' => 'あなたがアクセスをリクエストしました',
        'unknown_user' => '不明な人物',
        'email_unavailable' => '関連するメールは利用できなくなりました。',
    ],
    'empty' => [
        'filtered_heading' => [
            'pending' => '保留中のリクエストはありません',
            'approved' => '承認済みのリクエストはありません',
            'denied' => '拒否されたリクエストはありません',
            'cancelled' => 'キャンセルされたリクエストはありません',
            'expired' => '期限切れのリクエストはありません',
        ],
        'filtered_description' => '別のフィルターを試すか、現在のフィルターを解除してください。',
        'show_all' => 'すべて表示',
        'incoming_heading' => '受信したリクエストはありません',
        'outgoing_heading' => '送信したリクエストはありません',
        'incoming_description' => '誰かがあなたの非公開メールへのアクセスを求めると、ここに表示されます。',
        'outgoing_description' => 'まだメールへのアクセスをリクエストしていません。',
    ],
    'actions' => [
        'open_email' => 'メールを開く',
        'approve' => [
            'label' => '承認',
            'modal_heading' => 'アクセスリクエストを承認',
            'modal_description' => ':nameにこのメールへのアクセスを許可しますか？',
            'modal_submit_label' => '承認',
        ],
        'deny' => [
            'label' => '拒否',
            'modal_heading' => 'アクセスリクエストを拒否',
            'modal_description' => ':nameのアクセスリクエストを拒否しますか？',
            'modal_submit_label' => '拒否',
        ],
        'cancel' => [
            'label' => 'リクエストをキャンセル',
            'modal_heading' => 'アクセスリクエストをキャンセル',
            'modal_description' => ':nameのメールへのアクセスリクエストを取り下げますか？',
            'modal_submit_label' => 'リクエストをキャンセル',
        ],
        'fallback_user' => 'この人',
    ],
    'notifications' => [
        'approved' => 'アクセスリクエストを承認しました。',
        'denied' => 'アクセスリクエストを拒否しました。',
        'cancelled' => 'アクセスリクエストをキャンセルしました。',
        'no_longer_pending' => 'このリクエストは保留中ではなくなりました。',
    ],
];
