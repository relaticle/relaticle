<?php

declare(strict_types=1);

return [
    'activation' => [
        'heading' => 'はじめましょう',
        'progress' => ':completed/:totalステップ完了',
        'dismiss' => '閉じる',
        'collapse' => 'チェックリストを折りたたむ',
        'more_actions' => 'その他の操作',
        'encouragement' => 'さあ、始めましょう！',
        'invite_members' => 'メンバーを招待',
        'sample_data' => 'このワークスペースにはサンプルレコードがあらかじめ登録されています。ご自由に見て回ってください。追加したものはサンプルと並んで表示されます。',
        'remove_sample_data' => 'サンプルデータを削除',
        'remove_sample_data_confirm' => 'サンプルレコードをすべて削除しますか？ご自身のレコードは残ります。',
        'steps' => [
            'first_record' => [
                'label' => '最初の人物を追加',
                'description' => '実在の人物を 1 人登録すれば、あとは自然と進みます',
            ],
            'sync_email' => [
                'label' => 'メールボックスを同期',
                'description' => 'メールボックスを接続して、やり取りやミーティングを CRM に取り込みます',
                'syncing' => 'メールを同期中…',
                'syncing_percent' => 'メールを同期中（:percent%）',
            ],
            'import' => [
                'label' => '既存のレコードをインポート',
                'description' => 'スプレッドシートや以前の CRM から CSV を取り込みます',
            ],
            'invite' => [
                'label' => 'メンバーを 1 人招待',
                'description' => '共有パイプラインは、個人用より強力です',
            ],
            'ask_rela' => [
                'label' => 'パイプラインについて Rela に質問',
                'label_empty' => '始め方を Rela に質問',
                'description' => 'アシスタントがレコードの閲覧、下書き、更新を代行します',
                'prompt' => 'いまのパイプラインには何がありますか？',
                'prompt_empty' => 'このワークスペースをセットアップするには、何を手伝ってもらえますか？',
            ],
        ],
    ],
    'meetings' => [
        'heading' => 'ミーティング',
        'empty' => [
            'title' => 'ミーティングはありません',
            'description' => '別の日付を選んで、先の予定や過去のミーティングを確認できます。',
            'next_with_meetings' => '次にミーティングがある日',
        ],
        'disconnected' => [
            'title' => 'ミーティングを商談につなげましょう',
            'description' => 'カレンダーを同期すると、ミーティングの情報がすぐに表示されます',
        ],
        'date' => [
            'today' => '今日、',
            'tomorrow' => '明日、',
            'yesterday' => '昨日、',
            'other' => ':weekday、',
        ],
        'previous_day' => '前の日',
        'next_day' => '次の日',
        'pick_date' => '日付を変更（現在：:date）',
        'more_actions' => 'ミーティングのその他の操作',
        'go_to_today' => '今日に移動',
        'calendar_settings' => 'カレンダー設定',
        'open' => 'ミーティングを開く',
        'open_named' => ':titleを開く',
        'expand_participants' => ':titleの参加者を表示',
        'collapse_participants' => ':titleの参加者を非表示',
        'all_day' => '終日',
        'more_participants' => '+:count',
        'happening_now' => '開催中',
        'time_range' => ':start〜:end',
        'load_more' => 'さらに読み込む',
        'syncing' => [
            'title' => '同期中',
            'title_with_percent' => '同期中（:percent%）',
            'description_initial' => 'メールとカレンダーイベントを処理しています…',
            'description_update' => '新着メールとカレンダーの更新を確認しています…',
            'emails_processed' => '{1}:count件のメールを同期しました|[2,*]:count件のメールを同期しました',
            'meetings_processed' => '{1}:count件のミーティングを同期しました|[2,*]:count件のミーティングを同期しました',
            'emails_updated' => '{1}:count件の新着メール|[2,*]:count件の新着メール',
            'meetings_updated' => '{1}:count件のミーティングを更新しました|[2,*]:count件のミーティングを更新しました',
        ],
    ],
    'tasks' => [
        'heading' => 'タスク',
        'view_all' => 'すべて表示',
        'create_action_label' => '新しいタスク',
        'complete' => '完了にする',
        'empty' => [
            'title' => '仕事を着実に進めましょう',
            'description' => '自分やメンバーのタスクを作成して、次のステップを管理します',
        ],
    ],
];
