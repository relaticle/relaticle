<?php

declare(strict_types=1);

return [
    'finished' => [
        'title' => [
            'completed' => ':entityのインポートが完了しました',
            'completed_with_failures' => ':entityのインポートが失敗した行を含めて完了しました',
            'failed' => ':entityのインポートが失敗しました',
        ],
        'counts' => [
            'created' => ':count件作成',
            'updated' => ':count件更新',
            'skipped' => ':count件スキップ',
            'failed' => ':count件失敗',
        ],
        'actions' => [
            'view' => 'インポートを表示',
            'download' => '失敗した行をダウンロード',
        ],
    ],
];
