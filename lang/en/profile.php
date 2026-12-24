<?php

declare(strict_types=1);

return [
    'form' => [
        'name' => [
            'label' => 'Name',
        ],
        'email' => [
            'label' => 'Email',
        ],
        'profile_photo' => [
            'label' => 'Photo',
        ],
        'timezone' => [
            'label' => 'Timezone',
            'helper_text' => 'Dates and times across the app are shown in this timezone.',
            'placeholder' => 'Select a timezone',
        ],
        'locale' => [
            'label' => 'Language',
            'helper_text' => 'The app, emails and notifications use this language.',
            'placeholder' => 'Select a language',
        ],
        'current_password' => [
            'label' => 'Current Password',
        ],
        'new_password' => [
            'label' => 'New Password',
        ],
        'confirm_password' => [
            'label' => 'Confirm Password',
        ],
        'password' => [
            'label' => 'Password',
            'throttled' => 'Too many attempts. Please try again in :seconds seconds.',
        ],
    ],

    'sections' => [
        'update_profile_information' => [
            'title' => 'Profile Information',
            'description' => 'Update your account\'s profile information and email address.',
        ],
        'update_password' => [
            'title' => 'Update Password',
            'description' => 'Ensure your account is using a long, random password to stay secure.',
        ],
        'set_password' => [
            'title' => 'Set Password',
            'description' => 'Add a password to your account so you can also sign in with your email and password.',
        ],
        'browser_sessions' => [
            'title' => 'Browser Sessions',
            'description' => 'Manage and log out your active sessions on other browsers and devices.',
            'notice' => 'If necessary, you may log out of all of your other browser sessions across all of your devices. Some of your recent sessions are listed below; however, this list may not be exhaustive. If you feel your account has been compromised, you should also update your password.',
            'labels' => [
                'current_device' => 'This device',
                'last_active' => 'Last active',
                'unknown_device' => 'Unknown',
            ],
        ],
        'delete_account' => [
            'title' => 'Delete Account',
            'description' => 'Permanently delete your account after a :days-day grace period.',
            'notice' => 'Your profile and Relaticle account will be permanently deleted after :days days. Workspaces that only you belong to, including their CRM data, will also be deleted. Records in shared workspaces will remain without your profile. Sign in before the deletion date to cancel.',
            'confirm_email_label' => 'Type your account email to confirm',
            'confirm_email_mismatch' => 'That does not match your account email.',
        ],
        'mfa' => [
            'title' => 'Two-factor authentication',
            'description' => 'Require an authenticator code when you sign in without a passkey.',
            'status_enabled' => 'Two-factor authentication is on.',
            'status_disabled' => 'Two-factor authentication is off. Turn it on to protect your account if your password is ever stolen.',
            'enable' => 'Turn on',
            'disable' => 'Turn off',
            'identity_description' => 'Confirm your identity before setting up your authenticator app.',
            'continue' => 'Continue',
            'setup_heading' => 'Set up your authenticator app',
            'verify' => 'Verify and turn on',
            'recovery_save_heading' => 'Save your recovery codes',
            'recovery_saved' => 'I have saved my recovery codes',
            'enable_heading' => 'Turn on two-factor authentication',
            'enable_description' => 'Scan the code with your authenticator app, then enter the six-digit code it shows.',
            'disable_heading' => 'Turn off two-factor authentication',
            'disable_description' => 'You will no longer be asked for a code when you sign in.',
            'scan_hint' => 'Scan this with your authenticator app.',
            'manual_hint' => 'Cannot scan? Enter this key instead:',
            'code_label' => 'Six-digit code',
            'code_invalid' => 'That code is not right. Check your authenticator app and try again.',
            'confirm' => 'Confirm',
            'enabled_notification' => 'Two-factor authentication is on.',
            'disabled_notification' => 'Two-factor authentication is off.',
            'recovery_title' => 'Recovery codes',
            'recovery_description' => 'Save these somewhere safe. Each one signs you in once if you lose your authenticator.',
            'recovery_show' => 'Show recovery codes',
            'recovery_regenerate' => 'Generate new codes',
            'recovery_regenerated' => 'New recovery codes generated. The old ones no longer work.',
            'recovery_heading' => 'Your recovery codes',
            'copy' => 'Copy',
            'copied' => 'Copied',
            'copy_key' => 'Copy setup key',
            'copy_codes' => 'Copy all codes',
        ],

        'passkeys' => [
            'title' => 'Passkeys',
            'description' => 'Manage your passkeys for passwordless sign-in.',
            'unsupported' => 'Passkeys are not supported in this browser.',
            'empty' => 'No passkeys yet. Add one to sign in without a password.',
            'added' => 'Added :time',
            'last_used' => 'Last used :time',
            'add_passkey' => 'Add passkey',
            'add_description' => 'Register a new passkey for this device to sign in without a password.',
            'name_label' => 'Passkey name',
            'name_placeholder' => 'e.g., MacBook Pro, iPhone',
            'default_name' => 'Passkey',
            'rename' => 'Rename',
            'save' => 'Save',
            'use_password' => 'Use your password instead',
            'method_hint' => "You'll confirm with Face ID, Touch ID, or your passkey.",
            'confirmed' => 'Confirmed',
            'register' => 'Register passkey',
            'registering' => 'Registering...',
            'waiting' => 'Waiting for passkey…',
            'cancel' => 'Cancel',
            'remove' => 'Remove',
            'remove_confirm_title' => 'Remove passkey',
            'remove_confirm' => 'You will no longer be able to use it to sign in.',
        ],
        'sign_in_accounts' => [
            'title' => 'Sign-in accounts',
            'description' => 'Google and Microsoft accounts that open your Relaticle account.',
            'empty' => 'No sign-in accounts yet. Add one to sign in without a password.',
            'added' => 'Added :time',
            'address_unknown' => 'Its address appears after you next sign in with it',
            'connect' => 'Add :provider sign-in',
            'connect_description' => 'We confirm it is you, then open :provider so you can choose the account.',
            'continue' => 'Continue',
            'disconnect' => 'Disconnect',
            'disconnect_account' => 'Disconnect :account',
            'disconnect_heading' => 'Disconnect this account?',
            'disconnect_description' => 'You will no longer be able to sign in to Relaticle with :account.',
            'only_method' => 'Your only way to sign in',
        ],
    ],

    'actions' => [
        'save' => 'Save',
        'remove_photo' => 'Remove photo',
        'delete_account' => 'Delete Account',
        'log_out_other_browsers' => 'Log Out Other Browser Sessions',
    ],

    'notifications' => [
        'account_deletion_cancelled' => 'Account deletion cancelled',
        'save' => [
            'success' => 'Saved.',
        ],
        'photo_removed' => 'Profile photo removed.',
        'photo_remove_failed' => 'Could not remove your profile photo. Please try again.',
        'logged_out_other_sessions' => [
            'success' => 'All other browser sessions have been logged out successfully.',
            'remembered_only' => 'Other devices are signed out once they sit idle for :minutes minutes. A device with Relaticle open stays signed in. Change your password to sign it out at once.',
        ],
        'delete_account_blocked' => [
            'title' => 'Account deletion blocked',
        ],
        'sign_in_account_disconnected' => 'Account disconnected.',
        'passkey_removed' => [
            'success' => 'Passkey removed.',
        ],
        'passkey_renamed' => [
            'success' => 'Passkey renamed.',
        ],
        'passkey_registration_failed' => [
            'title' => 'Could not add passkey. Please try again.',
        ],
        'passkey_confirmation_failed' => [
            'title' => 'Passkey verification failed. Please try again.',
        ],
        'identity_confirmation_failed' => [
            'title' => 'Identity confirmation failed. Please try again.',
        ],
    ],

    'modals' => [
        'delete_account' => [
            'notice' => 'Your profile and Relaticle account will be deleted after :days days. Workspaces that only you belong to will also be deleted. Shared workspace records will remain. Sign in before the deletion date to cancel.',
        ],
        'log_out_other_browsers' => [
            'title' => 'Log Out Other Browser Sessions',
            'description' => 'You will be signed out on all of your other devices.',
        ],
    ],

    'security' => 'Security',

    'scheduled_deletion_interstitial' => [
        'heading' => 'Your account is scheduled for deletion',
        'details' => [
            'account' => 'Your profile and Relaticle account will be permanently deleted.',
            'deletion_date' => 'Deletion date:',
            'workspaces' => ':count sole-owned workspace and its CRM data will also be deleted.|:count sole-owned workspaces and their CRM data will also be deleted.',
            'shared_records' => 'Records in shared workspaces will remain without your profile.',
        ],
        'help' => 'Changed your mind? Keep your account to cancel this deletion and restore access.',
        'actions' => [
            'cancel_deletion' => [
                'label' => 'Keep my account',
                'modal_heading' => 'Keep your account?',
                'modal_description' => 'Your scheduled deletion will be cancelled. You will regain access to your account and workspaces.',
                'modal_submit_label' => 'Yes, keep my account',
            ],
            'logout' => [
                'label' => 'Sign out',
            ],
        ],
    ],
];
