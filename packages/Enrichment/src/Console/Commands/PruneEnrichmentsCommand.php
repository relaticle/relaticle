<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Console\Commands;

use App\Models\Scopes\WorkspaceScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Relaticle\Enrichment\Models\Enrichment;

#[Description('Clear stored profiles a year after their lookup')]
#[Signature('enrichment:prune')]
final class PruneEnrichmentsCommand extends Command
{
    private const int PROFILE_MONTHS = 12;

    public function handle(): void
    {
        $cleared = $this->each(
            $this->rows()->whereNotNull('profile')->where('looked_up_at', '<', now()->subMonths(self::PROFILE_MONTHS)),
            ['profile' => null],
        );

        $this->info("Cleared {$cleared} stored profile(s).");
    }

    /**
     * @param  Builder<Enrichment>  $due
     * @param  array<string, mixed>  $values
     */
    private function each(Builder $due, array $values): int
    {
        $changed = 0;
        $due->chunkById(500, static function (Collection $rows) use ($due, $values, &$changed): void {
            // The update repeats the due conditions, so a profile a lookup just stored is kept.
            $changed += $due->clone()->whereKey($rows->modelKeys())->update($values);
        });

        return $changed;
    }

    /** @return Builder<Enrichment> */
    private function rows(): Builder
    {
        return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->select(['id', 'workspace_id']);
    }
}
