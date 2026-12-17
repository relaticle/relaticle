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
use Illuminate\Support\Facades\DB;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\EnrichmentUsage;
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
            $this->settle(['status' => EnrichmentStatus::Failed, 'error' => 'record_missing']);

            return;
        }

        if (! $actor instanceof User || ! EnrichmentAccess::offered($actor, $row->workspace_id) || $actor->cannot('update', $record)) {
            $this->settle(['status' => EnrichmentStatus::Failed, 'error' => 'forbidden']);

            return;
        }

        $kind = $row->kind->handler();
        $inputs = $kind->inputs($actor, $record);
        if (! $inputs instanceof LookupInputs || $inputs->fingerprint() !== $row->inputs_fingerprint) {
            $this->settle(['status' => EnrichmentStatus::Failed, 'error' => $inputs instanceof LookupInputs ? 'stale' : 'not_eligible']);

            return;
        }

        try {
            $outcome = $kind->lookup($row, $record, $inputs, hrtime(true) + self::HTTP_DEADLINE_SECONDS * 1_000_000_000);
            $this->settle([
                'status' => $outcome->status,
                'candidates' => array_map(static fn (Candidate $candidate): array => $candidate->toArray(), $outcome->candidates) ?: null,
                'error' => null,
                'looked_up_at' => now(),
            ], $outcome->matched);
        } catch (RateLimited) {
            $this->settle(['status' => EnrichmentStatus::Queued, 'error' => 'rate_limited']);
        } catch (AnswerLost) {
            $this->settle(['status' => EnrichmentStatus::Failed, 'error' => 'failed', 'attempt' => $row->attempt + 1]);
        } catch (ConnectionException|UnexpectedValueException) {
            $this->settle(['status' => EnrichmentStatus::Failed, 'error' => 'failed']);
        } catch (DomainException $error) {
            $this->settle($this->refused($error));
        }
    }

    public function failed(Throwable $error): void
    {
        $this->settle(['status' => EnrichmentStatus::Failed, 'error' => 'failed']);
    }

    /** @param array<string, mixed> $attributes */
    private function settle(array $attributes, bool $matched = false): void
    {
        DB::transaction(function () use ($attributes, $matched): void {
            // A row that is no longer running belongs to the sweep or to a later run, and this job leaves it alone.
            $row = $this->row()->where('status', EnrichmentStatus::Running)->lockForUpdate()->first();
            if (! $row instanceof Enrichment) {
                return;
            }

            // A match keeps its count and drops the claim. A row that returns to the queue keeps both.
            $row->update([...$attributes, ...($matched ? ['reserved_month' => null] : [])]);
            if (! $matched && $attributes['status'] !== EnrichmentStatus::Queued) {
                EnrichmentUsage::release($row->id);
            }
        });
    }

    /** @return array{status: EnrichmentStatus, error: string} */
    private function refused(DomainException $error): array
    {
        return match (true) {
            $error instanceof BudgetSpent, $error->getMessage() === 'budget' => ['status' => EnrichmentStatus::Queued, 'error' => 'budget'],
            $error->getMessage() === 'restricted' => ['status' => EnrichmentStatus::Restricted, 'error' => 'restricted'],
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
