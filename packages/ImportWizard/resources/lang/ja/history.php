<?php

declare(strict_types=1);

return [
    'columns' => [
        'type' => '種類',
        'file' => 'ファイル',
        'total' => '合計',
        'created' => '作成',
        'updated' => '更新',
        'skipped' => 'スキップ',
        'failed' => '失敗',
        'user' => '実行者',
        'date' => '日付',
    ],
    'actions' => [
        'failed_rows' => '失敗した行',
        'mark_failed' => '失敗としてマーク',
        'mark_failed_description' => 'このインポートは応答しなくなりました。失敗としてマークすると、同じファイルから新しいインポートを始められます。',
    ],
    'title' => 'インポート履歴',
];
