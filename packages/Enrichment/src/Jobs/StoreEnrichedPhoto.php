<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Jobs;

use App\Models\Company;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Support\Workspaces\BindWorkspace;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Actions\StoreEnrichedImage;
use Relaticle\Enrichment\Models\Enrichment;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

#[Tries(1)]
#[Timeout(60)]
#[UniqueFor(600)]
final class StoreEnrichedPhoto implements ShouldBeEncrypted, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $enrichmentId,
        private readonly string $workspaceId,
        private readonly string $candidateId,
        private readonly string $url,
        private readonly string $target = 'photo',
    ) {}

    /** @return list<BindWorkspace> */
    public function middleware(): array
    {
        return [new BindWorkspace($this->workspaceId)];
    }

    public function uniqueId(): string
    {
        return "{$this->enrichmentId}:{$this->target}";
    }

    public function handle(StoreEnrichedImage $images): void
    {
        $row = $this->row()->first();
        if (! $row instanceof Enrichment || ! array_any($row->written ?? [], $this->pending(...))) {
            return;
        }

        $stored = null;
        $collection = Enrichment::IMAGES[$this->target]->value;
        try {
            $record = $row->kind->model()::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspaceId)->find($row->record_id);
            if (($record instanceof People || $record instanceof Company) && ! $record->hasMedia($collection) && $images->execute($record, $collection, $this->url)) {
                $stored = $record->load('media')->getMedia($collection)->last();
            }
        } finally {
            $this->finish($stored);
        }
    }

    private function finish(?Media $stored): void
    {
        $claimed = DB::transaction(function () use ($stored): bool {
            $row = $this->row()->lockForUpdate()->first();
            $written = $row instanceof Enrichment ? $row->written ?? [] : [];
            if (! $row instanceof Enrichment || ! array_any($written, $this->pending(...))) {
                return false;
            }

            $kept = [];
            foreach ($written as $entry) {
                if (! $this->pending($entry)) {
                    $kept[] = $entry;
                } elseif ($stored instanceof Media) {
                    $kept[] = [...$entry, 'after' => $stored->uuid];
                }
            }

            $row->update(['written' => $kept ?: null]);

            return true;
        });

        if (! $claimed) {
            $stored?->delete();
        }
    }

    /** @param array<string, mixed> $entry */
    private function pending(array $entry): bool
    {
        return $entry['target'] === $this->target && $entry['after'] === null && $entry['candidate'] === $this->candidateId;
    }

    /** @return Builder<Enrichment> */
    private function row(): Builder
    {
        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $this->workspaceId)
            ->whereKey($this->enrichmentId);
    }
}
