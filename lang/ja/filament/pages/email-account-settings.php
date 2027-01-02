<?php

declare(strict_types=1);

return [
    'subheading' => 'メールボックスの権限と設定を更新します。',
    'tabs' => [
        'general' => '一般',
        'blocklist' => 'メールボックス専用のブロックリスト',
        'signatures' => '署名',
    ],
    'general' => [
        'sync_heading' => '同期と送信',
    ],
    'sharing' => [
        'label' => 'メールの共有',
        'hint' => 'このメールボックスについて、ワークスペースに見える範囲です。ほかのメールボックスは、それぞれ独自のレベルを保ちます。',
    ],
    'blocklist' => [
        'label' => 'ブロックするアドレスとドメイン',
        'emails_label' => 'ブロックするアドレス',
        'emails_placeholder' => 'noisy@example.com',
        'emails_after_label' => '各アドレスを追加するには Enter キーを押してください。',
        'domains_label' => 'ブロックするドメイン',
        'domains_placeholder' => 'example.com',
        'domains_after_label' => '各ドメインを追加するには Enter キーを押してください。',
        'include_subdomains_label' => 'サブドメインを含める',
        'include_subdomains_hint' => 'example.com をブロックしたとき、user@mail.example.com のようなアドレスからのメールも非表示にします。',
        'include_subdomains_column' => 'サブドメイン',
        'include_subdomains_short' => 'サブドメインを含める',
        'hint' => 'このメールボックスでのみ非表示になります。接続済みのほかのメールボックスには影響しません。',
        'add' => 'ブロックリストに追加',
        'empty_heading' => 'アドレスやドメインはまだありません',
        'empty_description' => 'ブロックリストに登録したドメインやアドレスからのメールは、このメールボックスに表示されません。',
        'notifications' => [
            'added' => 'ブロックリストを更新しました。',
            'deleted' => 'ブロックリストの項目を削除しました。',
        ],
    ],
    'signatures' => [
        'label' => '署名',
        'hint' => 'このメールボックスから作成するときに使用されます。',
        'add' => '署名を追加',
        'empty_heading' => '署名はまだありません',
        'empty_description' => 'このメールボックスから送信するメールに付ける署名を作成します。',
    ],
    'actions' => [
        'save' => '変更を保存',
    ],
    'notifications' => [
        'saved' => 'メールボックスの設定を保存しました。',
    ],
];
