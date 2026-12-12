<?php

declare(strict_types=1);

return [
    'title' => 'アクセストークン',

    'sections' => [
        'create' => [
            'title' => 'アクセストークンを作成',
            'description' => 'アクセストークンを使うと、サードパーティのサービスや AI エージェントが、あなたに代わってこのアプリケーションで認証できます。',
        ],
        'manage' => [
            'title' => 'アクセストークンの管理',
            'description' => '不要になった既存のトークンは削除できます。',
        ],
    ],

    'form' => [
        'name' => 'トークン名',
        'workspace' => 'ワークスペース',
        'expiration' => '有効期限',
        'expiration_placeholder' => '有効期限を選択...',
        'permissions' => '権限',
        'token' => 'トークン',
    ],

    'table' => [
        'columns' => [
            'name' => '名前',
            'workspace' => 'ワークスペース',
            'abilities' => '権限',
            'expires_at' => '有効期限',
            'last_used_at' => '最終使用',
            'created_at' => '作成日',
        ],
        'placeholders' => [
            'no_workspace' => '-',
            'never' => 'なし',
        ],
    ],

    'actions' => [
        'create' => '作成',
    ],

    'permissions' => [
        'all' => 'すべて',
        'read' => '読み取り',
        'create' => '作成',
        'update' => '更新',
        'delete' => '削除',
        'email_read' => 'メールの読み取り',
        'email_draft' => 'メールの下書き',
        'email_send' => 'メールの送信',
    ],

    'modals' => [
        'show_token' => [
            'title' => 'アクセストークン',
            'description' => '新しいアクセストークンをコピーしてください。セキュリティのため、再表示されません。',
            'cancel_label' => '閉じる',
            'copy_to_clipboard_tooltip' => 'クリップボードにコピー',
            'copied_tooltip' => 'コピーしました！',
        ],
        'permissions' => [
            'title' => 'アクセストークンの権限',
            'action_label' => '権限',
            'tooltip' => '権限を編集',
            'heading' => '権限：:name',
        ],
        'delete' => [
            'title' => 'アクセストークンを削除',
            'description' => 'このアクセストークンを削除してもよろしいですか？',
        ],
    ],

    'expirations' => [
        '1' => '1日',
        '7' => '7日',
        '30' => '30日',
        '60' => '60日',
        '90' => '90日',
        '180' => '180日',
        '365' => '1年',
        '0' => '無期限',
    ],

    'notifications' => [
        'workspace_not_member' => 'このワークスペースに所属していません。',
        'permissions_updated' => 'アクセストークンの権限を更新しました。',
        'deleted' => 'アクセストークンを削除しました。',
    ],

    'empty_state' => [
        'heading' => 'アクセストークンがありません',
        'description' => '上でトークンを作成して始めましょう。',
    ],

    'connectors' => [
        'title' => 'AI コネクター',
        'description' => '同意画面から接続した Claude、ChatGPT、Maxforms などのアシスタントやアプリです。取り消すと、そのアクセスは直ちに無効になります。',
        'columns' => [
            'name' => 'コネクター',
            'workspace' => 'ワークスペース',
            'active_tokens' => '有効なトークン',
        ],
        'actions' => [
            'revoke' => '取り消す',
        ],
        'modals' => [
            'revoke' => [
                'title' => 'コネクターを取り消す',
                'description' => 'アシスタントは、このワークスペースへのアクセスを直ちに失います。いつでももう一度接続できます。',
            ],
        ],
        'notifications' => [
            'revoked' => 'コネクターを取り消しました。',
        ],
        'empty_state' => [
            'heading' => 'AI コネクターがありません',
            'description' => 'Claude または ChatGPT から Relaticle を接続すると、コネクターがここに表示されます。',
        ],
    ],

    'integrations' => [
        'heading' => '次にやること',
        'api_link' => 'REST API',
        'api_description' => 'CRM のデータをプログラムから管理できます。',
        'mcp_link' => 'MCP サーバー',
        'mcp_description' => 'Claude などの AI アシスタントを接続できます。',
        'forms_link' => 'ウェブフォーム',
        'forms_description' => 'Maxforms を使って、フォームの送信内容をレコードにできます。',
    ],

    'user_menu' => 'アクセストークン',
];
