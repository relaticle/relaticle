<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use Carbon\CarbonImmutable;
use Closure;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class LinkedInUsage
{
    private CarbonImmutable $day;

    public function __construct(private string $workspace, private int $allowance, private int $dailyLimit = 0)
    {
        $this->day = today('UTC');
    }

    public function exhausted(): bool
    {
        return $this->month()->value('attempts') >= $this->allowance;
    }

    /** @param Closure(): void $authorize */
    public function reserve(int $micro, bool $first, Closure $authorize): void
    {
        DB::transaction(function () use ($micro, $first, $authorize): void {
            $day = $this->day->toDateString();
            DB::table('linkedin_usage')->insertOrIgnore([...$this->key(), 'spend_day' => $day]);
            $row = $this->month()->lockForUpdate()->firstOrFail();
            throw_if($first && $row->attempts >= $this->allowance, DomainException::class, 'limit');

            $spent = $row->spend_day === $day ? $row->spent_micro : 0;
            throw_if($spent + $micro > $this->dailyLimit, DomainException::class, 'budget');

            // Permission can change while another lookup holds the monthly row.
            $authorize();
            throw_unless($this->day->isSameDay(today('UTC')), DomainException::class, 'failed');
            $this->month()->update([
                'attempts' => $row->attempts + (int) $first,
                'spend_day' => $day,
                'spent_micro' => $spent + $micro,
            ]);
        });
    }

    public function settle(int $reserved, int $charged): void
    {
        if ($reserved !== $charged) {
            $this->month()->where('spend_day', $this->day->toDateString())->increment('spent_micro', $charged - $reserved);
        }

        throw_if($charged > $reserved, DomainException::class, 'budget');
    }

    private function month(): Builder
    {
        return DB::table('linkedin_usage')->where($this->key());
    }

    /** @return array<string, string> */
    private function key(): array
    {
        return [
            'workspace_id' => $this->workspace,
            'month' => $this->day->startOfMonth()->toDateString(),
        ];
    }
}
