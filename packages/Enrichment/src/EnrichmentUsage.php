<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EnrichmentUsage
{
    private string $month;

    private function __construct(private string $workspaceId, private int $allowance)
    {
        $this->month = today('UTC')->startOfMonth()->toDateString();
    }

    public static function for(string $workspaceId): self
    {
        return new self($workspaceId, EnrichmentGate::allowance($workspaceId));
    }

    public function remaining(): int
    {
        return max(0, $this->allowance - (int) $this->month()->value('attempts'));
    }

    public function reserve(): bool
    {
        if ($this->allowance < 1) {
            return false;
        }

        // One statement, so two runs cannot both take the last match. Nothing reads spend_day, and it refuses null.
        return DB::affectingStatement(
            'insert into linkedin_usage (workspace_id, month, spend_day, attempts) values (?, ?, ?, 1) '.
            'on conflict (workspace_id, month) do update set attempts = linkedin_usage.attempts + 1 '.
            'where linkedin_usage.attempts < ?',
            [$this->workspaceId, $this->month, $this->month, $this->allowance],
        ) === 1;
    }

    public function release(): void
    {
        $this->month()->where('attempts', '>', 0)->decrement('attempts');
    }

    private function month(): Builder
    {
        return DB::table('linkedin_usage')->where(['workspace_id' => $this->workspaceId, 'month' => $this->month]);
    }
}
