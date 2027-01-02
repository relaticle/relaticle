<?php

declare(strict_types=1);

return [
    'title' => 'ワークスペースのプライバシー',
    'navigation_label' => 'ワークスペースのプライバシー',
    'tabs' => [
        'aria' => 'ワークスペースのメール設定',
        'visibility' => 'メールの公開範囲',
        'record_creation' => 'レコードの作成',
    ],
    'actions' => [
        'save' => '保存',
    ],
    'visibility' => [
        'invalid_domain' => '「:domain」はドメインではありません。acme.com のように入力してください。',
        'heading' => 'メールの公開範囲',
        'description' => '特定の相手が関係するメールとカレンダーイベントを、Relaticle のあらゆる場所で非表示にします。',
        'add' => '相手を追加',
        'edit_enforcement' => '適用レベルを変更',
        'search_placeholder' => 'アドレスまたはドメインを検索',
        'empty_heading' => '追加した相手はまだいません',
        'empty_hint' => '上のシステム既定は常に適用されます。さらに範囲を広げたいときは、カスタムのアドレスやドメインを追加してください。',
        'emails_label' => 'メールアドレス',
        'emails_placeholder' => '例：legal@acme.com',
        'emails_after_label' => '各アドレスを追加するには Enter キーを押してください。',
        'domains_label' => 'ドメイン',
        'domains_placeholder' => '例：acme.com',
        'domains_after_label' => '各ドメインを追加するには Enter キーを押してください。',
        'include_subdomains_label' => 'サブドメインを含める',
        'include_subdomains_hint' => 'example.com を追加したとき、user@mail.example.com のようなアドレスからのメールも非表示にします。',
        'include_subdomains_short' => 'サブドメインを含める',
        'enforcement' => [
            'protected' => [
                'label' => '保護',
                'description' => 'メールまたはイベントのすべての相手が保護またはブロックされている場合にのみ、非表示になります。',
            ],
            'blocked' => [
                'label' => 'ブロック',
                'description' => 'この相手がメールまたはイベントに含まれる場合は、常に非表示になります。',
            ],
        ],
        'notifications' => [
            'added' => 'メールの公開範囲を更新しました。',
            'updated' => '適用レベルを更新しました。',
            'deleted' => '公開範囲の項目を削除しました。',
        ],
        'table' => [
            'address' => 'メール / ドメイン',
            'subdomains' => 'サブドメイン',
            'enforcement' => '適用レベル',
            'updated' => '最終更新',
            'added_by' => '追加者',
            'actions' => '操作',
            'members_row' => 'ワークスペースのメンバーのメールアドレス',
            'system_default' => 'システム既定',
            'unknown_user' => '不明',
        ],
    ],
    'blocklist' => [
        'heading' => 'ワークスペースのブロックリスト',
        'description' => 'これらのアドレスとドメインからのメールは、このワークスペースで接続されているすべてのメールボックスで非表示になります。',
        'add' => 'ブロックリストに追加',
        'empty_heading' => 'アドレスやドメインはまだありません',
        'empty_description' => 'ブロックリストに登録したドメインやアドレスからのメールは、このワークスペースのどのメールボックスでも Relaticle に表示されません。',
        'emails_label' => 'ブロックするアドレス',
        'emails_placeholder' => 'noisy@example.com',
        'emails_after_label' => '各アドレスを追加するには Enter キーを押してください。',
        'domains_label' => 'ブロックするドメイン',
        'domains_placeholder' => 'example.com',
        'domains_after_label' => '各ドメインを追加するには Enter キーを押してください。',
        'notifications' => [
            'added' => 'ブロックリストを更新しました。',
            'deleted' => 'ブロックリストの項目を削除しました。',
        ],
        'table' => [
            'address' => 'メール / ドメイン',
            'type' => '種類',
            'added_by' => '追加者',
            'actions' => '操作',
            'unknown_user' => '不明',
        ],
    ],
    'record_creation' => [
        'heading' => 'レコードの自動作成',
        'description' => 'ワークスペース内で接続されているすべてのメールボックスとカレンダーに適用されます。ワークスペースのメンバーのメールドメインに属するアドレスでは、レコードは作成されません。この設定を変更しても、新しく同期されるメールとイベントにのみ影響します。',
        'recommended' => 'おすすめ',
        'modes' => [
            'all' => [
                'label' => 'すべての相手',
                'description' => 'ワークスペースのメンバーのメールやカレンダーイベントに登場するすべての相手について、レコードが作成されます。',
            ],
            'selective' => [
                'label' => '相手を絞ってレコードを作成',
                'description' => 'ワークスペースのメンバーからメールを受け取った相手、またはメンバーのカレンダーイベントに登場する相手についてのみ、レコードが作成されます。',
            ],
            'none' => [
                'label' => '作成しない',
                'description' => 'レコードは自動では作成されません。メールとカレンダーイベントは、手動で作成したレコードには引き続き紐づきます。',
            ],
        ],
        'companies' => [
            'label' => '会社レコードを自動で作成',
            'description' => '有効にすると、人物のメールドメインから会社が作成されます。上の相手の設定に従います。レコードの作成が「作成しない」の場合は使用できません。',
        ],
    ],
    'tiers' => [
        'private' => [
            'label' => '非公開',
            'description' => '何も共有されません。これらのメールを見られるのは自分だけです。',
        ],
        'metadata_only' => [
            'label' => '参加者のみ',
            'description' => 'ワークスペースには参加者とタイムスタンプが表示されます。件名とメッセージは非公開のままです。',
        ],
        'subject' => [
            'label' => '件名と参加者',
            'description' => 'ワークスペースには件名、参加者、タイムスタンプが表示されます。メッセージは非公開のままです。',
        ],
        'full' => [
            'label' => 'フルアクセス',
            'description' => 'ワークスペースには本文、件名、添付ファイルが表示されます。',
        ],
    ],
    'notifications' => [
        'saved' => 'プライバシー設定を保存しました。',
    ],
];
