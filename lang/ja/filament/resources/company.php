<?php

declare(strict_types=1);

return [
    // Filament title-cases the singular/plural labels for display contexts
    // (navigation menu, page headings) but injects them raw into the
    // "New :label" create button. Keep lowercase here so the button reads
    // "New company" while titles render as "Company"/"Companies".
    'label' => '会社',
    'plural_label' => '会社',
    'navigation_label' => '会社',

    'fields' => [
        'name' => [
            'label' => '会社',
        ],
        'account_owner' => [
            'label' => '担当オーナー',
        ],
        'account_owner_id' => [
            'label' => '担当オーナー',
        ],
        'created_by' => [
            'label' => '作成者',
        ],
        'creator' => [
            'label' => '作成者',
        ],
        'created_at' => [
            'label' => '作成日',
        ],
        'updated_at' => [
            'label' => '最終更新',
        ],
        'deleted_at' => [
            'label' => '削除日時',
        ],
    ],

    'empty_state' => [
        'description' => '追加またはインポートした会社がここに表示されます。',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => '会社をインポート',
                ],
                'import_export' => [
                    'label' => 'インポート / エクスポート',
                ],
                'export' => [
                    'label' => '会社をエクスポート',
                    'heading' => '会社をエクスポート',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'account_owner' => [
                        'label' => '担当オーナー',
                    ],
                ],
            ],
            'activity_log' => [
                'description' => 'この会社のすべてのアクティビティを週ごとにまとめて表示します。',
            ],
        ],
    ],
];
