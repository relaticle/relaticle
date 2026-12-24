<?php

declare(strict_types=1);

return [
    'fallback_link' => 'If the button does not work, copy this link into your browser:',

    'footer' => [
        'settings' => 'Notification settings',
        'unsubscribe' => 'Unsubscribe from the daily digest',
        'copyright' => '© :year :company',
        'reason' => [
            'owner' => 'You received this because you own the :workspace workspace.',
            'member' => 'You received this because you are a member of :workspace.',
            'former_member' => 'You received this because you were a member of :workspace.',
            'former_owner' => 'You received this because you owned the :workspace workspace.',
            'digest' => 'You received this because you enabled the daily digest.',
            'assignee' => 'You received this because a task in :workspace was assigned to you.',
            'invitee' => 'You received this because :email was invited to :workspace.',
            'contact' => 'You received this because someone submitted the contact form.',
            'account' => 'You received this because of a request on your :company account.',
            'onboarding' => 'You received this because you created a :company workspace.',
            'billing_contact' => 'You received this because you are the billing contact for :workspace.',
        ],
    ],

    'unsubscribe' => [
        'title' => 'Unsubscribe',
        'heading' => 'Stop the daily digest?',
        'body' => 'You will no longer receive the morning task digest at :email. You can turn it back on in notification settings.',
        'confirm' => 'Unsubscribe',
        'done_heading' => 'You are unsubscribed',
        'done_body' => 'The daily digest is off for :email.',
        'settings' => 'Notification settings',
    ],

    'trial_ending' => [
        'subject' => 'Your Pro trial ends on :date',
        'preheader' => ':workspace pauses then unless you choose a plan. Your records stay safe.',
        'preheader_grandfathered' => ':workspace returns to its Cloud Free plan then. Your records stay safe.',
        'heading' => 'Pro for :workspace ends on :date',
        'ends_at' => 'Your Pro trial ends on :datetime (:zone time).',
        'pauses' => 'After that, :workspace pauses until you choose a plan.',
        'connected' => 'Claude, ChatGPT and any other AI assistant or API integration connected to :workspace lose access at the same time.',
        'kept' => 'If no one signs in for 60 days after that, we delete the workspace and its records.',
        'keeps' => 'Your first Pro payment unlocks every AI model and :credits monthly credits. One flat price covers the whole workspace.',
        'grandfathered' => 'If you do nothing, :workspace returns to its grandfathered Cloud Free plan. Your data is untouched.',
        'cta' => 'Choose a plan',
        'questions' => 'Questions? Reply to this email.',
    ],

    'trial_usage' => [
        'so_far' => 'So far your team has :parts.',
        'during' => 'During the trial your team :parts.',
        'records' => 'added :count record|added :count records',
        'questions' => 'asked Rela :count question|asked Rela :count questions',
        'both' => ':records and :questions',
    ],

    'pro_ended' => [
        'trial_ended' => [
            'subject' => 'Your Pro trial for :workspace has ended',
            'heading' => 'Your Pro trial for :workspace has ended',
            'preheader' => 'Your records are safe. Choose a plan, or extend the trial by :days days.',
        ],
        'extension_ended' => [
            'subject' => 'Your extended trial for :workspace has ended',
            'heading' => 'Your extended trial for :workspace has ended',
            'preheader' => 'Your records are safe. Choose a plan to pick up where you left off.',
        ],
        'subscription_ended' => [
            'subject' => 'Your Cloud subscription has ended',
            'heading' => 'Cloud access for :workspace has ended',
        ],
        'managed_ended' => [
            'subject' => 'Your :plan plan has ended',
            'heading' => ':plan for :workspace has ended',
            'preheader' => 'Your records are safe. Talk to us to restart :plan.',
            'grandfathered' => ':workspace is back on its grandfathered Cloud Free plan. Your data is untouched.',
            'restore' => 'Talk to us to restart :plan. Your records stay as they are.',
            'cta' => 'Talk to us',
            'mailbox_sync_paused' => 'Email and calendar sync are paused too, and resume when :plan restarts.',
        ],
        'trial_paused' => ':workspace is paused. Your records are safe.',
        'kept' => 'If no one signs in, we delete :workspace on :date. Choose a plan before then to keep it.',
        'extend' => 'Need more time? [Extend your trial by :days days](:url) from the billing page. You can do this once.',
        'preheader' => 'Your records are safe. Subscribe to reopen the workspace.',
        'preheader_grandfathered' => 'Your workspace is back on its Cloud Free plan.',
        'paused' => 'Cloud access to :workspace is now paused. Your records are safe, and nothing has been deleted.',
        'mailbox_sync_paused' => 'Email and calendar sync are paused too, and resume once you subscribe.',
        'restore' => 'Subscribe to a Cloud plan to reopen the app, REST API, MCP server, and AI assistant exactly where you left off.',
        'grandfathered' => ':workspace is back on its grandfathered Cloud Free plan. Your data is untouched, and you can subscribe again at any time.',
        'cta' => 'Choose a plan',
        'cta_grandfathered' => 'Choose a plan',
    ],

    'managed_plan_invoice' => [
        'subject' => 'Your :plan invoice from Relaticle',
        'preheader' => 'Your yearly :plan invoice for :workspace is ready',
        'heading' => 'Your :plan invoice is ready',
        'line' => 'Your yearly :plan invoice for :workspace is :amount, due :date. The plan switches on when it is paid.',
        'line_without_due' => 'Your yearly :plan invoice for :workspace is :amount. The plan switches on when it is paid.',
        'cta' => 'View and pay the invoice',
    ],

    'setup_nudge' => [
        'subject' => 'Your workspace is waiting',
        'preheader' => 'One step gets :workspace working: :step',
        'heading' => ':name, :workspace is ready for your own records',
        'step' => 'Next step: :step.',
        'cta' => 'Continue in :assistant',
    ],

    'task_assigned' => [
        'subject' => 'New task: :title',
        'preheader' => 'Assigned to you in :workspace',
        'preheader_without_workspace' => 'A task was assigned to you',
        'heading' => 'You have a new task',
        'workspace_label' => 'Workspace',
        'cta' => 'View task',
    ],

    'task_digest' => [
        'subject_both' => '[:workspace] :overdue overdue, :due due today, :date',
        'subject_overdue' => '[:workspace] :count overdue task, :date|[:workspace] :count overdue tasks, :date',
        'subject_due' => '[:workspace] :count task due today, :date|[:workspace] :count tasks due today, :date',
        'preheader_more' => ':tasks and :count more',
        'heading' => 'Good morning, :name',
        'summary' => 'You have :tasks in :workspace.',
        'summary_both' => 'You have :overdue and :due in :workspace.',
        'open_hint' => 'Select a task to open it in :workspace.',
        'summary_overdue' => ':count overdue task|:count overdue tasks',
        'summary_due' => ':count task due today|:count tasks due today',
        'overdue' => 'Overdue',
        'due_today' => 'Due today',
        'due_overdue' => ':date (Overdue)',
        'due_today_chip' => 'Due today',
        'more_records' => '+:count',
        'more_tasks' => 'View :count more task|View :count more tasks',
        'cta' => 'Open my tasks',
    ],

    'workspace_invitation' => [
        'subject' => ':inviter invited you to :workspace',
        'subject_without_inviter' => 'You were invited to :workspace',
        'preheader' => 'Join :workspace on Relaticle as :role',
        'heading' => 'Join :workspace',
        'line_with_inviter' => ':inviter invited you to the :workspace workspace on Relaticle with :role access.',
        'line' => 'You were invited to the :workspace workspace on Relaticle with :role access.',
        'expiry' => 'This invitation expires :expiry.',
        'ignore' => 'Not expecting this? Ignore this email.',
        'cta' => 'Accept invitation',
    ],

    'workspace_deletion_scheduled' => [
        'subject' => ':workspace is scheduled for deletion',
        'preheader' => 'Deletes on :date. Cancel any time before then',
        'heading' => ':workspace will be deleted on :date',
        'removes' => 'People, companies, tasks, opportunities, notes, and every other record in :workspace are removed after that date.',
        'cancel' => 'You can cancel from the workspace settings at any time before then.',
        'cta' => 'Cancel deletion',
    ],

    'workspace_deletion_reminder' => [
        'subject' => ':workspace deletes in :days day|:workspace deletes in :days days',
        'preheader' => 'Last reminder before :date',
        'heading' => ':days day until :workspace is deleted|:days days until :workspace is deleted',
        'final' => 'This is the last reminder. Everything in :workspace is removed after :date.',
        'cancel' => 'You can cancel from the workspace settings at any time before then.',
        'cta' => 'Cancel deletion',
    ],

    'workspace_deletion_cancelled' => [
        'subject' => ':workspace deletion cancelled',
        'preheader' => 'Your data is safe',
        'heading' => ':workspace is staying',
        'body' => 'The scheduled deletion of :workspace was cancelled. Nothing was removed.',
        'cta' => 'Open :workspace',
    ],

    'workspace_member_removed' => [
        'subject' => 'You were removed from :workspace',
        'preheader' => 'You no longer have access to this workspace',
        'heading' => 'You were removed from :workspace',
        'body' => 'Your access to :workspace and its records ended. Your other workspaces are unaffected.',
        'cta' => 'Open Relaticle',
    ],

    'account_deletion_scheduled' => [
        'subject' => 'Your account is scheduled for deletion',
        'preheader' => 'Deletes on :date. Sign in to cancel',
        'heading' => 'Your account will be deleted on :date',
        'removes' => 'Your profile and every workspace you own are removed after that date.',
        'cancel' => 'Changed your mind? Sign in before then and the deletion is cancelled.',
        'cta' => 'Keep my account',
    ],

    'account_deletion_reminder' => [
        'subject' => 'Your account deletes in :days day|Your account deletes in :days days',
        'preheader' => 'Last reminder before :date',
        'heading' => ':days day until your account is deleted|:days days until your account is deleted',
        'final' => 'This is the last reminder. Your account and its data are removed after :date.',
        'cancel' => 'Sign in before then and the deletion is cancelled.',
        'cta' => 'Keep my account',
    ],

    'account_deletion_cancelled' => [
        'subject' => 'Your account is staying',
        'preheader' => 'Deletion cancelled, data untouched',
        'heading' => 'Welcome back, :name',
        'body' => 'The scheduled deletion of your account was cancelled. Nothing was removed.',
        'cta' => 'Open Relaticle',
    ],

    'verify_email' => [
        'subject' => 'Verify your email',
        'preheader' => 'One click finishes signing up',
        'heading' => 'Verify your email address',
        'body' => 'Confirm this address to finish setting up your Relaticle account. This link expires in :count minutes.',
        'ignore' => 'Did not sign up? Ignore this email.',
        'cta' => 'Verify email',
    ],

    'verify_email_change' => [
        'subject' => 'Confirm your new email',
        'preheader' => 'Confirm :email to finish the change',
        'heading' => 'Confirm :email',
        'body' => 'You asked to use :email for your :company account. Confirm it to finish the change. This link expires in :count minutes.',
        'ignore' => 'Did not ask for this? Ignore this email and your current address stays.',
        'cta' => 'Confirm new email',
    ],

    'email_code' => [
        'expires' => 'This code expires in :count minutes.',
        'browser_hint' => 'Enter this code in the browser tab where you started.',
        'latest_only' => 'Only the latest code you requested works.',
        'unsolicited' => 'Did not request this? You can ignore this email.',
        'purposes' => [
            'signup' => [
                'subject' => 'Your Relaticle signup code',
                'preheader' => 'Use this code to finish creating your account',
                'heading' => 'Confirm your email address',
                'body' => 'Enter this code to finish creating your Relaticle account.',
            ],
            'verify_email' => [
                'subject' => 'Your Relaticle verification code',
                'preheader' => 'Use this code to verify your email',
                'heading' => 'Confirm your email address',
                'body' => 'Enter this code to verify your Relaticle account email.',
            ],
            'sign_in' => [
                'subject' => 'Your Relaticle sign-in code',
                'preheader' => 'Use this code to sign in',
                'heading' => "Confirm it's you",
                'body' => 'Enter this code to sign in to your Relaticle account.',
            ],
            'confirm_identity' => [
                'subject' => 'Your Relaticle confirmation code',
                'preheader' => 'Use this code to continue',
                'heading' => 'Confirm your identity',
                'body' => 'Enter this code to continue with your Relaticle account.',
            ],
            'change_email' => [
                'subject' => 'Your Relaticle email change code',
                'preheader' => 'Use this code to confirm your new email',
                'heading' => 'Confirm your new email',
                'body' => 'Enter this code to finish changing your Relaticle account email.',
            ],
            'enable_email_sign_in' => [
                'subject' => 'Your Relaticle email sign-in code',
                'preheader' => 'Use this code to turn on email sign-in',
                'heading' => 'Confirm your email address',
                'body' => 'Enter this code to turn on email sign-in for your Relaticle account.',
            ],
        ],
    ],

    'email_change_notice' => [
        'subject' => 'Email change requested',
        'preheader' => 'Was this you? Block it if not',
        'heading' => 'Someone asked to change your email to :email',
        'body' => 'Someone signed in to your account asked to change its email. Once :email is confirmed, it becomes the address on your account.',
        'block' => 'If this was not you, block the change now, then sign out of other sessions and change your password.',
        'cta' => 'Block this change',
    ],

    'sign_in_account_connected' => [
        'subject' => 'A :provider account now signs in to Relaticle',
        'preheader' => 'Was this you?',
        'heading' => 'A :provider account was connected',
        'body' => 'You can now sign in to Relaticle with :account.',
        'warning' => 'If this was not you, disconnect it under Security, sign out of other sessions and change your password.',
        'cta' => 'Open Security',
    ],

    'sign_in_account_disconnected' => [
        'subject' => 'A :provider account no longer signs in to Relaticle',
        'preheader' => 'Was this you?',
        'heading' => 'A :provider account was disconnected',
        'body' => 'You can no longer sign in to Relaticle with :account.',
        'warning' => 'If this was not you, sign out of other sessions under Security and change your password.',
        'cta' => 'Open Security',
    ],

    'reset_password' => [
        'subject' => 'Reset your password',
        'preheader' => 'This link expires in :count minutes',
        'heading' => 'Reset your password',
        'body' => 'Choose a new password for your Relaticle account. This link expires in :count minutes.',
        'ignore' => 'Did not ask for a reset? Ignore this email and your password stays.',
        'cta' => 'Reset password',
    ],

    'password_changed' => [
        'subject' => 'Your Relaticle password was changed',
        'preheader' => 'Was this you?',
        'heading' => 'Your password was changed',
        'body' => 'A reset link sent to :email was used to set a new password. Your other devices are signed out.',
        'ways_in' => 'These also sign in to your account. If you do not recognize one, remove it under Security.',
        'warning' => 'If this was not you, someone may be able to read your email. Secure your mailbox, then reset your password again.',
        'cta' => 'Open Security',
    ],
];
