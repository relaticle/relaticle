<?php

declare(strict_types=1);

return [
    'title' => 'Email and calendar accounts',
    'navigation_label' => 'Accounts',
    'subheading' => 'Manage and sync your email and calendar accounts to stay organized.',
    'undo_send' => [
        'heading' => 'Sending',
        'label' => 'Undo send',
        'seconds' => ':seconds seconds',
        'help' => 'After Send, you have this long to take the email back. This applies to every mailbox you connect.',
    ],
    'actions' => [
        'connect_gmail' => 'Connect Google account',
        'connect_azure' => 'Connect Microsoft account',
        'manage' => 'Manage',
        'reconnect' => 'Reconnect',
        'set_default' => 'Set as default',
        'retry_sync' => 'Retry sync',
        'disconnect' => 'Disconnect account',
        'sync_calendar' => [
            'enable_label' => 'Sync calendar',
            'disable_label' => 'Disable calendar sync',
            'enable_heading' => 'Enable calendar sync',
            'disable_heading' => 'Disable calendar sync',
            'disable_description' => 'This will stop syncing calendar events for this account.',
            'enable_description' => 'You will be redirected to :provider to grant calendar access.',
            'fallback_provider' => 'the provider',
        ],
        'sync_calendar_now' => 'Sync now',
        'reimport_history' => [
            'label' => 'Re-import history',
            'heading' => 'Re-import account history?',
            'description' => 'Already synced mail and events stay in Relaticle. We will create missing people and companies using the current workspace record-creation setting, and import any messages not stored yet. This can take a while on a large mailbox.',
        ],
        'retry_failed_import' => [
            'label' => 'Retry',
        ],
    ],
    'settings' => [
        'sync_inbox' => [
            'label' => 'Sync inbox',
            'helper_text' => 'Bring emails you receive into Relaticle.',
        ],
        'sync_sent' => [
            'label' => 'Sync sent',
            'helper_text' => 'Bring emails you send from this account into Relaticle.',
        ],
        'hourly_send_limit' => [
            'label' => 'Hourly send limit',
            'placeholder' => 'Default: :default',
            'helper_text' => 'Leave blank to use the workspace default.',
        ],
        'daily_send_limit' => [
            'label' => 'Daily send limit',
            'placeholder' => 'Default: :default',
            'helper_text' => 'Leave blank to use the workspace default.',
        ],
        'modal_heading' => 'Account settings',
        'submit_label' => 'Save',
    ],
    'notifications' => [
        'connected' => [
            'title' => 'Account connected.',
            'body' => 'Emails and meetings will appear as the import runs.',
        ],
        'cancelled' => [
            'title' => 'Nothing was connected. You can connect a mailbox any time.',
        ],
        'limit_reached' => [
            'title' => '{1}Mailbox limit reached. This workspace can connect 1 mailbox. Upgrade to connect more.|[2,*]Mailbox limit reached. This workspace can connect :count mailboxes. Upgrade to connect more.',
            'trial' => 'Free trial account limit reached. Upgrade now to sync more accounts.',
            'upgrade' => 'Upgrade',
        ],
        'calendar_sync_queued' => [
            'title' => 'Calendar sync started.',
            'body' => 'Your meetings will update on this page as the sync finishes.',
        ],
        'disconnected' => [
            'title' => 'Account disconnected.',
            'body' => 'The account and its signatures have been removed.',
        ],
        'default_set' => [
            'title' => 'Default account updated.',
            'body' => ':email is now your default sending account.',
        ],
        'reimport_queued' => [
            'title' => 'History import queued.',
            'body' => 'People and companies will appear as the import runs. You can keep using Relaticle.',
        ],
        'sync_retry_queued' => [
            'title' => 'Sync retry queued.',
            'body' => 'We are fetching what could not be stored. This page updates as it finishes.',
        ],
        'retry_failed_import_queued' => [
            'title' => 'Retry queued.',
            'body' => 'We are retrying messages that could not be imported. This page updates as they finish.',
        ],
        'retry_failed_import_unavailable' => [
            'title' => 'Retry unavailable',
            'body' => 'No failed imports are available to retry for this import.',
        ],
    ],
    'default_badge' => 'Default',
    'synced_at' => 'Synced :time',
    'in_sync' => 'In sync',
    'sync_error' => [
        'badge' => 'Sync issue',
        'heading' => 'Some items could not be synced',
        'reasons' => [
            'google_mail_disabled' => "Gmail isn't enabled for this Google Workspace account. Ask your Google admin to turn it on, then reconnect.",
            'microsoft_mailbox_not_enabled' => 'This Microsoft account has no mailbox Relaticle can read. Connect the account that holds your Outlook mailbox instead.',
        ],
    ],
    'importing' => 'Syncing',
    'importing_percent' => ':percent%',
    'importing_count' => '{1}:count email|[2,*]:count emails',
    'statuses' => [
        'active' => 'Active',
        'error' => 'Sync issue',
        'disconnected' => 'Disconnected',
        'reauth_required' => 'Reconnect needed',
    ],
    'health' => [
        'labels' => [
            'healthy' => 'Healthy',
            'stale' => 'Not syncing',
            'reauth_required' => 'Reconnect needed',
            'error' => 'Sync issue',
            'paused_billing' => 'Paused',
        ],
        'banner' => [
            'stale' => ':mailbox stopped syncing. Its last sync was :ago. Reconnect it to bring in new mail.',
            'stale_never' => ':mailbox stopped syncing. Reconnect it to bring in new mail.',
            'reauth_required' => 'Relaticle lost access to :mailbox. Reconnect it to keep mail syncing.',
            'error' => 'Mail sync for :mailbox keeps failing. Reconnect it to bring in new mail.',
            'paused_billing' => 'Mail sync for :mailbox is paused until billing is resumed.',
            'billing_action' => 'View billing',
        ],
    ],
    'history_import' => [
        'processed' => ':processed of :total processed',
        'successful_jobs' => ':count imported successfully',
    ],
    'history_import_failure' => [
        'max_attempts' => 'This message could not be stored after several tries. Use Retry above. If it keeps failing, wait a few minutes and try again.',
    ],
    'capabilities' => [
        'email' => 'Email',
        'calendar' => 'Calendar',
    ],
    'not_connected' => [
        'inbox' => [
            'heading' => 'Send emails in Relaticle',
            'description' => 'Connect your email account to read and reply without leaving Relaticle. You also get mass sending, templates, and attachments.',
        ],
        'meetings' => [
            'heading' => 'See your meetings in Relaticle',
            'description' => 'Connect your account to track meetings alongside your CRM records.',
        ],
    ],
    'connect_card' => [
        'no_provider' => [
            'line' => 'Email is not set up on this server.',
            'heading' => 'Email is not set up on this server',
            'description' => 'Ask your administrator to add a Google or Microsoft app. The self-hosting guide shows how.',
            'guide' => 'Open the self-hosting guide',
        ],
        'not_connected' => [
            'line' => 'Connect your mailbox to see your email here.',
            'heading' => 'Connect your mailbox',
            'description' => 'Relaticle puts your mail on the right company, person and opportunity. You choose what teammates see.',
        ],
        'sharing_unanswered' => [
            'line' => 'Teammates see only who and when on your mail until you choose.',
            'heading' => 'Choose what teammates see',
            'description' => 'Your mailbox is connected. Until you choose, teammates see at most who and when.',
            'choose' => 'Choose now',
        ],
        'connected' => [
            'heading' => 'Your mailbox is connected',
            'description' => 'Teammates see your mail at the level you chose.',
        ],
    ],
    'sharing_step' => [
        'title' => 'Choose what teammates see',
        'description' => 'Only you can read your mail. Pick how :mailbox appears to other members of your workspace.',
        'importing' => 'Your mailbox is syncing.',
        'save' => 'Save and continue',
        'more_options' => 'More sharing options',
        'preview' => [
            'heading' => 'How a teammate sees your mail',
            'empty' => 'Nothing is linked to a record yet. Teammates see only mail that is.',
            'subject_hidden' => 'Subject hidden',
        ],
    ],
];
