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
     * @return array{active_before: int, new: int, quiet: int, versions: array<string, int>}
     */
    public function summary(CarbonImmutable $today): array
    {
        $weekStart = $today->subDays(6)->toDateString();

        return [
            'active_before' => SelfHostedPing::query()
                ->whereBetween('date', [$today->subDays(13)->toDateString(), $today->subDays(7)->toDateString()])
                ->distinct()
                ->count('instance_id'),
            'new' => $this->countInstances(fn (Builder $query): Builder => $query->havingRaw('min(date) >= ?', [$weekStart])),
            'quiet' => $this->countInstances(fn (Builder $query): Builder => $query->havingRaw('max(date) between ? and ?', [
                $today->subDays(30)->toDateString(),
                $today->subDays(7)->toDateString(),
            ])),
            'versions' => $this->versions($weekStart),
        ];
    }

    /**
     * @param  callable(Builder): Builder  $having
     */
    private function countInstances(callable $having): int
    {
        return DB::query()
            ->fromSub($having(SelfHostedPing::query()->toBase()->select('instance_id')->groupBy('instance_id')), 'instances')
            ->count();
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
