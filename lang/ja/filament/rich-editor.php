<?php

declare(strict_types=1);

return [
    // `:key` is replaced with the trigger character, rendered as a key cap.
    'placeholder' => ':keyを入力すると、見出し、リスト、画像を挿入できます',

    'limit_reached' => 'この項目は上限に達しました。内容を削除してから続けて入力してください。',

    'checklist' => [
        'item' => 'チェックリスト項目：:item',
        'empty_item' => '空のチェックリスト項目',
    ],

    'selection_toolbar' => [
        'text_style' => 'テキストスタイル',
    ],

    'slash_menu' => [
        'no_results' => '「:query」に一致するブロックはありません',

        'groups' => [
            'text' => 'テキスト',
            'lists' => 'リスト',
            'insert' => '挿入',
        ],

        'items' => [
            'h1' => [
                'label' => '見出し 1',
                'description' => '大きなセクション見出し',
            ],
            'h2' => [
                'label' => '見出し 2',
                'description' => '中くらいのセクション見出し',
            ],
            'h3' => [
                'label' => '見出し 3',
                'description' => '小さなセクション見出し',
            ],
            'paragraph' => [
                'label' => '本文',
                'description' => 'そのままテキストを入力して始めます',
            ],
            'bulletList' => [
                'label' => '箇条書きリスト',
                'description' => 'シンプルな箇条書きリストを作成します',
            ],
            'orderedList' => [
                'label' => '番号付きリスト',
                'description' => '番号付きのリストを作成します',
            ],
            'taskList' => [
                'label' => 'チェックリスト',
                'description' => 'チェックボックスで手順を管理します',
            ],
            'blockquote' => [
                'label' => '引用',
                'description' => '文章を目立たせます',
            ],
            'codeBlock' => [
                'label' => 'コード',
                'description' => 'コードの断片を記録します',
            ],
            'table' => [
                'label' => 'テーブル',
                'description' => 'データを行にまとめて表示します',
            ],
            'details' => [
                'label' => 'トグル',
                'description' => '詳細を概要の下に隠します',
            ],
            'horizontalRule' => [
                'label' => '区切り線',
                'description' => '線でセクションを区切ります',
            ],
            'attachFiles' => [
                'label' => '画像',
                'description' => '画像をアップロードします',
            ],
        ],
    ],
];
