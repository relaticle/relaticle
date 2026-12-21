<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Jobs;

use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Relaticle\Enrichment\Actions\EnrichAsOwner;
use Relaticle\Enrichment\Enums\EnrichmentKind;

final class EnrichNewRecord implements ShouldQueue
{
    use Queueable;

    /** @param  list<string>  $recordIds */
    public function __construct(
        private readonly EnrichmentKind $kind,
        private readonly array $recordIds,
        private readonly string $workspaceId,
    ) {
        $this->onQueue('enrichment');
    }

    public function handle(EnrichAsOwner $enrich): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        if ($workspace instanceof Workspace) {
            $enrich->execute($workspace, $this->kind, $this->recordIds);
        }
    }
}
