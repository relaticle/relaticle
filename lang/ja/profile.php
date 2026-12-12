<?php

declare(strict_types=1);

return [
    'form' => [
        'name' => [
            'label' => '名前',
        ],
        'email' => [
            'label' => 'メールアドレス',
        ],
        'profile_photo' => [
            'label' => '写真',
        ],
        'timezone' => [
            'label' => 'タイムゾーン',
            'helper_text' => 'アプリ全体の日付と時刻は、このタイムゾーンで表示されます。',
            'placeholder' => 'タイムゾーンを選択',
        ],
        'locale' => [
            'label' => '言語',
            'helper_text' => 'アプリ、メール、通知にこの言語が使われます。',
            'placeholder' => '言語を選択',
        ],
        'current_password' => [
            'label' => '現在のパスワード',
        ],
        'new_password' => [
            'label' => '新しいパスワード',
        ],
        'confirm_password' => [
            'label' => 'パスワードの確認',
        ],
        'password' => [
            'label' => 'パスワード',
            'throttled' => '試行回数が多すぎます。:seconds秒後にもう一度お試しください。',
        ],
    ],

    'sections' => [
        'update_profile_information' => [
            'title' => 'プロフィール情報',
            'description' => 'アカウントのプロフィール情報とメールアドレスを更新します。',
        ],
        'update_password' => [
            'title' => 'パスワードの更新',
            'description' => 'アカウントの安全を保つため、長くランダムなパスワードを使用してください。',
        ],
        'set_password' => [
            'title' => 'パスワードの設定',
            'description' => 'アカウントにパスワードを追加すると、メールアドレスとパスワードでもサインインできるようになります。',
        ],
        'browser_sessions' => [
            'title' => 'ブラウザーセッション',
            'description' => 'ほかのブラウザーやデバイスでのアクティブなセッションを管理し、サインアウトします。',
            'notice' => '必要に応じて、すべてのデバイスのほかのブラウザーセッションからサインアウトできます。最近のセッションの一部を以下に表示していますが、すべてを網羅しているとは限りません。アカウントが不正に使用された可能性がある場合は、パスワードも更新してください。',
            'labels' => [
                'current_device' => 'このデバイス',
                'last_active' => '最終アクティブ',
                'unknown_device' => '不明',
            ],
        ],
        'delete_account' => [
            'title' => 'アカウントの削除',
            'description' => ':days日間の猶予期間の後、アカウントを完全に削除します。',
            'notice' => 'プロフィールとサインイン用アカウントは、:days日後に完全に削除されます。あなただけが所属しているワークスペースは、CRM データを含めて削除されます。共有ワークスペースのレコードは、あなたのプロフィールなしで残ります。削除日より前にサインインすると、キャンセルできます。',
            'confirm_email_label' => '確認のため、アカウントのメールアドレスを入力してください',
            'confirm_email_mismatch' => 'アカウントのメールアドレスと一致しません。',
        ],
        'mfa' => [
            'title' => '二要素認証',
            'description' => 'パスキーを使わずにサインインするときに、認証アプリのコードを必須にします。',
            'status_enabled' => '二要素認証はオンです。',
            'status_disabled' => '二要素認証はオフです。パスワードが盗まれた場合に備えて、オンにしてアカウントを保護してください。',
            'enable' => 'オンにする',
            'disable' => 'オフにする',
            'identity_description' => '認証アプリを設定する前に、本人確認を行ってください。',
            'continue' => '続ける',
            'setup_heading' => '認証アプリを設定',
            'verify' => '確認してオンにする',
            'recovery_save_heading' => 'リカバリーコードを保存',
            'recovery_saved' => 'リカバリーコードを保存しました',
            'enable_heading' => '二要素認証をオンにする',
            'enable_description' => '認証アプリでコードをスキャンし、表示される 6 桁のコードを入力してください。',
            'disable_heading' => '二要素認証をオフにする',
            'disable_description' => 'サインイン時にコードを求められなくなります。',
            'scan_hint' => '認証アプリでこれをスキャンしてください。',
            'manual_hint' => 'スキャンできない場合は、代わりにこのキーを入力してください：',
            'code_label' => '6 桁のコード',
            'code_invalid' => 'コードが正しくありません。認証アプリを確認して、もう一度お試しください。',
            'confirm' => '確認',
            'enabled_notification' => '二要素認証をオンにしました。',
            'disabled_notification' => '二要素認証をオフにしました。',
            'recovery_title' => 'リカバリーコード',
            'recovery_description' => '安全な場所に保存してください。認証アプリを紛失した場合、それぞれ 1 回だけサインインに使えます。',
            'recovery_show' => 'リカバリーコードを表示',
            'recovery_regenerate' => '新しいコードを生成',
            'recovery_regenerated' => '新しいリカバリーコードを生成しました。以前のコードは使えなくなります。',
            'recovery_heading' => 'あなたのリカバリーコード',
            'copy' => 'コピー',
            'copied' => 'コピーしました',
            'copy_key' => 'セットアップキーをコピー',
            'copy_codes' => 'すべてのコードをコピー',
        ],

        'passkeys' => [
            'title' => 'パスキー',
            'description' => 'パスワードなしでサインインするためのパスキーを管理します。',
            'unsupported' => 'このブラウザーはパスキーに対応していません。',
            'empty' => 'パスキーはまだありません。追加すると、パスワードなしでサインインできます。',
            'added' => '追加：:time',
            'last_used' => '最終使用：:time',
            'add_passkey' => 'パスキーを追加',
            'add_description' => 'このデバイスの新しいパスキーを登録すると、パスワードなしでサインインできます。',
            'name_label' => 'パスキー名',
            'name_placeholder' => '例：MacBook Pro、iPhone',
            'default_name' => 'パスキー',
            'rename' => '名前を変更',
            'save' => '保存',
            'use_password' => '代わりにパスワードを使う',
            'method_hint' => 'Face ID、Touch ID、またはパスキーで確認します。',
            'confirmed' => '確認済み',
            'register' => 'パスキーを登録',
            'registering' => '登録しています...',
            'waiting' => 'パスキーを待っています…',
            'cancel' => 'キャンセル',
            'remove' => '削除',
            'remove_confirm_title' => 'パスキーを削除',
            'remove_confirm' => 'このパスキーではサインインできなくなります。',
        ],
    ],

    'actions' => [
        'save' => '保存',
        'remove_photo' => '写真を削除',
        'delete_account' => 'アカウントを削除',
        'log_out_other_browsers' => 'ほかのブラウザーセッションからサインアウト',
    ],

    'notifications' => [
        'account_deletion_cancelled' => 'アカウントの削除をキャンセルしました',
        'save' => [
            'success' => '保存しました。',
        ],
        'photo_removed' => 'プロフィール写真を削除しました。',
        'photo_remove_failed' => 'プロフィール写真を削除できませんでした。もう一度お試しください。',
        'logged_out_other_sessions' => [
            'success' => 'ほかのすべてのブラウザーセッションからサインアウトしました。',
            'remembered_only' => 'ほかのデバイスは、:minutes分間操作がないとサインアウトされます。Relaticle を開いているデバイスはサインインしたままです。すぐにサインアウトさせるには、パスワードを変更してください。',
        ],
        'delete_account_blocked' => [
            'title' => 'アカウントの削除がブロックされました',
        ],
        'passkey_removed' => [
            'success' => 'パスキーを削除しました。',
        ],
        'passkey_renamed' => [
            'success' => 'パスキーの名前を変更しました。',
        ],
        'passkey_registration_failed' => [
            'title' => 'パスキーを追加できませんでした。もう一度お試しください。',
        ],
        'passkey_confirmation_failed' => [
            'title' => 'パスキーの確認に失敗しました。もう一度お試しください。',
        ],
        'identity_confirmation_failed' => [
            'title' => '本人確認に失敗しました。もう一度お試しください。',
        ],
    ],

    'modals' => [
        'delete_account' => [
            'notice' => 'プロフィールとサインイン用アカウントは、:days日後に削除されます。あなただけが所属しているワークスペースも削除されます。共有ワークスペースのレコードは残ります。削除日より前にサインインすると、キャンセルできます。',
        ],
        'log_out_other_browsers' => [
            'title' => 'ほかのブラウザーセッションからサインアウト',
            'description' => 'ほかのすべてのデバイスでサインアウトされます。',
        ],
    ],

    'security' => 'セキュリティ',

    'scheduled_deletion_interstitial' => [
        'heading' => 'アカウントの削除が予約されています',
        'details' => [
            'account' => 'プロフィールとサインイン用アカウントは完全に削除されます。',
            'deletion_date' => '削除日：',
            'workspaces' => 'あなただけがオーナーのワークスペース:count件とその CRM データも削除されます。|あなただけがオーナーのワークスペース:count件とその CRM データも削除されます。',
            'shared_records' => '共有ワークスペースのレコードは、あなたのプロフィールなしで残ります。',
        ],
        'help' => '気が変わりましたか？ アカウントを残すと、この削除をキャンセルしてアクセスを回復できます。',
        'actions' => [
            'cancel_deletion' => [
                'label' => 'アカウントを残す',
                'modal_heading' => 'アカウントを残しますか？',
                'modal_description' => '予約されている削除はキャンセルされます。アカウントとワークスペースに再びアクセスできるようになります。',
                'modal_submit_label' => 'はい、アカウントを残す',
            ],
            'logout' => [
                'label' => 'サインアウト',
            ],
        ],
    ],
];
