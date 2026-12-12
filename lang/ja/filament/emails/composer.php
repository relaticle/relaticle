<?php

declare(strict_types=1);

return [
    'title' => '新規メール',
    'title_mass_send' => '新規一括メール',
    'opening' => '作成画面を開いています…',
    'draft' => '下書き',
    'quoted' => [
        'hidden' => '元のメッセージはあなたには共有されていません。',
    ],
    'fields' => [
        'from' => '差出人',
        'to' => '宛先',
        'cc' => 'CC',
        'bcc' => 'BCC',
        'subject' => '件名',
        'message' => 'メッセージ',
        'signature_none' => '署名なし',
        'signature_name' => '署名名',
        'signature_content' => '署名',
        'signature_default' => '既定の署名として使用',
        'template_none' => 'テンプレートはまだありません',
        'subject_placeholder' => '件名を追加',
        'body_placeholder' => 'メッセージを入力…',
        'company_team' => '会社の人物',
        'company_team_people' => '{1}1 人|[2,*]:count人',
    ],
    'toolbar' => [
        'paragraph' => '段落',
        'alignment' => '配置',
        'lists' => 'リスト',
    ],

    'mass_send' => [
        'summary' => '{0}宛先はまだありません|{1}1 件の宛先に送信|[2,*]:count件の宛先それぞれに個別のメールを送信',
        'toggle' => '一括送信',
        'send_button' => 'メールを送信（:count）',
        'add_recipients' => '宛先を追加',
        'outbox_hint' => '配信時刻は送信トレイの状況によって変わります。',
        'view_outbox' => '送信トレイを表示',
        'no_recipients' => '送信する前に宛先を 1 件以上追加してください。',
    ],
    'actions' => [
        'send' => 'メールを送信',
        'attach' => 'ファイルを添付',
        'signature' => '署名',
        'template' => 'テンプレートを使用',
        'create_signature' => '新しい署名',
        'create_template' => 'テンプレートとして保存',
        'variable' => '変数を挿入',
        'remove_recipient' => '削除',
        'download_attachment' => '添付ファイルをダウンロード',
        'remove_attachment' => '添付ファイルを削除',
        'uploading' => 'アップロード中…',
        'expand' => '全画面表示',
        'shrink' => '全画面表示を終了',
        'minimize' => '最小化',
        'restore' => '元のサイズに戻す',
        'close' => '閉じる',
        'discard' => '下書きを破棄',
        'grant_send' => [
            'label' => '権限を付与',
        ],
    ],
    'grant_send' => [
        'heading' => 'Relaticle は:emailからまだ送信できません。',
        'heading_generic' => 'Relaticle はこのメールボックスからまだ送信できません。',
        'description' => '送信権限を付与すると解決します。',
    ],
    'notifications' => [
        'mass_queued' => [
            'title' => '一括メールを送信待ちにしました',
            'body' => '{1}1 件の宛先に送信しています。|[2,*]:count件の宛先に送信しています。',
        ],
        'queued' => ['title' => 'メールを送信待ちにしました'],
        'outbox_full' => ['title' => 'メールを送信待ちにできませんでした'],
        'signature_created' => ['title' => '署名を作成しました'],
        'template_created' => ['title' => 'テンプレートを保存しました'],
        'attachment_too_large' => [
            'title' => '一部のファイルが大きすぎます',
            'body' => '添付されなかったファイル：:files。各ファイルは:max未満、添付ファイルの合計は:total未満にしてください。',
        ],
        'attachment_empty' => [
            'title' => '一部のファイルが空でした',
            'body' => '添付されなかったファイル：:files。空のファイルは送信できません。',
        ],
        'attachment_type_not_allowed' => [
            'title' => '一部のファイルを添付できませんでした',
            'body' => '添付されなかったファイル：:files。PDF、Office または OpenDocument のファイル、CSV、テキスト、カレンダーの招待、画像、zip のいずれかを添付してください。',
        ],
        'attachment_too_large_for_provider' => 'エンコード後、各ファイルは:max未満、添付ファイルの合計は:total未満にしてください。',
        'attachment_unavailable' => [
            'title' => '一部の添付ファイルを含められませんでした',
            'body' => '添付されなかったファイル：:files。まだ必要な場合は、元のメールからダウンロードしてここに追加してください。',
        ],
        'send_attachment_unavailable' => [
            'title' => '一部の添付ファイルを含められませんでした',
            'body' => 'メールは送信されませんでした。次のファイルをダウンロードできませんでした：:files。削除するか、もう一度送信してください。',
        ],
        'draft_account_disconnected' => [
            'title' => '元のメールボックスは接続されていません',
            'body' => 'この下書きを作成したメールボックスは接続されなくなったため、既定のメールボックスに切り替えました。送信前に差出人を確認してください。',
        ],
        'draft_saved' => [
            'title' => '下書きを保存しました',
        ],
    ],
    'validation' => [
        'body_required' => '送信前にメッセージを入力してください。',
    ],
];
