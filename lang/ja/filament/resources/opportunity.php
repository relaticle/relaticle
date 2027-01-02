<?php

declare(strict_types=1);

return [
    // Lowercase singular/plural so Filament's "New :label" button reads naturally.
    'label' => '商談',
    'plural_label' => '商談',
    'navigation_label' => '商談',

    'fields' => [
        'name' => [
            'label' => '商談',
            'placeholder' => '商談のタイトルを入力',
        ],
        'company_id' => [
            'label' => '会社',
        ],
        'contact_id' => [
            'label' => '窓口担当者',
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
        'description' => '追加またはインポートした商談がここに表示されます。',
    ],

    'pages' => [
        'list' => [
            'actions' => [
                'import' => [
                    'label' => '商談をインポート',
                ],
                'import_export' => [
                    'label' => 'インポート / エクスポート',
                ],
                'export' => [
                    'label' => '商談をエクスポート',
                    'heading' => '商談をエクスポート',
                ],
            ],
        ],
        'view' => [
            'infolist' => [
                'fields' => [
                    'company' => [
                        'label' => '会社',
                    ],
                    'contact' => [
                        'label' => '窓口担当者',
                    ],
                ],
            ],
        ],
    ],
];
