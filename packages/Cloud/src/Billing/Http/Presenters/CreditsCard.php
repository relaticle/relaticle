<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Billing\Http\Presenters;

use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Models\Workspace;
use Illuminate\Support\Number;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Billing\Queries\CreditGrantsQuery;

/**
 * The AI credits a workspace has left, in words.
 */
final readonly class CreditsCard
{
    public function __construct(private CreditService $credits, private Entitlements $entitlements, private CreditGrantsQuery $grants) {}

    /**
     * @return array{available: string, meter: array{percent: int, text: string}|null, elsewhere: ?string, total: ?string, hint: ?string, purchased: ?string}|null
     */
    public function of(Workspace $workspace): ?array
    {
        $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();

        if (! $balance instanceof AiCreditBalance) {
            return null;
        }

        $allowance = $this->credits->allowanceFor($workspace);
        $used = $balance->credits_used;
        $isAwaitingPayment = $workspace->currentPlan() instanceof Plan && ! $this->entitlements->hasPremiumAi($workspace);
        $isElsewhere = $isAwaitingPayment && $allowance === 0;

        return [
            'available' => (string) Number::format($balance->credits_remaining),
            'meter' => $isElsewhere ? null : $this->meter($used, $allowance, $isAwaitingPayment),
            'elsewhere' => $isElsewhere ? $this->elsewhere($workspace) : null,
            'total' => ! $isElsewhere && $used > $allowance ? (string) __('cloud::billing.usage.total_used', ['credits' => Number::format($used)]) : null,
            'hint' => match (true) {
                $isElsewhere => null,
                $isAwaitingPayment => (string) __('cloud::billing.usage.awaiting_payment'),
                default => (string) __('cloud::billing.usage.resets', ['date' => $balance->period_ends_at->isoFormat('ll')]),
            },
            'purchased' => $balance->purchased_credits > 0
                ? (string) __('cloud::billing.packs.balance_split', ['purchased' => Number::format($balance->purchased_credits)])
                : null,
        ];
    }

    /**
     * @return array{percent: int, text: string}
     */
    private function meter(int $used, int $allowance, bool $isAwaitingPayment): array
    {
        return [
            'percent' => $allowance > 0 ? min(100, (int) round($used / $allowance * 100)) : 0,
            'text' => __($isAwaitingPayment ? 'cloud::billing.usage.trial_used' : 'cloud::billing.usage.monthly_used', [
                'used' => Number::format(min($used, $allowance)),
                'allowance' => Number::format($allowance),
            ]),
        ];
    }

    private function elsewhere(Workspace $workspace): string
    {
        $holder = $this->grants->trialWorkspaceName($workspace);

        return $holder === null
            ? __('cloud::billing.usage.budget_elsewhere_deleted')
            : __('cloud::billing.usage.budget_elsewhere', ['workspace' => $holder]);
    }
}
