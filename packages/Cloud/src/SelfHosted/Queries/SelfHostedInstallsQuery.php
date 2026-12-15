<?php

declare(strict_types=1);

namespace Relaticle\Cloud\SelfHosted\Queries;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\Cloud\SelfHosted\Models\SelfHostedPing;

final readonly class SelfHostedInstallsQuery
{
    /**
     * @return array{ever: int, active_before: int, new: int, quiet: int, versions: array<string, int>}
     */
    public function summary(CarbonImmutable $today): array
    {
        $weekStart = $today->subDays(6)->toDateString();

        return [
            'ever' => SelfHostedPing::query()->distinct()->count('instance_id'),
            'active_before' => SelfHostedPing::query()
                ->whereBetween('date', [$today->subDays(13)->toDateString(), $today->subDays(7)->toDateString()])
                ->distinct()
                ->count('instance_id'),
            'new' => SelfHostedPing::query()
                ->where('date', '>=', $weekStart)
                ->whereNotExists(fn (Builder $earlier): Builder => $earlier
                    ->from('self_hosted_pings', 'earlier')
                    ->whereColumn('earlier.instance_id', 'self_hosted_pings.instance_id')
                    ->where('earlier.date', '<', $weekStart))
                ->distinct()
                ->count('instance_id'),
            'quiet' => DB::query()
                ->fromSub(SelfHostedPing::query()
                    ->toBase()
                    ->select('instance_id')
                    ->where('date', '>=', $today->subDays(30)->toDateString())
                    ->groupBy('instance_id')
                    ->havingRaw('max(date) <= ?', [$today->subDays(7)->toDateString()]), 'instances')
                ->count(),
            'versions' => $this->versions($weekStart),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function versions(string $weekStart): array
    {
        $latest = SelfHostedPing::query()
            ->toBase()
            ->select(['instance_id', 'version'])
            ->distinct('instance_id')
            ->where('date', '>=', $weekStart)
            ->orderBy('instance_id')
            ->orderByDesc('date');

        return DB::query()
            ->fromSub($latest, 'latest')
            ->select('version')
            ->selectRaw('count(*) as installs')
            ->groupBy('version')
            ->pluck('installs', 'version')
            ->map(fn (mixed $installs): int => (int) $installs)
            ->sortKeysUsing(fn (string $a, string $b): int => version_compare($b, $a))
            ->all();
    }
}
