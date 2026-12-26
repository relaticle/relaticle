<?php

declare(strict_types=1);

return [
    // Lowercase singular/plural so Filament's "New :label" button reads naturally.
    'label' => '人物',
    'plural_label' => '人物',
    'navigation_label' => '人物',

    'fields' => [
        'name' => [
            'label' => '人物',
        ],
        'company' => [
            'label' => '会社',
        ],
        'company_id' => [
            'label' => '会社',
        ],
        'account_owner_id' => [
            'label' => '担当オーナー',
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

    'empty_state' => [
        'description' => '追加またはインポートした人物がここに表示されます。',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => '人物をインポート',
                ],
                'import_export' => [
                    'label' => 'インポート / エクスポート',
                ],
                'export' => [
                    'label' => '人物をエクスポート',
                    'heading' => '人物をエクスポート',
                ],
                'create_company' => [
                    'label' => '会社を作成',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'company' => [
                        'label' => '会社',
                    ],
                ],
            ],
        ],
    ],
];
