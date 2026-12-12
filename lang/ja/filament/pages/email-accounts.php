<?php

declare(strict_types=1);

return [
    'title' => 'メールとカレンダーの接続',
    'navigation_label' => '接続',
    'subheading' => 'メールとカレンダーの接続を管理・同期して、整理された状態を保ちます。',
    'actions' => [
        'connect_gmail' => 'Google を接続',
        'connect_azure' => 'Microsoft を接続',
        'manage' => '管理',
        'reconnect' => '再接続',
        'set_default' => '既定に設定',
        'retry_sync' => '同期を再試行',
        'disconnect' => 'メールボックスの接続を解除',
        'sync_calendar' => [
            'enable_label' => 'カレンダーを同期',
            'disable_label' => 'カレンダーの同期を無効にする',
            'enable_heading' => 'カレンダー同期を有効にする',
            'disable_heading' => 'カレンダー同期を無効にする',
            'disable_description' => 'このメールボックスのカレンダーイベントの同期を停止します。',
            'enable_description' => 'カレンダーへのアクセスを許可するため、:providerに移動します。',
            'fallback_provider' => 'プロバイダー',
        ],
        'sync_calendar_now' => '今すぐ同期',
        'reimport_history' => [
            'label' => '履歴を再インポート',
            'heading' => 'メールボックスの履歴を再インポートしますか？',
            'description' => 'すでに同期されたメールとイベントは Relaticle に残ります。現在のワークスペースのレコード作成設定に従って、不足している人物と会社を作成し、まだ保存されていないメッセージをインポートします。大きなメールボックスでは時間がかかる場合があります。',
        ],
        'retry_failed_import' => [
            'label' => '再試行',
        ],
    ],
    'settings' => [
        'sync_inbox' => [
            'label' => '受信トレイを同期',
            'helper_text' => '受信したメールを Relaticle に取り込みます。',
        ],
        'sync_sent' => [
            'label' => '送信済みを同期',
            'helper_text' => 'このメールボックスから送信したメールを Relaticle に取り込みます。',
        ],
        'hourly_send_limit' => [
            'label' => '1 時間あたりの送信上限',
            'placeholder' => '既定：:default',
            'helper_text' => '空欄にすると、ワークスペースの既定値が使われます。',
        ],
        'daily_send_limit' => [
            'label' => '1 日あたりの送信上限',
            'placeholder' => '既定：:default',
            'helper_text' => '空欄にすると、ワークスペースの既定値が使われます。',
        ],
        'modal_heading' => 'メールボックスの設定',
        'submit_label' => '保存',
    ],
    'notifications' => [
        'connected' => [
            'title' => 'メールボックスを接続しました',
            'body' => 'インポートの進行に合わせて、メールとミーティングが表示されます。',
        ],
        'cancelled' => [
            'title' => '何も接続されませんでした。メールボックスはいつでも接続できます。',
        ],
        'limit_reached' => [
            'title' => '{1}メールボックスの上限に達しました。このワークスペースで接続できるのは 1 件です。さらに接続するにはアップグレードしてください。|[2,*]メールボックスの上限に達しました。このワークスペースで接続できるのは:count件です。さらに接続するにはアップグレードしてください。',
            'trial' => '無料の試用期間のメールボックス上限に達しました。さらに同期するには今すぐアップグレードしてください。',
            'upgrade' => 'アップグレード',
        ],
        'calendar_sync_queued' => [
            'title' => 'カレンダーの同期を開始しました',
            'body' => '同期が完了すると、このページのミーティングが更新されます。',
        ],
        'disconnected' => [
            'title' => 'メールボックスの接続を解除しました',
            'body' => 'メールボックスと署名を削除しました。',
        ],
        'default_set' => [
            'title' => '既定のメールボックスを更新しました',
            'body' => ':emailが既定の送信用メールボックスになりました。',
        ],
        'reimport_queued' => [
            'title' => '履歴のインポートを受け付けました',
            'body' => 'インポートの進行に合わせて、人物と会社が表示されます。Relaticle はそのままお使いいただけます。',
        ],
        'sync_retry_queued' => [
            'title' => '同期の再試行を受け付けました',
            'body' => '保存できなかった分を取得しています。完了するとこのページが更新されます。',
        ],
        'retry_failed_import_queued' => [
            'title' => '再試行を受け付けました',
            'body' => 'インポートできなかったメッセージを再試行しています。完了するとこのページが更新されます。',
        ],
        'retry_failed_import_unavailable' => [
            'title' => '再試行できません',
            'body' => 'このインポートで再試行できる失敗したインポートはありません。',
        ],
    ],
    'default_badge' => '既定',
    'synced_at' => ':timeに同期',
    'in_sync' => '同期済み',
    'sync_error' => [
        'badge' => '同期の問題',
        'heading' => '一部の項目を同期できませんでした',
        'reasons' => [
            'google_mail_disabled' => 'この Google Workspace では Gmail が有効になっていません。Google の管理者に有効にしてもらってから、再接続してください。',
            'microsoft_mailbox_not_enabled' => 'この Microsoft ID には、Relaticle が読み取れるメールボックスがありません。代わりに、Outlook のメールボックスを持つ ID を接続してください。',
        ],
    ],
    'importing' => '同期中',
    'importing_percent' => ':percent%',
    'importing_count' => '{1}:count件のメール|[2,*]:count件のメール',
    'statuses' => [
        'active' => '有効',
        'error' => '同期の問題',
        'disconnected' => '接続解除',
        'reauth_required' => '再接続が必要',
    ],
    'history_import' => [
        'processed' => ':total件中:processed件を処理済み',
        'successful_jobs' => ':count件を正常にインポート',
    ],
    'history_import_failure' => [
        'max_attempts' => 'このメッセージは何度か試しても保存できませんでした。上の「再試行」を使ってください。それでも失敗する場合は、数分待ってからもう一度お試しください。',
    ],
    'capabilities' => [
        'email' => 'メール',
        'calendar' => 'カレンダー',
    ],
    'not_connected' => [
        'inbox' => [
            'heading' => 'Relaticle でメールを送信',
            'description' => 'メールボックスを接続すると、Relaticle から離れずに読んだり返信したりできます。一括送信、テンプレート、添付ファイルも使えます。',
        ],
        'record' => [
            'heading' => 'メールをレコードに残す',
            'description' => 'メールボックスを接続すると、このレコードとのやり取りをすべて確認し、ワンクリックで返信できます。',
        ],
        'meetings' => [
            'heading' => 'Relaticle でミーティングを確認',
            'description' => '接続すると、ミーティングを CRM のレコードと並べて管理できます。',
        ],
    ],
];
