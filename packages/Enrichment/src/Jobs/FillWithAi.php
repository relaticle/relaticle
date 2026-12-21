<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Jobs;

use App\Models\CustomAttribute;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\Workspaces\BindWorkspace;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;
use Throwable;

#[Tries(1)]
#[Timeout(120)]
final class FillWithAi implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $enrichmentId, private readonly string $workspaceId, private readonly int $attempt)
    {
        $this->onQueue('imports');
    }

    /** @return list<BindWorkspace> */
    public function middleware(): array
    {
        return [new BindWorkspace($this->workspaceId)];
    }

    public function handle(AttributesAutofill $autofill): void
    {
        if ($this->row()->where('status', EnrichmentStatus::Queued)->where('attempt', $this->attempt)->update(['status' => EnrichmentStatus::Running]) !== 1) {
            // Deleting the attribute or the record removes its row, and the hold goes back under the attempt it was taken for.
            if (! $this->row()->exists()) {
                $autofill->releaseAttempt($this->workspaceId, $this->enrichmentId, $this->attempt);
            }

            return;
        }

        $row = $this->row()->firstOrFail();
        $attribute = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspaceId)->find($row->custom_attribute_id);
        $model = Relation::getMorphedModel($row->record_type);
        $record = $model !== null && is_subclass_of($model, Model::class) ? $model::query()->find($row->record_id) : null;
        $actor = $row->requested_by === null ? null : User::query()->find($row->requested_by);

        // A setting switched off while the row waited ends it quietly, so nothing is written and nobody is told.
        $refusal = match (true) {
            ! $attribute instanceof CustomAttribute || ! AttributesAutofill::fills($attribute)
                || $attribute->entity_type !== $row->record_type || ! AttributesAutofill::allowed($this->workspaceId) => 'stale',
            ! $record instanceof Model => 'record_missing',
            ! $actor instanceof User || $actor->cannot('update', $record) => 'forbidden',
            default => null,
        };
        if ($refusal !== null) {
            $autofill->release($row);
            $this->settle(['status' => EnrichmentStatus::Failed, 'error' => $refusal]);

            return;
        }

        try {
            $this->settle(resolve(CurrentWorkspace::class)->within($this->workspaceId, fn (): array => $autofill->fill($row, $record, $attribute, $actor)));
        } catch (Throwable $error) {
            report($error);
            $autofill->release($row);
            $this->settle(['status' => EnrichmentStatus::Failed, 'error' => 'failed']);
        }
    }

    // A release after a charge is a no-op, because both write the same resolution key.
    public function failed(Throwable $error): void
    {
        resolve(AttributesAutofill::class)->releaseAttempt($this->workspaceId, $this->enrichmentId, $this->attempt);

        $this->row()
            ->whereIn('status', [EnrichmentStatus::Queued, EnrichmentStatus::Running])
            ->where('attempt', $this->attempt)
            ->update(['status' => EnrichmentStatus::Failed, 'error' => 'failed']);
    }

    /** @param array<string, mixed> $attributes */
    private function settle(array $attributes): void
    {
        $this->row()
            ->where('status', EnrichmentStatus::Running)
            ->where('attempt', $this->attempt)
            ->update($attributes);
    }

    /** @return Builder<Enrichment> */
    private function row(): Builder
    {
        // Laravel calls failed() outside the job middleware, where no workspace is bound.
        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $this->workspaceId)
            ->where('kind', EnrichmentKind::AttributesAutofill)
            ->whereKey($this->enrichmentId);
    }
}
