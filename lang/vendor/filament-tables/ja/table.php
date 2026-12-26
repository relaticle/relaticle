<?php

declare(strict_types=1);

return [
    'actions' => [
        'move_record_down' => [
            'label' => ':labelを下へ移動',
        ],
        'move_record_up' => [
            'label' => ':labelを上へ移動',
        ],
    ],
    'column_manager' => [
        'actions' => [
            'move_down' => [
                'label' => ':columnを下へ移動',
            ],
            'move_up' => [
                'label' => ':columnを上へ移動',
            ],
        ],
        'position' => ':count件中:position番目の位置です。',
        'position_in_group' => ':group内の:count件中:position番目の位置です。',
        'reordered' => ':columnを:count件中:position番目に移動しました。',
        'reordered_deferred' => ':columnを:count件中:position番目に移動しました。変更を保存するには列を適用してください。',
        'reordered_in_group' => ':columnを:group内の:count件中:position番目に移動しました。',
        'reordered_in_group_deferred' => ':columnを:group内の:count件中:position番目に移動しました。変更を保存するには列を適用してください。',
    ],
    'columns' => [
        'editable' => [
            'failure' => '保存を確認できませんでした。ページを更新してから、もう一度お試しください。',
            'saved' => '変更を保存しました。',
            'saving' => '変更を保存しています...',
            'unavailable' => 'この項目は編集できなくなりました。',
        ],
    ],
    'reordering' => [
        'moved' => ':labelを:count件中:position番目に移動しました。',
        'position' => ':label、:count件中:position番目。',
    ],
];
