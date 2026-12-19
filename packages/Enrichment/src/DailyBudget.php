<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class DailyBudget
{
    private string $day;

    public function __construct()
    {
        $this->day = today('UTC')->toDateString();
    }

    public function exhausted(int $capMicro): bool
    {
        return $capMicro > 0 && (int) $this->today()->value('spent_micro') >= $capMicro;
    }

    public function reserve(int $micro, int $capMicro): bool
    {
        DB::table('enrichment_spend')->insertOrIgnore(['day' => $this->day]);

        return $this->today()->where('spent_micro', '<=', $capMicro - $micro)->increment('spent_micro', $micro) === 1;
    }

    public function settle(int $reserved, int $charged): void
    {
        if ($reserved !== $charged) {
            $this->today()->increment('spent_micro', $charged - $reserved);
        }
    }

    private function today(): Builder
    {
        return DB::table('enrichment_spend')->where('day', $this->day);
    }
}
