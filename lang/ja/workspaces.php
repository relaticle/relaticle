<?php

declare(strict_types=1);

return [
    'form' => [
        'workspace_name' => [
            'label' => 'ワークスペース名',
        ],
        'workspace_slug' => [
            'label' => 'ワークスペースのスラッグ',
            'helper_text' => '使用できるのは小文字の英字、数字、ハイフンのみです。',
        ],
        'emails' => [
            'label' => 'メールアドレス',
            'placeholder' => 'name@company.com, teammate@company.com',
            'helper' => '複数のアドレスは、カンマ、スペース、または改行で区切ってください。',
        ],
        'invite_as' => [
            'label' => '招待するロール',
        ],
        'role' => [
            'label' => 'ロール',
        ],
        'workspace_logo' => [
            'label' => 'ワークスペースのロゴ',
        ],
        'web_search' => [
            'label' => ':assistantに Web を検索させる',
            'helper_text' => '検索クエリは AI プロバイダーの Web 検索に送信されます。',
            'unavailable' => 'このインストールには Web を検索できるモデルがありません。',
        ],
    ],

    'sections' => [
        'update_workspace_name' => [
            'title' => 'ワークスペース名',
            'description' => 'ワークスペースの名前とオーナー情報です。',
            'read_only' => '名前と URL を変更できるのはワークスペースのオーナーだけです。',
        ],
        'update_workspace_logo' => [
            'title' => 'ワークスペースのロゴ',
            'description' => 'ロゴは、ワークスペースの切り替え、招待メール、招待ページに表示されます。',
            'read_only' => 'ロゴを変更できるのはワークスペースのオーナーだけです。',
        ],
        'assistant' => [
            'description' => '内蔵 AI アシスタントの:assistantが、このワークスペースのメンバーのために行える操作を選択します。',
        ],
        'invite_people' => [
            'description' => 'それぞれの人に、:workspaceに参加するためのリンクを記載したメールが届きます。',
        ],
        'add_workspace_member' => [
            'title' => 'メンバーを招待',
            'description' => 'メールでメンバーを招待します。招待はそれぞれの人に個別に届きます。',
        ],
        'workspace_members' => [
            'title' => 'メンバー',
            'description' => 'このワークスペースにアクセスできるすべての人です。まだ招待を承諾していない人も含まれます。',
        ],
        'delete_workspace' => [
            'title' => 'ワークスペースを削除',
            'description' => 'このワークスペースの削除を予約します。',
            'notice' => 'このワークスペースを削除すると、:days日間の猶予期間の後に完全に削除されるよう予約されます。それまでならいつでも削除をキャンセルできます。猶予期間が過ぎると、すべてのリソースとデータが完全に削除されます。',
            'scheduled_notice' => 'このワークスペースは:dateに削除される予定です。',
        ],
        'leave_workspace' => [
            'title' => 'ワークスペースから退出',
            'description' => '誰かが再び招待するまで、このワークスペースにアクセスできなくなります。',
        ],
    ],

    'actions' => [
        'save' => '保存',
        'invite_people' => 'メンバーを招待',
        'send_invitations' => '招待を送信',
        'close' => '閉じる',
        'update_workspace_role' => 'ロールを変更',
        'compare_roles' => 'ロールを比較',
        'compare_roles_help_link' => '詳しい内訳を読む',
        'remove_workspace_member' => '削除',
        'leave_workspace' => '退出',
        'leave_this_workspace' => 'ワークスペースから退出',
        'resend_workspace_invitation' => '再送信',
        'revoke_workspace_invitation' => '取り消し',
        'delete_workspace' => 'ワークスペースを削除',
        'cancel_deletion' => '削除をキャンセル',
    ],

    'notifications' => [
        'workspace_deletion_cancelled' => [
            'success' => 'ワークスペースの削除をキャンセルしました',
        ],
        'workspace_deletion_scheduled' => [
            'success' => 'ワークスペースの削除を:dateに予約しました',
        ],
        'workspace_invitation_sent' => [
            'success' => '招待を送信しました。',
            'success_many' => '招待を:count件送信しました。',
        ],
        'workspace_invitation_revoked' => [
            'success' => '招待を取り消しました。',
        ],
        'workspace_member_removed' => [
            'success' => 'このメンバーを削除しました。',
        ],
        'leave_workspace' => [
            'success' => 'ワークスペースから退出しました。',
        ],
        'permission_denied' => [
            'cannot_promote_to_admin' => '管理者権限を付与または取り消せるのは、ワークスペースのオーナーだけです。',
            'cannot_remove_workspace_member' => 'このメンバーを削除する権限がありません。',
            'cannot_delete_workspace' => 'このワークスペースを削除する権限がありません。',
            'cannot_cancel_workspace_deletion' => 'このワークスペースの削除をキャンセルする権限がありません。',
        ],
        'role_updated' => [
            'success' => 'ロールを更新しました。',
        ],
        'resend_throttled' => '再送信まで:seconds秒お待ちください。',
        'some_invites_failed' => [
            'title' => '一部の招待を送信できませんでした',
            'not_sent_limit' => '送信されませんでした。招待の上限に達しました',
        ],
        'invite_rate_limited' => [
            'title' => '送信した招待が多すぎます',
            'body' => 'さらに招待を送信するには、:timeお待ちください。',
        ],
    ],

    'validation' => [
        'slug_too_short' => ':attributeは 3 文字以上にしてください。',
        'slug_format' => ':attributeには小文字の英字、数字、ハイフンのみ使用できます。',
        'slug_reserved' => ':attributeは予約されているため使用できません。',
        'email_already_invited' => 'この相手はすでにワークスペースに招待されています。',
        'email_already_member' => 'この相手はすでにワークスペースのメンバーです。',
        'only_owner_promotes_admins' => '管理者ロールを付与できるのは、ワークスペースのオーナーだけです。',
        'no_valid_emails' => 'メールアドレスを 1 件以上入力してください。',
        'too_many_invites' => '一度に招待できるのは最大:max人です。',
        'managed_plan_before_deleting' => 'このワークスペースは Relaticle が請求するプランを利用しています。ワークスペースを削除する前に、お問い合わせのうえプランを終了してください。',
        'managed_plan_before_deleting_account' => '次のワークスペースは Relaticle が請求するプランを利用しています：:workspaces。アカウントを削除する前に、お問い合わせのうえプランを終了してください。',
        'remove_members_before_deleting' => 'アカウントを削除する前に、次のワークスペースからすべてのメンバーを削除するか、ワークスペースを削除してください：:workspaces',
        'workspace_scheduled_for_deletion' => 'このワークスペースは削除が予約されています。メンバーを招待するには、削除をキャンセルしてください。',
    ],

    'modals' => [
        'update_workspace_role' => [
            'description' => ':name（:email）',
        ],
        'leave_workspace' => [
            'notice' => 'このワークスペースから退出しますか？',
            'mailbox_notice' => 'このワークスペースにアクセスできなくなります。ここで接続したメールボックスは切断され、そのメールはほかのメンバーから見えなくなります。',
        ],
        'remove_workspace_member' => [
            'mailbox_notice' => ':nameはこのワークスペースにアクセスできなくなります。ここで接続したメールボックスは切断され、そのメールはすべての人から見えなくなります。',
        ],
        'delete_workspace' => [
            'notice' => 'ワークスペースの削除を予約します。すべてのデータが完全に削除されるまで、:days日間はキャンセルできます。',
        ],
        'cancel_deletion' => [
            'heading' => 'ワークスペースの削除をキャンセルしますか？',
            'notice' => 'ワークスペースとそのすべてのデータは保持されます。',
        ],
    ],

    'edit_workspace' => 'ワークスペース設定',

    'custom_attribute_types' => [
        'domain' => 'ドメイン',
    ],

    'tabs' => [
        'general' => '全般',
        'members' => 'メンバー',
        'custom_attributes' => 'カスタム属性',
        'email' => 'メールとカレンダー',
        'import_history' => 'インポート履歴',
        'activity' => 'アクティビティ',
        'billing' => '請求',
    ],

    'activity' => [
        'system' => 'システム',
        'former_member' => '元メンバー',
        'search_placeholder' => 'レコード名で検索',
        'record_destroyed' => 'このレコードは完全に削除されました。',
        'yes' => 'はい',
        'no' => 'いいえ',
        'outcome' => [
            'created' => ':subjectを作成しました',
            'deleted' => ':subjectを削除しました',
            'restored' => ':subjectを復元しました',
            'other' => ':subjectを変更しました',
        ],
        'subjects' => [
            'company' => '会社',
            'people' => '人物',
            'opportunity' => '商談',
            'task' => 'タスク',
            'note' => 'メモ',
        ],
        'columns' => [
            'created_at' => '日時',
            'causer' => '実行者',
            'source' => 'ソース',
            'event' => '操作',
            'subject_type' => '種類',
            'record' => 'レコード',
            'changes' => '変更内容',
        ],
        'filters' => [
            'event' => '操作',
            'subject_type' => '種類',
            'causer' => '実行者',
            'source' => 'ソース',
            'from' => '開始日',
            'until' => '終了日',
        ],
        'events' => [
            'created' => '作成',
            'updated' => '更新',
            'deleted' => '削除',
            'restored' => '復元',
            'imported' => 'インポート済み',
            'import_failed' => 'インポート失敗',
        ],
        'types' => [
            'company' => '会社',
            'people' => '人物',
            'opportunity' => '商談',
            'task' => 'タスク',
            'note' => 'メモ',
            'custom_attribute' => 'カスタム属性',
            'custom_attribute_option' => 'カスタム属性のオプション',
            'import' => 'インポート',
        ],
        'import_counts' => [
            'created' => ':count件作成',
            'updated' => ':count件更新',
            'skipped' => ':count件スキップ',
            'failed' => ':count件失敗',
        ],
        'via_import' => 'インポート「:file」経由',
        'via_source' => ':source経由',
        'empty' => [
            'heading' => 'アクティビティはまだありません',
            'description' => 'メンバーがレコードに加えた変更がここに表示されます。',
        ],
        'changes_modal' => [
            'trigger' => 'すべての変更を表示',
            'trigger_full' => '変更の全文を表示',
            'close' => '閉じる',
        ],
        'full_change' => [
            'show' => '全文を表示',
            'hide' => '全文を隠す',
            'before' => '変更前',
            'after' => '変更後',
        ],
        'no_results' => [
            'heading' => '条件に一致するものはありません',
            'description' => '別の検索語を試すか、日付の範囲を広げてください。',
            'action' => 'フィルターをクリア',
        ],
    ],

    'roles' => [
        'unknown' => '不明',
        'owner' => [
            'label' => 'オーナー',
            'plural' => 'オーナー',
        ],
        'admin' => [
            'label' => '管理者',
            'plural' => '管理者',
            'description' => 'メンバー、カスタム属性、メール設定を管理します。レコードを完全に削除できます',
        ],
        'member' => [
            'label' => 'メンバー',
            'plural' => 'メンバー',
            'description' => 'レコードを作成・編集できます。削除するとごみ箱に移ります',
        ],
        'viewer' => [
            'label' => '閲覧者',
            'plural' => '閲覧者',
            'description' => 'すべてを閲覧できますが、変更はできません',
        ],
    ],

    'capabilities' => [
        'records' => [
            'view' => ['label' => 'レコードを表示'],
            'create' => ['label' => 'レコードを作成'],
            'update' => ['label' => 'レコードを更新'],
            'delete' => ['label' => 'レコードの削除と復元'],
            'force_delete' => ['label' => 'レコードの完全削除'],
        ],
        'data' => [
            'import' => ['label' => 'データのインポート'],
            'export' => ['label' => 'データのエクスポート'],
        ],
        'members' => [
            'manage' => ['label' => 'メンバーの招待、削除、ロール変更'],
            'promote_admin' => ['label' => 'メンバーを管理者に昇格'],
        ],
        'fields' => [
            'manage' => ['label' => 'カスタム属性の管理'],
        ],
        'billing' => [
            'manage' => ['label' => '請求の管理'],
        ],
        'workspace' => [
            'manage' => ['label' => 'ワークスペース名の変更と削除'],
        ],
        'email' => [
            'manage' => ['label' => 'ワークスペースのメール設定の管理'],
            'agent_send' => ['label' => 'AI アシスタントによるメール送信'],
        ],
        'activity' => [
            'view' => ['label' => 'アクティビティログの表示'],
        ],
    ],

    'role_matrix' => [
        'capability_column' => '権限',
        'granted' => '含まれる',
        'not_granted' => '含まれない',
        'opens_in_new_tab' => '（新しいタブで開きます）',
    ],

    'table' => [
        'user' => 'メンバー',
        'role' => 'ロール',
        'status' => 'ステータス',
        'search_placeholder' => '名前またはメールアドレスで検索',
        'invite_pending' => '承諾待ち',
        'invite_expired' => '招待の期限切れ',
        'expires_in' => 'あと:timeで期限切れ',
        'expired_ago' => ':time前に期限切れ',
        'expired' => '期限切れ',
        'no_results' => [
            'heading' => '検索に一致する人はいません',
            'description' => '名前の一部、または招待したメールアドレスをお試しください。',
        ],
    ],

    'invitation' => [
        'joining_as' => '参加するロール',
        'members' => '{1} 1 人がすでにこのワークスペースにいます|[2,*] :count人がすでにこのワークスペースにいます',
    ],

    'deletion_banner' => [
        'message' => 'このワークスペースは:dateに完全に削除されます。',
    ],

    'pending_for_user' => [
        'decline' => '辞退',
        'declined' => '招待を辞退しました。',
    ],

    'accept' => [
        'joined' => ':workspaceに参加しました。',
        'already_member' => 'すでに:workspaceのメンバーです。',
        'no_longer_valid' => 'この招待は無効になっています。取り消されたか、期限が切れた可能性があります。',
        'email_unverified' => 'ワークスペースに参加する前に、メールアドレスを確認してください。',
        'account_deleting' => 'アカウントの削除が予約されている間は、招待を承諾できません。',
        'workspace_deleting' => 'このワークスペースは削除が予約されており、新しいメンバーを受け付けていません。',
        'deleting' => [
            'heading' => ':workspaceは新しいメンバーを受け付けていません',
            'body' => 'このワークスペースは削除が予約されています。招待した人に削除のキャンセルを依頼してから、もう一度招待を開いてください。',
            'action' => 'ワークスペースに移動',
        ],
        'ready' => [
            'heading' => ':workspaceに参加',
            'body_with_inviter' => ':inviterさんから、:roleの権限で:workspaceに参加するよう招待されました。',
            'body' => ':roleの権限で:workspaceに参加するよう招待されました。',
            'action' => ':workspaceに参加',
            'decline' => '今はしない',
        ],
        'wrong_account' => [
            'heading' => 'この招待は別のアカウント宛てです',
            'body' => 'この招待は:invited宛てに送信されましたが、:currentでサインインしています。',
            'switch' => 'サインアウトしてアカウントを切り替える',
            'stay' => 'ワークスペースに移動',
        ],
        'expired' => [
            'heading' => 'この招待は無効です',
            'body' => 'この招待は期限切れか、すでに使用済みか、新しい招待に置き換えられました。',
            'action' => 'ワークスペースに移動',
        ],
    ],
];
