<?php

declare(strict_types=1);

return [
    'fields' => [
        'name' => [
            'label' => 'テンプレート名',
        ],
        'subject' => [
            'label' => '件名',
        ],
        'body_html' => [
            'label' => '本文',
        ],
        'is_shared' => [
            'label' => 'ワークスペースと共有',
            'helper_text' => 'ワークスペースの全員がこのテンプレートを使用できます。',
        ],
    ],

    'columns' => [
        'subject' => [
            'placeholder' => '-',
        ],
        'is_shared' => [
            'label' => '共有',
        ],
        'creator' => [
            'label' => '作成者',
            'placeholder' => '-',
        ],
        'created_at' => [
            'label' => '作成日',
        ],
    ],

    'empty' => [
        'heading' => 'テンプレートはありません',
        'description' => 'よく送るメッセージを保存して、再利用できます。',
    ],

    'actions' => [
        'create' => [
            'label' => '新しいテンプレート',
        ],
        'edit' => [
            'label' => 'テンプレートを編集',
        ],
        'delete' => [
            'label' => '削除',
        ],
    ],
];
