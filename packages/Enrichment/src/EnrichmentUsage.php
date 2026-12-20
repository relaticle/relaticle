<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use Illuminate\Support\Facades\DB;

final readonly class EnrichmentUsage
{
    public string $month;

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
        $used = DB::table('linkedin_usage')->where(['workspace_id' => $this->workspaceId, 'month' => $this->month])->value('attempts');

        return max(0, $this->allowance - (int) $used);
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

    public static function release(string $enrichmentId): bool
    {
        // The row gives its month up in the same statement, so a second caller finds nothing left to return.
        // RETURNING reads the row after the update, so the month it held comes from the joined copy.
        return DB::affectingStatement(
            'with freed as (update enrichments set reserved_month = null from enrichments held '.
            'where enrichments.id = ? and held.id = enrichments.id and enrichments.reserved_month is not null '.
            'returning held.workspace_id, held.reserved_month) '.
            'update linkedin_usage set attempts = linkedin_usage.attempts - 1 from freed '.
            'where linkedin_usage.workspace_id = freed.workspace_id and linkedin_usage.month = freed.reserved_month '.
            'and linkedin_usage.attempts > 0',
            [$enrichmentId],
        ) === 1;
    }
}
