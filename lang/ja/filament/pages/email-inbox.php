<?php

declare(strict_types=1);

return [
    'navigation_label' => 'メール',
    'account_filter' => [
        'label' => 'メールボックス',
    ],
    'tabs' => [
        'drafts' => '下書き',
        'outbox' => '送信トレイ',
        'templates' => 'テンプレート',
    ],
    'drafts' => [
        'columns' => [
            'subject' => '下書き',
            'last_edited' => '最終編集',
        ],
        'actions' => [
            'open' => '続きを書く',
            'delete' => '下書きを削除',
            'delete_selected' => '下書きを削除',
        ],
        'empty' => [
            'heading' => '下書きはありません',
            'description' => '送信前に閉じたメッセージはここに保存されます。',
        ],
        'notifications' => [
            'deleted' => '下書きを削除しました',
            'bulk_deleted' => '{1}1 件の下書きを削除しました|[2,*]:count件の下書きを削除しました',
        ],
    ],
    'outbox' => [
        'empty' => [
            'heading' => '送信トレイにメールはありません',
            'description' => '送信待ちと予約済みのメールは、送信されるまでここに表示されます。',
        ],
    ],
    'search' => [
        'placeholder' => 'メールを検索…',
        'clear' => '検索をクリア',
    ],
    'subject' => [
        'none' => '（件名なし）',
        'hidden' => '（件名は非表示）',
    ],
    'pagination' => [
        'previous' => '前へ',
        'next' => '次へ',
        'range' => ':total件中:first〜:last件',
    ],
    'list_empty' => [
        'no_results' => '「:search」の検索結果はありません',
        'all' => 'メールはありません',
        'sent' => '送信済みのメールはありません',
        'inbox' => '受信したメールはありません',
    ],
    'list_row' => [
        'via' => ':name経由',
        'via_mailboxes' => '{1}1 つのメールボックス経由|[2,*]:count個のメールボックス経由',
        'access_granted_via' => 'アクセスを許可した経路：',
        'timestamp_yesterday' => '昨日、:time',
        'request_access' => ':nameにアクセスをリクエスト',
        'requested' => 'リクエスト済み',
        'opening' => '開いています…',
    ],
    'pending_access' => [
        'heading' => '{1}保留中のアクセスリクエスト 1 件|[2,*]保留中のアクセスリクエスト:count件',
        'unknown_user' => '不明な人物',
        'approve' => '承認',
        'deny' => '拒否',
    ],
    'compose' => [
        'label' => '作成',
        'notifications' => [
            'queued' => [
                'title' => 'メールを送信待ちにしました',
                'body' => 'メールを送信しています。',
            ],
        ],
    ],
    'privacy_gate' => [
        'metadata_only' => [
            'heading' => 'メールの本文と件名は制限されています',
            'description' => '参加者と日付の情報は確認できます。件名と本文を見るにはアクセスをリクエストしてください。',
        ],
        'subject_only' => [
            'heading' => 'メールの本文は制限されています',
            'description' => '件名は確認できますが、メール本文は非表示です。さらに見るにはアクセスをリクエストしてください。',
        ],
        'private' => [
            'heading' => 'このメールは非公開です',
            'description' => 'この内容を見られるのは、メールの所有者だけです。',
        ],
        'request_hint' => 'さらにアクセスを求めるには、上の「:action」を選択してください。',
        'request_pending' => 'アクセスリクエストは保留中です。',
    ],
    'reader' => [
        'heading' => 'メールを表示',
        'internal' => '社内メールです。ワークスペースのメンバーだけが見られます。',
        'unknown_sender' => '（送信者不明）',
        'no_body' => '（メッセージ本文なし）',
        'attachments' => [
            'unnamed' => '名前のないファイル',
            'processing' => '処理中…',
        ],
    ],
    'back_to_list' => '一覧に戻る',
    'recipients' => [
        'from' => '差出人',
        'to' => '宛先',
        'to_heading' => '宛先',
        'cc' => 'CC',
        'cc_heading' => 'CC',
        'more' => '{1}ほか 1 人|[2,*]ほか:count人',
        'details' => '送信者と宛先',
    ],
    'row_actions' => [
        'label' => 'メールの操作',
    ],
    'mark_all_read' => [
        'label' => 'すべて既読にする',
    ],
    'reply_forward' => [
        'modal_headings' => [
            'reply_all' => '全員に返信',
            'forward' => '転送',
            'reply' => '返信',
        ],
        'notifications' => [
            'queued' => [
                'title' => 'メールを送信待ちにしました',
            ],
        ],
    ],
    'sharing' => [
        'label' => '共有',
        'modal_heading' => '共有設定',
        'fields' => [
            'privacy_tier' => [
                'label' => 'このメールを見られるのは誰ですか？',
            ],
            'shares' => [
                'label' => '特定のメンバーと共有',
                'description' => '上の設定で許可される範囲より広いアクセスを、指定した人に与えます。',
                'add_action_label' => 'メンバーを追加',
                'new_item' => '新しいメンバー',
            ],
            'shared_with' => [
                'label' => 'メンバー',
                'placeholder' => 'メンバーを選択…',
            ],
            'tier' => [
                'label' => 'アクセスレベル',
            ],
        ],
        'notifications' => [
            'saved' => [
                'title' => '共有設定を保存しました。',
            ],
        ],
    ],
    'request_access' => [
        'label' => 'アクセスをリクエスト',
        'fields' => [
            'tier_requested' => [
                'label' => 'リクエストするアクセスレベル',
            ],
        ],
        'notifications' => [
            'pending' => [
                'title' => 'このメールには、すでに保留中のリクエストがあります。',
            ],
            'sent' => [
                'title' => 'アクセスリクエストを送信しました。',
            ],
        ],
    ],
    'compose_form' => [
        'signature' => [
            'label' => '署名',
        ],
    ],
];
