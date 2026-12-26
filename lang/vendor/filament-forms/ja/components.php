<?php

declare(strict_types=1);

return [
    'builder' => [
        'reordering' => [
            'item' => 'ブロック',
            'moved' => ':labelを:count件中:position番目に移動しました',
            'position' => ':label、:count件中:position番目',
        ],
    ],
    'file_upload' => [
        'placeholder' => 'アップロードされたファイルはありません',
    ],
    'key_value' => [
        'actions' => [
            'move_down' => [
                'label' => '下へ移動',
            ],
            'move_up' => [
                'label' => '上へ移動',
            ],
        ],
        'reordering' => [
            'moved' => ':labelを:count件中:position番目に移動しました',
            'position' => ':label、:count件中:position番目',
            'row' => '行',
        ],
    ],
    'repeater' => [
        'reordering' => [
            'item' => 'アイテム',
            'moved' => ':labelを:count件中:position番目に移動しました',
            'position' => ':label、:count件中:position番目',
        ],
    ],
    'select' => [
        'error_message' => 'オプションを読み込めませんでした。もう一度お試しください。',
        'required_description' => 'オプションを選択してください。',
    ],
];
