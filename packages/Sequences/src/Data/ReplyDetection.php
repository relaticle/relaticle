<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Carbon\CarbonInterface;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\InboundCoverage;

final readonly class ReplyDetection
{
    // Twice the mailbox sync interval in bootstrap/app.php (email:incremental-sync, every five minutes).
    public const int STALE_AFTER_MINUTES = 10;

    public const string WORKING = 'working';

    public const string WAITING = 'waiting';

    public const string GAP = 'gap';

    public const string STALE = 'sync_stale';

    /** @var array<string, string> */
    private const array RECOVERY = [
        InboundCoverage::INACTIVE => 'reconnect',
        InboundCoverage::INBOUND_OFF => 'sync_on',
        InboundCoverage::IMPORTING => 'wait',
    ];

    public function __construct(
        public string $state,
        public ?string $reason = null,
        public ?CarbonInterface $since = null,
        public ?string $action = null,
        public string $seen = '',
    ) {}

    public static function of(?ConnectedAccount $mailbox): self
    {
        if (! $mailbox instanceof ConnectedAccount) {
            return new self(self::GAP, 'sync_'.InboundCoverage::INACTIVE, action: 'reconnect');
        }

        $inbound = InboundCoverage::state($mailbox);
        if ($inbound->gap !== null) {
            return new self(self::GAP, "sync_$inbound->gap", $inbound->gapSince, self::RECOVERY[$inbound->gap] ?? 'confirm', $inbound->seen);
        }
        if (! $inbound->coveredAt instanceof CarbonInterface || $inbound->coveredAt->lessThanOrEqualTo(now()->subMinutes(self::STALE_AFTER_MINUTES))) {
            return new self(self::WAITING, self::STALE, $inbound->coveredAt);
        }

        return new self(self::WORKING, since: $inbound->coveredAt);
    }

    public function coversSince(?CarbonInterface $moment): bool
    {
        return $this->state === self::WORKING && (! $moment instanceof CarbonInterface || $this->since?->greaterThan($moment) === true);
    }
}
