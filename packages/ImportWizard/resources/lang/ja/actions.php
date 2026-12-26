<?php

declare(strict_types=1);

return [
    'start_over' => [
        'label' => '最初からやり直す',
        'heading' => '新しいインポートを開始しますか？',
        'description' => '新しいインポートを開始しますか？ 現在の進捗は失われます。',
    ],
    'cancel' => 'キャンセル',
    'continue' => [
        'label' => '続ける',
        'heading' => '重複レコードの作成を避ける',
        'submit' => 'マッピングせずに続ける',
        'back' => '戻る',
        'or' => ' または ',
        'warning' => "重複レコードの作成を避けるため、各レコードを一意に識別できる列を必ずマッピングしてください。\n\n:entityの場合は、:fields列をマッピングしてください。",
    ],
    'start_import' => [
        'heading' => 'インポートを開始',
        'description' => 'このインポートの実行を開始しますか？',
        'submit' => 'インポートを開始',
    ],
    'download_failed_rows' => '失敗した行をダウンロード',
];
