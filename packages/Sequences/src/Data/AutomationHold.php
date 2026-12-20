<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Illuminate\Support\Str;
use Relaticle\Sequences\Execution\Models\RunEvent;

final readonly class AutomationHold
{
    public const string PREFIX = 'unattended';

    /** @var list<string> */
    public const array CONNECTION = ['connection_revoked', 'connection_expired', 'grant'];

    /** @var list<string> */
    private const array NEEDS_PUBLISHED_VERSION = ['plan', 'plan_revoked', 'plan_changed', 'activator', 'sender'];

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
