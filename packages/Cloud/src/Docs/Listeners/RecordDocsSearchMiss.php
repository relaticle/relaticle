<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Listeners;

use Relaticle\Cloud\Docs\Actions\RecordDocsSearchGap;
use Relaticle\Documentation\Events\DocsSearchMissed;

final readonly class RecordDocsSearchMiss
{
    public function __construct(private RecordDocsSearchGap $recordGap) {}

    public function handle(DocsSearchMissed $event): void
    {
        // A gap is only a measurement: a failed write must never break the Rela or MCP search that missed.
        rescue(function () use ($event): void {
            $this->recordGap->execute($event->query, $event->source, $event->locale);
        }, report: true);
    }
}
