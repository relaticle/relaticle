<?php

declare(strict_types=1);

return [
    // Lowercase singular/plural so Filament's "New :label" button reads naturally.
    'label' => 'タスク',
    'plural_label' => 'タスク',
    'navigation_label' => 'タスク',

    'fields' => [
        'title' => [
            'label' => 'タイトル',
        ],
        'assignees' => [
            'label' => '担当者',
            'placeholder' => 'メンバーを割り当て',
        ],
        'companies' => [
            'label' => '会社',
        ],
        'people' => [
            'label' => '人物',
        ],
        'opportunities' => [
            'label' => '商談',
        ],
        'creator' => [
            'label' => '作成者',
        ],
        'created_at' => [
            'label' => '作成日時',
        ],
        'updated_at' => [
            'label' => '更新日時',
        ],
        'deleted_at' => [
            'label' => '削除日時',
        ],
    ],

    'actions' => [
        'copy_url' => 'タスクの URL をコピー',
        'copy_id' => 'タスク ID をコピー',
    ],

    'empty_state' => [
        'description' => '追加したタスクがここに表示されます。',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'タスクをインポート',
                ],
                'import_export' => [
                    'label' => 'インポート / エクスポート',
                ],
                'export' => [
                    'label' => 'タスクをエクスポート',
                    'heading' => 'タスクのエクスポート',
                ],
            ],
        ],
    ],
];
