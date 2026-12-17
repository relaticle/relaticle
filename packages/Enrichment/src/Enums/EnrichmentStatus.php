<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

enum EnrichmentStatus: string
{
    case Pending = 'pending';
    case Queued = 'queued';
    case Running = 'running';
    case Review = 'review';
    case Applied = 'applied';
    case Dismissed = 'dismissed';
    case NoMatch = 'no_match';
    case Failed = 'failed';
    case Restricted = 'restricted';
    case Expired = 'expired';

    public function runnable(): bool
    {
        return in_array($this, [self::Pending, self::Failed, self::Expired], true);
    }

    public function runnableAgain(): bool
    {
        return $this->runnable() || in_array($this, [self::Dismissed, self::NoMatch, self::Applied], true);
    }

    public function inFlight(): bool
    {
        return in_array($this, [self::Queued, self::Running], true);
    }
}
