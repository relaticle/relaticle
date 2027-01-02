<?php

declare(strict_types=1);

return [
    // Lowercase singular/plural so Filament's "New :label" button reads naturally.
    'label' => 'メモ',
    'plural_label' => 'メモ',
    'navigation_label' => 'メモ',

    'fields' => [
        'title' => [
            'label' => 'タイトル',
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

    'filters' => [
        'creation_source' => [
            'label' => '作成元',
        ],
    ],

    'created_periods' => [
        'today' => '今日作成',
        'this_week' => '今週作成',
        'this_month' => '今月作成',
        'this_year' => '今年作成',
        'earlier' => 'それ以前に作成',
    ],

    'cards' => [
        'untitled' => '無題のメモ',
        'no_content' => 'このメモには内容がありません。',
        'today' => '今日',
        'yesterday' => '昨日',
        'deleted' => '削除済み',
    ],

    'empty_state' => [
        'description' => '追加したメモがここに表示されます。',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => 'メモをインポート',
                ],
                'import_export' => [
                    'label' => 'インポート / エクスポート',
                ],
                'export' => [
                    'label' => 'メモをエクスポート',
                    'heading' => 'メモをエクスポート',
                ],
            ],
        ],
    ],
];
