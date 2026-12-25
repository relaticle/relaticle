<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Illuminate\Support\Str;
use Relaticle\Sequences\Execution\Models\RunEvent;

final readonly class AutomationHold
{
    public const string PREFIX = 'unattended';

    public const string SEND_FAILED = 'send_failed';

    public const string UNCERTAIN = 'uncertain';

    public const string CHANGE_CONFLICT = 'change_conflict';

    public const string STEP = 'step';

    public const string LIMIT = 'limit';

    public const string FILES = 'files';

    /** @var list<string> */
    public const array CONNECTION = ['connection_revoked', 'connection_expired', 'grant'];

    /** @var list<string> */
    private const array NEEDS_PUBLISHED_VERSION = ['plan', 'plan_revoked', 'plan_changed', 'activator', 'sender'];

    /** @var list<string> */
    public const array SETTLED_ON_RUN = ['address', 'suppressed', 'reply_check', 'signal_stalled', self::SEND_FAILED, self::UNCERTAIN, self::LIMIT, self::FILES];

    /** @var list<string> */
    public const array SKIPPABLE = ['address', 'suppressed', self::CHANGE_CONFLICT, self::STEP, self::FILES];

    /** @var array<string, string> */
    private const array RECOVERY = [
        'sync_inactive' => 'reconnect', 'sync_inbound_off' => 'sync_on', 'sync_importing' => 'wait',
        'sync_failed_items' => 'confirm', 'sync_skipped_items' => 'confirm', 'sync_history_expired' => 'confirm',
        'sync_unresolved_items' => 'confirm', 'sync_inbound_was_off' => 'confirm',
        'address' => 'skip_or_stop', 'suppressed' => 'skip_or_stop', 'reply_check' => 'check', 'signal_stalled' => 'support',
        self::SEND_FAILED => 'retry_send', self::UNCERTAIN => 'confirm_sent', self::CHANGE_CONFLICT => 'confirm_change', self::STEP => 'skip_or_stop', self::FILES => 'skip_or_stop',
    ];

    public static function recovery(string $reason): ?string
    {
        return self::RECOVERY[$reason] ?? null;
    }

    public static function eventKey(string $reason): string
    {
        return 'blocked:'.self::PREFIX.":$reason:".Str::ulid();
    }

    public static function reason(?RunEvent $event): ?string
    {
        $block = (string) $event?->blockReason();

        return str_starts_with($block, self::PREFIX.':') ? Str::after($block, self::PREFIX.':') : null;
    }

    public static function text(string $reason, bool $superseded): string
    {
        return (string) __('sequences::authority.'.($superseded && in_array($reason, self::NEEDS_PUBLISHED_VERSION, true) ? 'superseded' : $reason));
    }
}
