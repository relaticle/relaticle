<?php

declare(strict_types=1);

return [
    'create_workspace' => [
        'label' => 'ワークスペースを作成',
        'steps' => [
            'workspace' => 'ワークスペース',
            'attribution' => '流入経路',
        ],
        'actions' => [
            'continue' => '続ける',
            'get_started' => '始める',
            'cancel' => 'キャンセル',
            'back' => '戻る',
        ],

        'headings' => [
            'workspace' => 'ワークスペースを作成しましょう',
            'attribution' => 'Relaticle をどこで知りましたか？',
            'attribution_description' => 'Relaticle を知ったきっかけを下から選んでください。この手順は任意です。',
            'use_case' => 'ワークスペースのカスタマイズにご協力ください',
            'use_case_description' => 'Relaticle は、どんなに複雑でも、必要なとおりの CRM を自分で作れるようにするためのものです。',
            'use_case_hint' => 'ご利用の目的を教えてください。それに合ったパイプラインのテンプレートを用意します。',
        ],
        'form' => [
            'your_name' => [
                'label' => 'お名前',
                'placeholder' => 'Jane Doe',
            ],
            'company_logo' => [
                'label' => '会社のロゴ',
            ],
            'workspace_name' => [
                'label' => '会社名',
                'placeholder' => '会社名を入力',
            ],
            'workspace_handle' => [
                'label' => 'ワークスペースのハンドル',
                'placeholder' => 'my-workspace',
                'helper_text' => '使用できるのは、小文字の英字、数字、ハイフンだけです。',
            ],
            'use_case_label' => 'Relaticle を何に使いますか？',
            'use_case_validation_attribute' => 'ユースケース',
            'use_case_context_label' => '当てはまるものを選んでください。',
            'use_case_context_validation_attribute' => 'ユースケースの詳細',
            'other_use_case_label' => '何を管理しますか？',
            'other_use_case_placeholder' => '候補者、寄付者、卸売バイヤー',
            'other_use_case_validation_attribute' => '管理するもの',
            'referral_detail_label' => 'どのアシスタントですか？',
            'referral_prompt_label' => '何と質問しましたか？',
            'referral_prompt_placeholder' => '少人数の営業組織向けのオープンソース CRM',
            'referral_prompt_validation_attribute' => '質問した内容',
        ],
        'notifications' => [
            'workspace_created' => [
                'title' => 'ワークスペースを作成しました',
                'body' => 'ワークスペース「:name」の準備ができました。',
            ],
            'workspace_limit_reached' => [
                'title' => 'ワークスペースの上限に達しました',
                'body' => '所有できるワークスペースの上限にすでに達しています。1 つ削除するか、既存のワークスペースへの招待を依頼してください。',
            ],
        ],
        'preview' => [
            'company_placeholder' => 'あなたの会社',
        ],
        'validation' => [
            'context_required' => '選択したユースケースに合うオプションを 1 つ以上選んでください。',
            'context_invalid' => '選択したオプションの 1 つが、選択したユースケースに属していません。',
            'referral_detail_invalid' => '選択したアシスタントは、選択した流入元に属していません。',
        ],
    ],
    'setup_workspace' => [
        'title' => 'ワークスペースをセットアップ',
        'email' => [
            'heading' => 'いつもメールをやり取りしている人から始めましょう',
            'description' => 'メールボックスを接続すると、セットアップを終える間に Relaticle が CRM を作ります。',
            'google' => 'Google で続ける',
            'microsoft' => 'Microsoft で続ける',
            'privacy' => 'メールを読めるのはあなただけです。ほかのメンバーに何を見せるかは、次に選べます。',
            'benefit_records' => 'メールをやり取りする人物と会社を自動で追加',
            'benefit_timeline' => 'メールとミーティングを適切なレコードに表示',
            'benefit_send' => '自分のアドレスで Relaticle から送信',
            'skip' => '人物と会社は自分で追加します',
            'skip_confirm' => [
                'heading' => 'メールボックスなしで続けますか？',
                'description' => 'メールボックスを接続すると、この作業を代わりに行います。',
                'submit' => 'はい、続けます',
            ],
        ],
        'sharing' => [
            'heading' => 'メンバーに見せる範囲を選択',
            'syncing' => 'メールボックスを同期しています。',
            'description' => 'メールを読めるのはあなただけです。ほかのメンバーにどう表示するかを選んでください。',
            'connected' => '接続済み',
            'footer' => 'これは設定からいつでも変更できます。',
        ],
        'invite' => [
            'heading' => 'メンバーを招待',
            'description' => '一緒に働く人を追加してください。参加用のリンクが記載されたメールが届きます。',
            'emails_label' => 'メールアドレス',
            'emails_placeholder' => 'maya@acme.com, leo@acme.com',
            'helper' => '複数をまとめて貼り付けられます。全員に同じ役割が付与されます。',
            'invalid_emails' => '次のアドレスを確認してください：:emails',
            'send_and_start' => '招待を送信して始める',
            'not_sent' => [
                'title' => '一部の招待を送信できませんでした',
                'body' => 'ワークスペースの準備ができました。設定の「メンバー」を確認し、足りない人を招待してください。',
            ],
        ],
        'preview' => [
            'people' => '人物',
            'person' => '人物',
            'company' => '会社',
            'from_mailbox' => 'メールボックスから',
            'found' => '{0}メールボックスを読み取り中|{1}:count人が見つかりました|[2,*]:count人が見つかりました',
        ],
    ],
];
