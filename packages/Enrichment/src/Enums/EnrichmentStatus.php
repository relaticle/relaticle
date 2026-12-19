<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

enum EnrichmentStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Applied = 'applied';
    case NoMatch = 'no_match';
    case Failed = 'failed';
    case Restricted = 'restricted';
    case Expired = 'expired';

    public function runnable(): bool
    {
        return in_array($this, [self::Failed, self::Expired], true);
    }

    public function runnableAgain(): bool
    {
        return $this->runnable() || in_array($this, [self::NoMatch, self::Applied], true);
    }

    public function inFlight(): bool
    {
        return in_array($this, [self::Queued, self::Running], true);
    }
}
