<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Relaticle\Enrichment\Actions\RefreshEnrichments;
use Relaticle\Enrichment\Models\Enrichment;

#[Description('Look up again every matched person and company whose last lookup is over six months old, inside the allowance')]
#[Signature('enrichment:refresh')]
final class RefreshEnrichmentsCommand extends Command
{
    public function handle(RefreshEnrichments $refresh): void
    {
        $queued = 0;
        $due = Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->refreshDue()->select('workspace_id');
        Workspace::query()->whereIn('id', $due)->has('owner')->eachById(function (Workspace $workspace) use ($refresh, &$queued): void {
            $queued += $refresh->execute($workspace);
        });

        $this->info("Queued {$queued} refresh(es).");
    }
}
