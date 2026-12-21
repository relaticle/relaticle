<?php

declare(strict_types=1);

return [
    /*
     * Email domains considered "public". These are excluded from auto-company matching
     * during email sync to prevent creating garbage companies like "Gmail Inc".
     * Workspaces can add further domain exclusions via Settings → Public Email Domains.
     */
    'public_domains' => [
        'gmail.com',
        'googlemail.com',
        'yahoo.com',
        'yahoo.co.uk',
        'outlook.com',
        'hotmail.com',
        'hotmail.co.uk',
        'live.com',
        'msn.com',
        'icloud.com',
        'me.com',
        'mac.com',
        'protonmail.com',
        'proton.me',
        'pm.me',
        'aol.com',
        'zohomail.com',
        'yandex.com',
        'yandex.ru',
        'mail.com',
        'inbox.com',
        'gmx.com',
        'gmx.net',
        'gmx.de',
        'web.de',
        't-online.de',
        'email.de',
        'mail.de',
        'freenet.de',
        'yahoo.fr',
        'yahoo.de',
        'yahoo.es',
        'yahoo.it',
        'yahoo.ca',
        'yahoo.in',
        'yahoo.co.in',
        'ymail.com',
        'hotmail.fr',
        'hotmail.es',
        'hotmail.it',
        'hotmail.com.br',
        'live.fr',
        'live.ca',
        'live.co.uk',
        'live.se',
        'outlook.es',
        'outlook.com.br',
        'orange.fr',
        'wanadoo.fr',
        'sfr.fr',
        'laposte.net',
        'libero.it',
        'tiscali.it',
        'mail.ru',
        'bk.ru',
        'inbox.ru',
        'list.ru',
        'ya.ru',
        'yandex.by',
        'yandex.kz',
        'yandex.com.tr',
        'uol.com.br',
        'bol.com.br',
        'ig.com.br',
        'terra.com.br',
        'terra.com.pe',
        'terra.es',
        'bigpond.com',
        'bigpond.net.au',
        'comcast.net',
        'sbcglobal.net',
        'verizon.net',
        'protonmail.ch',
        'duck.com',
        'qq.com',
        'rediffmail.com',
        '163.com',
        '126.com',
        'yeah.net',
        'rambler.ru',
        'ukr.net',
        'cox.net',
        'att.net',
        'gamil.com',
        'example.com',
        'example.net',
        'example.org',
    ],

    /*
     * Consumer mail providers by the label they register, matched at any public suffix, so
     * yahoo.se, hotmail.de, outlook.com.sa and the typo gmail.co are public without listing
     * every country domain.
     */
    'public_domain_labels' => [
        'gmail',
        'googlemail',
        'yahoo',
        'ymail',
        'rocketmail',
        'hotmail',
        'outlook',
        'msn',
        'icloud',
        'aol',
        'gmx',
        'yandex',
        'protonmail',
    ],

    /*
     * Sender local-parts treated as automated/no-reply. Mail from these addresses
     * (notice@, no-reply@, bounce@, …) does not auto-create a Company or Person
     * during sync: it's machine-sent, so there is no real contact behind it.
     * Matched as a case-insensitive substring of the local-part (before the @).
     */
    'automated_local_parts' => [
        'no-reply',
        'noreply',
        'no_reply',
        'donotreply',
        'do-not-reply',
        'notice',
        'notification',
        'notifications',
        'newsletter',
        'mailer-daemon',
        'mailer',
        'bounce',
        'postmaster',
        'auto-reply',
        'autoreply',
        'automated',
    ],

    /*
     * Hosts whose every address is a machine, never a contact: calendar rooms and groups
     * (group.calendar.google.com). Matches the host and its subdomains.
     */
    'automated_hosts' => [
        'calendar.google.com',
    ],

    /*
     * Subdomain labels that route mail to a machine: BCC logging (bcc.na2.hubspot.com),
     * unsubscribe handlers (unsubscribe.iterable.com) and reply routing (reply.github.com).
     * Matched only below a registered domain, so reply.io stays a company.
     */
    'automated_subdomain_labels' => [
        'bcc',
        'unsubscribe',
        'unsub',
        'optout',
        'reply',
    ],

    // Laravel Cloud replaces the local disk on every deploy, so production points this at a bucket.
    'attachments_disk' => env('EMAIL_ATTACHMENTS_DISK', 'local'),

    /*
     * Sync settings, overridable via .env
     */
    'sync' => [
        // Unset by default so the first import covers the whole mailbox. Set
        // EMAIL_SYNC_INITIAL_DAYS to cap history for self-hosted deployments.
        'initial_days' => ($days = env('EMAIL_SYNC_INITIAL_DAYS')) === null || $days === ''
            ? null
            : (int) $days,
        'batch_size' => (int) env('EMAIL_SYNC_BATCH_SIZE', 50),
        'initial_store_attempts' => (int) env('EMAIL_SYNC_INITIAL_STORE_ATTEMPTS', 3),

        'store_backoff' => array_values(array_map(
            static fn (string $seconds): int => (int) trim($seconds),
            array_filter(
                explode(',', (string) env('EMAIL_SYNC_STORE_BACKOFF', '60,300,900')),
                static fn (string $seconds): bool => trim($seconds) !== '',
            ),
        )),
    ],

    /*
     * Outbox & deliverability defaults. Per-account values on
     * connected_accounts.{hourly,daily}_send_limit override these.
     */
    'outbox' => [
        'defaults' => [
            'hourly_send_limit' => (int) env('EMAIL_DEFAULT_HOURLY_LIMIT', 12),
            'daily_send_limit' => (int) env('EMAIL_DEFAULT_DAILY_LIMIT', 200),
        ],
        'undo_send_window_seconds' => (int) env('EMAIL_UNDO_SEND_WINDOW', 5),
        'agent_send_hold_seconds' => (int) env('EMAIL_AGENT_SEND_HOLD', 300),
        'agent_max_held_per_user' => (int) env('EMAIL_AGENT_MAX_HELD_PER_USER', 10),
        'max_queued_per_user' => (int) env('EMAIL_MAX_QUEUED_PER_USER', 100),

        /*
         * A SENDING email whose worker died (queue eviction, SIGKILL) before failed()
         * ran would otherwise stay SENDING forever: never sent, not retryable, and
         * permanently consuming the account's in-flight send capacity. The dispatcher
         * reclaims such rows (no provider_message_id yet) back to QUEUED once they have
         * been SENDING longer than this. Must exceed the worst-case job runtime
         * (SendEmailJob tries x (timeout + backoff)).
         */
        'reclaim_sending_after_minutes' => (int) env('EMAIL_RECLAIM_SENDING_AFTER_MINUTES', 15),
    ],
];
