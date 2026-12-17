<?php

declare(strict_types=1);

namespace Relaticle\Chat\Models;

use App\Models\Concerns\HasWorkspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Chat\Enums\AiCreditType;

/**
 * @property string $id
 * @property string $workspace_id
 * @property int $credits_remaining
 * @property int $credits_used
 * @property int $purchased_credits
 * @property CarbonImmutable $period_starts_at
 * @property CarbonImmutable $period_ends_at
 */
#[Fillable([
    'workspace_id',
    'credits_remaining',
    'credits_used',
    'purchased_credits',
    'period_starts_at',
    'period_ends_at',
])]
final class AiCreditBalance extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasUlids;
    use HasWorkspace;

    public function cappedTrialBalance(int $allowance): int
    {
        [$grant, $delta] = $this->administratorCredits();

        return min($this->credits_remaining, $this->purchased_credits + max(0, ($grant ?? $allowance) + $delta - $this->credits_used));
    }

    public function receivedAllowance(int $allowance): bool
    {
        [$grant, $delta] = $this->administratorCredits();

        return ($grant ?? 0) >= $allowance || $this->credits_remaining + $this->credits_used - $this->purchased_credits - $delta >= $allowance;
    }

    /** @return array{?int, int} */
    private function administratorCredits(): array
    {
        $adjustments = AiCreditTransaction::query()
            ->where('workspace_id', $this->workspace_id)
            ->where('type', AiCreditType::Adjustment)->latest()->orderByDesc('id')->cursor();

        $delta = 0;
        foreach ($adjustments as $adjustment) {
            $metadata = $adjustment->metadata;
            if (($metadata['action'] ?? null) === 'reset_period' && ! ($metadata['carried_trial_usage'] ?? false)) {
                return [isset($metadata['sysadmin_id'], $metadata['allowance_granted']) ? (int) $metadata['allowance_granted'] : null, $delta];
            }

            if (isset($metadata['sysadmin_id'])) {
                $delta += (int) ($metadata['delta'] ?? 0);
            }
        }

        return [null, $delta];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'credits_remaining' => 'integer',
            'credits_used' => 'integer',
            'purchased_credits' => 'integer',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
        ];
    }
}
