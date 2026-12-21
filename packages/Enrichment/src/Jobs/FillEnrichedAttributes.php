<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Jobs;

use App\Models\Scopes\WorkspaceScope;
use App\Support\Workspaces\BindWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Models\Enrichment;

#[Tries(2)]
#[Timeout(280)]
final class FillEnrichedAttributes implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $workspaceId)
    {
        $this->onQueue('imports');
    }

    /** @return list<BindWorkspace> */
    public function middleware(): array
    {
        return [new BindWorkspace($this->workspaceId)];
    }

    public function handle(FillMappedAttributes $fill): void
    {
        Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $this->workspaceId)->lookups()->whereNotNull('profile')
            ->lazyById()
            ->each(function (Enrichment $row) use ($fill): void {
                $record = $row->kind->model()::query()->withoutGlobalScope(WorkspaceScope::class)
                    ->where('workspace_id', $this->workspaceId)->whereKey($row->record_id)->first();
                if ($record instanceof Model) {
                    $fill->execute($row, $record);
                }
            });
    }
}
