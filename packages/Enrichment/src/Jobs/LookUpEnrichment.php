<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Jobs;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\Workspaces\BindWorkspace;
use DomainException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Data\LookupOutcome;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Exceptions\AnswerLost;
use Relaticle\Enrichment\Exceptions\BudgetSpent;
use Relaticle\Enrichment\Exceptions\RateLimited;
use Relaticle\Enrichment\Models\Enrichment;
use Throwable;
use UnexpectedValueException;

#[Tries(1)]
#[Timeout(180)]
final class LookUpEnrichment implements ShouldQueue
{
    use Queueable;

    private const int HTTP_DEADLINE_SECONDS = 150;

    public function __construct(private readonly string $enrichmentId, private readonly string $workspaceId)
    {
        $this->onQueue('imports');
    }

    /** @return list<BindWorkspace> */
    public function middleware(): array
    {
        return [new BindWorkspace($this->workspaceId)];
    }

    public function handle(): void
    {
        if ($this->row()->where('status', EnrichmentStatus::Queued)->update(['status' => EnrichmentStatus::Running]) !== 1) {
            return;
        }

        $row = $this->row()->firstOrFail();
        $actor = $row->requested_by === null ? null : User::query()->find($row->requested_by);
        $record = $row->kind->model()::query()->find($row->record_id);
        if (! $record instanceof Model) {
            $row->update(['status' => EnrichmentStatus::Failed, 'error' => 'record_missing']);

            return;
        }

        if (! $actor instanceof User || ! EnrichmentAccess::offered($actor, $row->workspace_id) || $actor->cannot('update', $record)) {
            $row->update(['status' => EnrichmentStatus::Failed, 'error' => 'forbidden']);

            return;
        }

        $kind = $row->kind->handler();
        $inputs = $kind->inputs($actor, $record);
        if (! $inputs instanceof LookupInputs || $inputs->fingerprint() !== $row->inputs_fingerprint) {
            $row->update(['status' => EnrichmentStatus::Failed, 'error' => $inputs instanceof LookupInputs ? 'stale' : 'not_eligible']);

            return;
        }

        try {
            $this->finish($row, $kind->lookup($row, $record, $inputs, hrtime(true) + self::HTTP_DEADLINE_SECONDS * 1_000_000_000));
        } catch (RateLimited) {
            $row->update(['status' => EnrichmentStatus::Queued, 'error' => 'rate_limited']);
        } catch (AnswerLost) {
            $row->update(['status' => EnrichmentStatus::Failed, 'error' => 'failed', 'attempt' => $row->attempt + 1]);
        } catch (ConnectionException|UnexpectedValueException) {
            $row->update(['status' => EnrichmentStatus::Failed, 'error' => 'failed']);
        } catch (DomainException $error) {
            $row->update($this->refused($error));
        }
    }

    public function failed(Throwable $error): void
    {
        $this->row()->where('status', EnrichmentStatus::Running)->update(['status' => EnrichmentStatus::Failed, 'error' => 'failed']);
    }

    private function finish(Enrichment $row, LookupOutcome $outcome): void
    {
        $row->update([
            'status' => $outcome->status,
            'candidates' => array_map(static fn (Candidate $candidate): array => $candidate->toArray(), $outcome->candidates) ?: null,
            'error' => null,
            'looked_up_at' => now(),
        ]);
    }

    /** @return array{status: EnrichmentStatus, error: string} */
    private function refused(DomainException $error): array
    {
        return match (true) {
            $error instanceof BudgetSpent, $error->getMessage() === 'budget' => ['status' => EnrichmentStatus::Queued, 'error' => 'budget'],
            $error->getMessage() === 'restricted' => ['status' => EnrichmentStatus::Restricted, 'error' => 'restricted'],
            $error->getMessage() === 'limit' => ['status' => EnrichmentStatus::Pending, 'error' => 'allowance'],
            default => ['status' => EnrichmentStatus::Failed, 'error' => $error->getMessage()],
        };
    }

    /** @return Builder<Enrichment> */
    private function row(): Builder
    {
        // Laravel calls failed() outside the job middleware, where no workspace is bound.
        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $this->workspaceId)
            ->whereKey($this->enrichmentId);
    }
}
