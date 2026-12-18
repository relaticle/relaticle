<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Models\Scopes\WorkspaceScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;

#[Description('Clear stored profiles a year after their lookup and expire reviews left waiting for 30 days')]
#[Signature('enrichment:prune')]
final class PruneEnrichmentsCommand extends Command
{
    private const int PROFILE_MONTHS = 12;

    private const int REVIEW_DAYS = 30;

    public function handle(): void
    {
        $cleared = $this->each(
            $this->rows()->whereNotNull('profile')->where('looked_up_at', '<', now()->subMonths(self::PROFILE_MONTHS)),
            ['profile' => null],
        );
        $expired = $this->each(
            $this->rows()->where('status', EnrichmentStatus::Review)->where('looked_up_at', '<', now()->subDays(self::REVIEW_DAYS)),
            ['status' => EnrichmentStatus::Expired, 'candidates' => null],
        );

        $this->info("Cleared {$cleared} stored profile(s) and expired {$expired} review(s).");
    }

    /**
     * @param  Builder<Enrichment>  $due
     * @param  array<string, mixed>  $values
     */
    private function each(Builder $due, array $values): int
    {
        $changed = 0;
        $due->eachById(function (Enrichment $row) use ($due, $values, &$changed): void {
            // The update repeats the due conditions, so a row a member just applied keeps its candidates.
            $changed += $due->clone()->where('workspace_id', $row->workspace_id)->whereKey($row->id)->update($values);
        });

        return $changed;
    }

    /** @return Builder<Enrichment> */
    private function rows(): Builder
    {
        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->select(['id', 'workspace_id']);
    }
}
