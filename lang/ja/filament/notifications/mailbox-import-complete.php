<?php

declare(strict_types=1);

return [
    'title' => 'インポートが完了しました',
    'title_with_issues' => 'インポートが問題を含んだまま終了しました',
    'body' => 'インポートが完了しました：:imported。',
    'body_with_issues' => 'インポートが問題を含んだまま終了しました：:imported。:failures',
    'imported_emails' => '{0}:count件のメール|{1}:count件のメール|[2,*]:count件のメール',
    'imported_calendar_events' => '{0}:count件のカレンダーイベント|{1}:count件のカレンダーイベント|[2,*]:count件のカレンダーイベント',
    'imported_with_calendar' => ':emailsと:events',
    'imported_without_calendar' => ':emails',
    'failed_messages' => '{1}:count件のメッセージをインポートできませんでした|[2,*]:count件のメッセージをインポートできませんでした',
    'failed_calendar_events' => '{1}:count件のカレンダーイベントをインポートできませんでした|[2,*]:count件のカレンダーイベントをインポートできませんでした',
    'calendar_did_not_finish' => 'カレンダーのインポートが完了しませんでした。',
    'email_history_did_not_finish' => '古いメールをインポートできませんでした。',
    'retry_success' => [
        'title' => 'インポートの再試行が完了しました',
        'body' => ':emailから以前取り込めなかったメッセージをインポートしました。現在、Relaticle には:importedがあります。',
    ],
    'actions' => [
        'retry' => '再試行',
        'open_inbox' => '受信トレイを開く',
    ],
    'retry' => [
        'queued' => [
            'title' => '再試行を受け付けました',
            'body' => 'インポートできなかった分を再試行しています。完了したらお知らせします。',
        ],
        'unavailable' => [
            'title' => '再試行できません',
            'body' => 'このインポートで再試行できる失敗したインポートはありません。',
        ],
    ],
    'mail' => [
        'subject' => 'メールボックスのインポートが完了しました',
        'subject_with_issues' => 'メールボックスのインポートが問題を含んだまま終了しました',
        'retry_subject' => 'メールボックスのインポートの再試行に成功しました',
        'greeting' => 'こんにちは、:nameさん',
        'line' => 'インポートが完了しました：:emailから:importedをインポートしました。新着メールは引き続き自動で同期されます。',
        'line_with_issues' => 'インポートが問題を含んだまま終了しました：:emailから:importedをインポートしました。:failures',
        'retry_line' => ':emailで欠けていたメッセージをインポートしました。現在、Relaticle には:importedがあります。',
    ],
];
