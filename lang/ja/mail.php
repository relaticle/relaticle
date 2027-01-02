<?php

declare(strict_types=1);

return [
    'fallback_link' => 'ボタンが動作しない場合は、このリンクをブラウザーにコピーしてください：',

    'footer' => [
        'settings' => '通知設定',
        'unsubscribe' => '日次ダイジェストの配信を停止',
        'copyright' => '© :year :company',
        'reason' => [
            'owner' => ':workspaceワークスペースのオーナーであるため、このメールをお送りしています。',
            'member' => ':workspaceのメンバーであるため、このメールをお送りしています。',
            'former_member' => ':workspaceのメンバーだったため、このメールをお送りしています。',
            'former_owner' => ':workspaceワークスペースのオーナーだったため、このメールをお送りしています。',
            'digest' => '日次ダイジェストを有効にしているため、このメールをお送りしています。',
            'assignee' => ':workspaceのタスクがあなたに割り当てられたため、このメールをお送りしています。',
            'invitee' => ':emailが:workspaceに招待されたため、このメールをお送りしています。',
            'contact' => 'どなたかがお問い合わせフォームを送信したため、このメールをお送りしています。',
            'account' => ':companyアカウントに対するリクエストがあったため、このメールをお送りしています。',
            'onboarding' => ':companyのワークスペースを作成したため、このメールをお送りしています。',
            'billing_contact' => ':workspaceの請求担当者であるため、このメールをお送りしています。',
        ],
    ],

    'unsubscribe' => [
        'title' => '配信停止',
        'heading' => '日次ダイジェストを停止しますか？',
        'body' => ':emailへの朝のタスクダイジェストは今後届かなくなります。通知設定からいつでも再開できます。',
        'confirm' => '配信を停止',
        'done_heading' => '配信を停止しました',
        'done_body' => ':emailへの日次ダイジェストをオフにしました。',
        'settings' => '通知設定',
    ],

    'trial_ending' => [
        'subject' => 'Pro 試用期間は:dateに終了します',
        'preheader' => ':workspaceはその日に一時停止されます。プランを選択すると継続できます。レコードは安全に保管されます。',
        'preheader_grandfathered' => ':workspaceはその日に Cloud Free プランに戻ります。レコードは安全に保管されます。',
        'heading' => ':workspaceの Pro は:dateに終了します',
        'ends_at' => 'Pro 試用期間は:datetime（:zoneの時刻）に終了します。',
        'pauses' => 'その後、プランを選択するまで:workspaceは一時停止されます。',
        'kept' => 'その後60日間誰もサインインしない場合、ワークスペースとそのレコードを削除します。',
        'keeps' => 'Pro では、すべての AI モデル、毎月:creditsクレジット、より高いレート制限をご利用いただけます。1 つの定額料金でワークスペース全体をカバーします。',
        'grandfathered' => '何もしない場合、:workspaceは特別継続中の Cloud Free プランに戻ります。データはそのまま残ります。',
        'cta' => 'プランを選択',
        'questions' => 'ご不明な点がありましたら、このメールに返信してください。',
    ],

    'trial_usage' => [
        'so_far' => 'これまでの実績は:partsです。',
        'during' => '試用期間中の実績は:partsです。',
        'records' => 'レコード:count件の追加|レコード:count件の追加',
        'questions' => 'Rela への:count件の質問|Rela への:count件の質問',
        'both' => ':recordsと:questions',
    ],

    'pro_ended' => [
        'trial_ended' => [
            'subject' => ':workspaceの Pro 試用期間が終了しました',
            'heading' => ':workspaceの Pro 試用期間が終了しました',
            'preheader' => 'レコードは安全に保管されています。プランを選択するか、試用期間を:days日間延長してください。',
        ],
        'extension_ended' => [
            'subject' => ':workspaceの延長試用期間が終了しました',
            'heading' => ':workspaceの延長試用期間が終了しました',
            'preheader' => 'レコードは安全に保管されています。プランを選択すると、中断したところから再開できます。',
        ],
        'subscription_ended' => [
            'subject' => 'Cloud のサブスクリプションが終了しました',
            'heading' => ':workspaceの Cloud の利用が終了しました',
        ],
        'managed_ended' => [
            'subject' => ':planプランが終了しました',
            'heading' => ':workspaceの:planが終了しました',
            'preheader' => 'レコードは安全に保管されています。:planを再開するにはお問い合わせください。',
            'grandfathered' => ':workspaceは特別継続中の Cloud Free プランに戻りました。データはそのまま残ります。',
            'restore' => ':planを再開するにはお問い合わせください。レコードはそのまま残ります。',
            'cta' => 'お問い合わせ',
            'mailbox_sync_paused' => 'メールとカレンダーの同期も一時停止されており、:planの再開時に再開されます。',
        ],
        'trial_paused' => ':workspaceは一時停止されています。レコードは安全に保管されています。',
        'kept' => '誰もサインインしない場合、:dateに:workspaceを削除します。保持するには、それまでにプランを選択してください。',
        'extend' => 'もっと時間が必要ですか？ 請求ページから[試用期間を:days日間延長](:url)できます。延長は 1 回のみです。',
        'preheader' => 'レコードは安全に保管されています。サブスクリプションに登録すると、ワークスペースを再開できます。',
        'preheader_grandfathered' => 'ワークスペースは Cloud Free プランに戻りました。',
        'paused' => ':workspaceへの Cloud のアクセスは現在一時停止されています。レコードは安全に保管されており、何も削除されていません。',
        'mailbox_sync_paused' => 'メールとカレンダーの同期も一時停止されており、サブスクリプションに登録すると再開されます。',
        'restore' => 'Cloud プランに登録すると、アプリ、REST API、MCP サーバー、AI アシスタントを中断したところからそのままご利用いただけます。',
        'grandfathered' => ':workspaceは特別継続中の Cloud Free プランに戻りました。データはそのまま残り、いつでも再度サブスクリプションに登録できます。',
        'cta' => 'プランを選択',
        'cta_grandfathered' => 'プランを選択',
    ],

    'managed_plan_invoice' => [
        'subject' => 'Relaticle からの:planの請求書',
        'preheader' => ':workspaceの:plan年額請求書をご用意しました',
        'heading' => ':planの請求書をご用意しました',
        'line' => ':workspaceの:plan年額請求書は:amountで、お支払い期限は:dateです。お支払いが完了するとプランが有効になります。',
        'line_without_due' => ':workspaceの:plan年額請求書は:amountです。お支払いが完了するとプランが有効になります。',
        'cta' => '請求書を確認して支払う',
    ],

    'setup_nudge' => [
        'subject' => 'ワークスペースが待っています',
        'preheader' => '次の 1 ステップで:workspaceが使えるようになります：:step',
        'heading' => ':nameさん、:workspaceにご自身のレコードを入れる準備が整いました',
        'step' => '次のステップ：:step。',
        'cta' => ':assistantで続ける',
    ],

    'task_assigned' => [
        'subject' => '新しいタスク：:title',
        'preheader' => ':workspaceであなたに割り当てられました',
        'preheader_without_workspace' => 'タスクがあなたに割り当てられました',
        'heading' => '新しいタスクがあります',
        'workspace_label' => 'ワークスペース',
        'cta' => 'タスクを表示',
    ],

    'task_digest' => [
        'subject_both' => '[:workspace] 期限切れ:overdue件、本日期限:due件、:date',
        'subject_overdue' => '[:workspace] 期限切れのタスク:count件、:date|[:workspace] 期限切れのタスク:count件、:date',
        'subject_due' => '[:workspace] 本日期限のタスク:count件、:date|[:workspace] 本日期限のタスク:count件、:date',
        'preheader_more' => ':tasksほか:count件',
        'heading' => 'おはようございます、:nameさん',
        'summary' => ':workspaceには:tasksがあります。',
        'summary_both' => ':workspaceには:overdueと:dueがあります。',
        'open_hint' => 'タスクを選択すると、:workspaceで開きます。',
        'summary_overdue' => '期限切れのタスク:count件|期限切れのタスク:count件',
        'summary_due' => '本日期限のタスク:count件|本日期限のタスク:count件',
        'overdue' => '期限切れ',
        'due_today' => '本日期限',
        'due_overdue' => ':date（期限切れ）',
        'due_today_chip' => '本日期限',
        'more_records' => '+:count',
        'more_tasks' => 'ほか:count件のタスクを表示|ほか:count件のタスクを表示',
        'cta' => '自分のタスクを開く',
    ],

    'workspace_invitation' => [
        'subject' => ':inviterさんから:workspaceへの招待が届きました',
        'subject_without_inviter' => ':workspaceに招待されました',
        'preheader' => 'Relaticle の:workspaceに:roleとして参加',
        'heading' => ':workspaceに参加',
        'line_with_inviter' => ':inviterさんが、:roleの権限で Relaticle の:workspaceワークスペースにあなたを招待しました。',
        'line' => ':roleの権限で Relaticle の:workspaceワークスペースに招待されました。',
        'expiry' => 'この招待は:expiryに期限が切れます。',
        'ignore' => '心当たりがない場合は、このメールを無視してください。',
        'cta' => '招待を承諾',
    ],

    'workspace_deletion_scheduled' => [
        'subject' => ':workspaceの削除が予約されました',
        'preheader' => ':dateに削除されます。それまでならいつでもキャンセルできます',
        'heading' => ':workspaceは:dateに削除されます',
        'removes' => ':workspace内の人物、会社、タスク、商談、メモ、その他すべてのレコードは、この日を過ぎると削除されます。',
        'cancel' => 'それまでの間は、ワークスペース設定からいつでもキャンセルできます。',
        'cta' => '削除をキャンセル',
    ],

    'workspace_deletion_reminder' => [
        'subject' => ':workspaceはあと:days日で削除されます|:workspaceはあと:days日で削除されます',
        'preheader' => ':dateより前の最後のリマインダー',
        'heading' => ':workspaceの削除まであと:days日|:workspaceの削除まであと:days日',
        'final' => 'これが最後のリマインダーです。:workspace内のすべてが:dateを過ぎると削除されます。',
        'cancel' => 'それまでの間は、ワークスペース設定からいつでもキャンセルできます。',
        'cta' => '削除をキャンセル',
    ],

    'workspace_deletion_cancelled' => [
        'subject' => ':workspaceの削除をキャンセルしました',
        'preheader' => 'データは安全です',
        'heading' => ':workspaceは削除されません',
        'body' => ':workspaceの削除予約をキャンセルしました。何も削除されていません。',
        'cta' => ':workspaceを開く',
    ],

    'workspace_member_removed' => [
        'subject' => ':workspaceから削除されました',
        'preheader' => 'このワークスペースにアクセスできなくなりました',
        'heading' => ':workspaceから削除されました',
        'body' => ':workspaceとそのレコードへのアクセスが終了しました。ほかのワークスペースには影響ありません。',
        'cta' => 'Relaticle を開く',
    ],

    'account_deletion_scheduled' => [
        'subject' => 'アカウントの削除が予約されました',
        'preheader' => ':dateに削除されます。キャンセルするにはサインインしてください',
        'heading' => 'アカウントは:dateに削除されます',
        'removes' => 'プロフィールと、あなたがオーナーのすべてのワークスペースは、この日を過ぎると削除されます。',
        'cancel' => '気が変わりましたか？ それまでにサインインすると、削除はキャンセルされます。',
        'cta' => 'アカウントを残す',
    ],

    'account_deletion_reminder' => [
        'subject' => 'アカウントはあと:days日で削除されます|アカウントはあと:days日で削除されます',
        'preheader' => ':dateより前の最後のリマインダー',
        'heading' => 'アカウントの削除まであと:days日|アカウントの削除まであと:days日',
        'final' => 'これが最後のリマインダーです。アカウントとそのデータは:dateを過ぎると削除されます。',
        'cancel' => 'それまでにサインインすると、削除はキャンセルされます。',
        'cta' => 'アカウントを残す',
    ],

    'account_deletion_cancelled' => [
        'subject' => 'アカウントは削除されません',
        'preheader' => '削除をキャンセルしました。データはそのまま残っています',
        'heading' => 'おかえりなさい、:nameさん',
        'body' => 'アカウントの削除予約をキャンセルしました。何も削除されていません。',
        'cta' => 'Relaticle を開く',
    ],

    'verify_email' => [
        'subject' => 'メールアドレスの確認',
        'preheader' => 'クリック 1 回で新規登録が完了します',
        'heading' => 'メールアドレスを確認してください',
        'body' => 'このアドレスを確認すると、Relaticle アカウントの設定が完了します。このリンクの有効期限は:count分です。',
        'ignore' => '新規登録に心当たりがない場合は、このメールを無視してください。',
        'cta' => 'メールを確認',
    ],

    'verify_email_change' => [
        'subject' => '新しいメールアドレスの確認',
        'preheader' => ':emailを確認して変更を完了してください',
        'heading' => ':emailを確認',
        'body' => ':companyアカウントで:emailを使用するリクエストがありました。確認すると変更が完了します。このリンクの有効期限は:count分です。',
        'ignore' => '心当たりがない場合は、このメールを無視してください。現在のアドレスのまま変わりません。',
        'cta' => '新しいメールアドレスを確認',
    ],

    'email_code' => [
        'expires' => 'このコードの有効期限は:count分です。',
        'browser_hint' => '開始したブラウザーのタブでこのコードを入力してください。',
        'latest_only' => '有効なのは、最後にリクエストしたコードだけです。',
        'unsolicited' => 'リクエストに心当たりがない場合は、このメールを無視してください。',
        'purposes' => [
            'signup' => [
                'subject' => 'Relaticle の新規登録コード',
                'preheader' => 'このコードを使ってアカウントの作成を完了してください',
                'heading' => 'メールアドレスの確認',
                'body' => 'このコードを入力して、Relaticle アカウントの作成を完了してください。',
            ],
            'verify_email' => [
                'subject' => 'Relaticle の確認コード',
                'preheader' => 'このコードを使ってメールアドレスを確認してください',
                'heading' => 'メールアドレスの確認',
                'body' => 'このコードを入力して、Relaticle アカウントのメールアドレスを確認してください。',
            ],
            'sign_in' => [
                'subject' => 'Relaticle のサインインコード',
                'preheader' => 'このコードを使ってサインインしてください',
                'heading' => 'ご本人の確認',
                'body' => 'このコードを入力して、Relaticle アカウントにサインインしてください。',
            ],
            'confirm_identity' => [
                'subject' => 'Relaticle の本人確認コード',
                'preheader' => 'このコードを使って続行してください',
                'heading' => '本人確認',
                'body' => 'このコードを入力して、Relaticle アカウントの操作を続行してください。',
            ],
            'change_email' => [
                'subject' => 'Relaticle のメールアドレス変更コード',
                'preheader' => 'このコードを使って新しいメールアドレスを確認してください',
                'heading' => '新しいメールアドレスの確認',
                'body' => 'このコードを入力して、Relaticle アカウントのメールアドレスの変更を完了してください。',
            ],
            'enable_email_sign_in' => [
                'subject' => 'Relaticle のメールサインインコード',
                'preheader' => 'このコードを使ってメールでのサインインをオンにしてください',
                'heading' => 'メールアドレスの確認',
                'body' => 'このコードを入力して、Relaticle アカウントのメールでのサインインをオンにしてください。',
            ],
        ],
    ],

    'email_change_notice' => [
        'subject' => 'メールアドレスの変更がリクエストされました',
        'preheader' => 'ご本人の操作ですか？ 違う場合はブロックしてください',
        'heading' => 'メールアドレスを:emailに変更するリクエストがありました',
        'body' => 'アカウントにサインインしている誰かが、メールアドレスの変更をリクエストしました。:emailが確認されると、アカウントのメールアドレスになります。',
        'block' => 'ご本人の操作でない場合は、今すぐ変更をブロックし、ほかのセッションからサインアウトしてパスワードを変更してください。',
        'cta' => 'この変更をブロック',
    ],

    'reset_password' => [
        'subject' => 'パスワードのリセット',
        'preheader' => 'このリンクの有効期限は:count分です',
        'heading' => 'パスワードのリセット',
        'body' => 'Relaticle アカウントの新しいパスワードを設定してください。このリンクの有効期限は:count分です。',
        'ignore' => 'リセットに心当たりがない場合は、このメールを無視してください。パスワードは変更されません。',
        'cta' => 'パスワードをリセット',
    ],
];
