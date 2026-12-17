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

    public function __construct(private string $workspace, private int $allowance)
    {
        $this->day = today('UTC');
    }

    public function exhausted(): bool
    {
        return $this->month()->value('attempts') >= $this->allowance;
    }

    /** @param Closure(): void $authorize */
    public function reserve(bool $first, Closure $authorize): void
    {
        DB::transaction(function () use ($first, $authorize): void {
            // Nothing reads spend_day any more, and the column still refuses null.
            DB::table('linkedin_usage')->insertOrIgnore([...$this->key(), 'spend_day' => $this->day->toDateString()]);
            $row = $this->month()->lockForUpdate()->firstOrFail();
            throw_if($first && $row->attempts >= $this->allowance, DomainException::class, 'limit');

            // Permission can change while another lookup holds the monthly row.
            $authorize();
            throw_unless($this->day->isSameDay(today('UTC')), DomainException::class, 'failed');
            $this->month()->update(['attempts' => $row->attempts + (int) $first]);
        });
    }

    public function release(): void
    {
        $this->month()->where('attempts', '>', 0)->decrement('attempts');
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
