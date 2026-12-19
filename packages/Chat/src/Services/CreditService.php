<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use App\Actions\Chat\SeedWorkspaceCreditBalance;
use App\Contracts\Entitlements;
use App\Enums\Plan;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Ai;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Cashier\Subscription;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\RefundCause;
use Relaticle\Chat\Enums\WebAccess;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;

final readonly class CreditService
{
    public function __construct(private ModelRegistry $registry, private CreditPeriodResolver $periods, private Entitlements $entitlements) {}

    public function hasCredits(Workspace $workspace): bool
    {
        $balance = $this->ensureBalance($workspace);

        return $balance->credits_remaining > 0;
    }

    /**
     * Atomically reserve one credit up-front. Prevents concurrent requests from
     * bypassing a non-atomic credit gate when the workspace has a small balance.
     *
     * With a $reservationKey ("reserve-{turnId}") the reservation is journaled
     * as a ledger row and becomes idempotent: a retried job (e.g. released by
     * WithoutOverlapping before handle() ran) re-calls this and gets `true`
     * without decrementing twice. The row also lets the orphan sweeper refund
     * reservations whose turn crashed between reserve and settle (R2).
     */
    public function reserveCredit(Workspace $workspace, ?string $reservationKey = null, ?string $conversationId = null, ?string $userId = null, int $credits = 1): bool
    {
        if (! $this->entitlements->metersCredits($workspace) || $credits < 1) {
            return true;
        }

        $this->ensureBalance($workspace);

        return DB::transaction(function () use ($workspace, $reservationKey, $conversationId, $userId, $credits): bool {
            $balance = AiCreditBalance::query()
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            if ($this->isRecorded($workspace, $reservationKey)) {
                return true;
            }

            if (! $balance instanceof AiCreditBalance || $balance->credits_remaining < $credits) {
                return false;
            }

            $newRemaining = $balance->credits_remaining - $credits;

            $balance->update([
                'credits_remaining' => $newRemaining,
                'credits_used' => $balance->credits_used + $credits,
                'purchased_credits' => $this->purchasedAfter($balance, $newRemaining),
            ]);

            if ($reservationKey !== null) {
                AiCreditTransaction::query()->insertOrIgnore([
                    'id' => (string) Str::ulid(),
                    'workspace_id' => $workspace->getKey(),
                    'user_id' => $userId,
                    'conversation_id' => $conversationId,
                    'idempotency_key' => $reservationKey,
                    'type' => AiCreditType::Reservation->value,
                    'model' => 'system',
                    'input_tokens' => 0,
                    'output_tokens' => 0,
                    'credits_charged' => $credits,
                    'metadata' => json_encode(['reason' => 'upfront_reservation'], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }

            return true;
        });
    }

    /**
     * Refund a reserved credit. Only valid before the model produced billable
     * work. Idempotent on $resolutionKey and mutually exclusive with settlement
     * (both write the same unique key).
     */
    public function refundReservation(Workspace $workspace, RefundCause $cause, int $credits = 1, string $resolutionKey = '', ?string $conversationId = null): void
    {
        if (! $this->entitlements->metersCredits($workspace)) {
            return;
        }

        $this->recordResolution(
            workspace: $workspace,
            resolutionKey: $resolutionKey,
            type: AiCreditType::Refund,
            model: 'system',
            inputTokens: 0,
            outputTokens: 0,
            creditsCharged: $credits,
            remainingDelta: $credits,
            usedDelta: -$credits,
            userId: null,
            conversationId: $conversationId,
            metadata: ['reason' => 'reservation_refund', 'cause' => $cause->value],
        );
    }

    public function reservedCredits(Workspace $workspace, string $reservationKey): int
    {
        return (int) AiCreditTransaction::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $reservationKey)
            ->where('type', AiCreditType::Reservation->value)
            ->value('credits_charged');
    }

    /**
     * Settle a reservation at a flat price, taking or returning the difference
     * from what was reserved. Idempotent on $resolutionKey, like a refund.
     */
    public function settleFlatReservation(
        Workspace $workspace,
        User $user,
        AiCreditType $type,
        int $credits,
        string $model,
        int $inputTokens,
        int $outputTokens,
        int $webSearchCount,
        string $reservationKey,
        string $resolutionKey,
    ): void {
        if (! $this->entitlements->metersCredits($workspace)) {
            return;
        }

        $adjustment = $credits - $this->reservedCredits($workspace, $reservationKey);

        $this->recordResolution(
            workspace: $workspace,
            resolutionKey: $resolutionKey,
            type: $type,
            model: $model,
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
            creditsCharged: $credits,
            remainingDelta: -$adjustment,
            usedDelta: $adjustment,
            userId: (string) $user->getKey(),
            conversationId: null,
            metadata: [
                'web_searches_count' => $webSearchCount,
                'tokens' => ['prompt' => $inputTokens, 'cache_read' => null, 'cache_write' => null],
            ],
        );
    }

    // The turn's own credit is already reserved, so what remains pays for searches.
    public function affordableWebSearches(Workspace $workspace): int
    {
        if (! $this->entitlements->metersCredits($workspace)) {
            return WebAccess::MAX_SEARCHES;
        }

        $cost = (int) config('chat.web_search_credit_cost');

        return min(WebAccess::MAX_SEARCHES, intdiv(max(0, $this->getBalance($workspace)), max(1, $cost)));
    }

    public function getBalance(Workspace $workspace): int
    {
        $balance = AiCreditBalance::query()
            ->where('workspace_id', $workspace->getKey())
            ->first();

        if (! $balance instanceof AiCreditBalance) {
            return 0;
        }

        return $balance->credits_remaining;
    }

    /**
     * Grant prepaid credits from a completed pack checkout. Idempotent on
     * $idempotencyKey (the Stripe checkout session id) via the ledger's
     * (workspace_id, idempotency_key) unique index, so webhook replays are a no-op.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function addPurchasedCredits(Workspace $workspace, int $credits, string $idempotencyKey, array $metadata = []): bool
    {
        $this->ensureBalance($workspace);

        return DB::transaction(function () use ($workspace, $credits, $idempotencyKey, $metadata): bool {
            $inserted = AiCreditTransaction::query()->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => null,
                'conversation_id' => null,
                'idempotency_key' => $idempotencyKey,
                'type' => AiCreditType::Purchase->value,
                'model' => 'stripe',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'credits_charged' => $credits,
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $balance = AiCreditBalance::query()
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $balance->update([
                'credits_remaining' => $balance->credits_remaining + $credits,
                'purchased_credits' => $balance->purchased_credits + $credits,
            ]);

            return true;
        });
    }

    /** @param  array<string, mixed>  $metadata */
    public function revokePurchasedCredits(Workspace $workspace, int $credits, string $idempotencyKey, array $metadata = []): int
    {
        return DB::transaction(function () use ($workspace, $credits, $idempotencyKey, $metadata): int {
            $balance = AiCreditBalance::query()
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            if (! $balance instanceof AiCreditBalance || $this->isRecorded($workspace, $idempotencyKey)) {
                return 0;
            }

            // Spending drains the allowance first, so prepaid credits already spent are gone and stay written off.
            $removed = min($credits, $balance->purchased_credits);

            $balance->update([
                'credits_remaining' => $balance->credits_remaining - $removed,
                'purchased_credits' => $balance->purchased_credits - $removed,
            ]);

            AiCreditTransaction::query()->create([
                'workspace_id' => $workspace->getKey(),
                'user_id' => null,
                'conversation_id' => null,
                'idempotency_key' => $idempotencyKey,
                'type' => AiCreditType::Adjustment,
                'model' => 'stripe',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'credits_charged' => $removed,
                'metadata' => [...$metadata, 'action' => 'revoke_purchased', 'requested' => $credits, 'removed' => $removed],
                'created_at' => now(),
            ]);

            return $removed;
        });
    }

    /**
     * The prepaid portion of a balance once `credits_remaining` moves to
     * $newRemaining, keeping the `purchased_credits <= credits_remaining`
     * invariant the DB enforces.
     *
     * Spending drains the monthly allowance first, so the prepaid bucket only
     * shrinks once the allowance is gone. A refund has to reverse that: when
     * every remaining credit was prepaid, the credit came out of the prepaid
     * bucket and must go back there. Otherwise it silently becomes an
     * allowance credit that the next period reset wipes.
     */
    private function purchasedAfter(AiCreditBalance $balance, int $newRemaining): int
    {
        $wasFullyPrepaid = $balance->purchased_credits > 0
            && $balance->purchased_credits === $balance->credits_remaining;

        if ($wasFullyPrepaid && $newRemaining > $balance->credits_remaining) {
            return $newRemaining;
        }

        return min($balance->purchased_credits, $newRemaining);
    }

    private function ensureBalance(Workspace $workspace): AiCreditBalance
    {
        $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->first();

        if ($balance instanceof AiCreditBalance) {
            return $balance;
        }

        return resolve(SeedWorkspaceCreditBalance::class)->execute($workspace);
    }

    private function lockedBalance(Workspace $workspace): AiCreditBalance
    {
        $balance = AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->lockForUpdate()->first();
        if ($balance instanceof AiCreditBalance) {
            return $balance;
        }

        $bounds = $this->periods->boundsFor($workspace);

        return AiCreditBalance::query()->create([
            'workspace_id' => $workspace->getKey(),
            'credits_remaining' => 0,
            'credits_used' => 0,
            'purchased_credits' => 0,
            'period_starts_at' => $bounds['start'],
            'period_ends_at' => $bounds['end'],
        ]);
    }

    private function isRecorded(Workspace $workspace, ?string $idempotencyKey): bool
    {
        return $idempotencyKey !== null && AiCreditTransaction::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('idempotency_key', $idempotencyKey)
            ->exists();
    }

    public function deduct(
        Workspace $workspace,
        User $user,
        AiCreditType $type,
        string $model,
        int $inputTokens,
        int $outputTokens,
        int $toolCallsCount = 0,
        ?string $conversationId = null,
        ?string $idempotencyKey = null,
        int $webSearchCount = 0,
        ?int $flatCredits = null,
    ): void {
        if (! $this->entitlements->metersCredits($workspace)) {
            return;
        }

        if ($this->isRecorded($workspace, $idempotencyKey)) {
            return;
        }

        $creditsCharged = $flatCredits ?? $this->calculateCredits($model, $toolCallsCount, $webSearchCount);

        DB::transaction(function () use ($workspace, $user, $type, $model, $inputTokens, $outputTokens, $creditsCharged, $toolCallsCount, $webSearchCount, $conversationId, $idempotencyKey): void {
            $balance = $this->lockedBalance($workspace);
            $newRemaining = max($balance->credits_remaining - $creditsCharged, 0);

            $balance->update([
                'credits_remaining' => $newRemaining,
                'credits_used' => $balance->credits_used + $creditsCharged,
                'purchased_credits' => $this->purchasedAfter($balance, $newRemaining),
            ]);

            AiCreditTransaction::query()->create([
                'workspace_id' => $workspace->getKey(),
                'user_id' => $user->getKey(),
                'conversation_id' => $conversationId,
                'idempotency_key' => $idempotencyKey ?? 'deduct-'.Str::ulid(),
                'type' => $type,
                'model' => $model,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'credits_charged' => $creditsCharged,
                'metadata' => ['tool_calls_count' => $toolCallsCount, 'web_searches_count' => $webSearchCount],
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Settle a reserved credit by charging the difference between the real cost
     * and the already-reserved credits. Idempotent on $resolutionKey.
     */
    public function settleReservation(
        Workspace $workspace,
        User $user,
        AiCreditType $type,
        string $model,
        TextUsage $usage,
        int $toolCallsCount = 0,
        int $webSearchCount = 0,
        ?string $conversationId = null,
        int $reservedCredits = 1,
        string $resolutionKey = '',
    ): void {
        if (! $this->entitlements->metersCredits($workspace)) {
            return;
        }

        $creditsCharged = $this->calculateCredits($model, $toolCallsCount, $webSearchCount);
        $adjustment = $creditsCharged - $reservedCredits;

        $this->recordResolution(
            workspace: $workspace,
            resolutionKey: $resolutionKey,
            type: $type,
            model: $model,
            inputTokens: $usage->uncachedInputTokens(),
            outputTokens: $usage->outputTokens,
            creditsCharged: $creditsCharged,
            remainingDelta: -$adjustment,
            usedDelta: $adjustment,
            userId: (string) $user->getKey(),
            conversationId: $conversationId,
            metadata: ['tool_calls_count' => $toolCallsCount, 'web_searches_count' => $webSearchCount, 'tokens' => $this->tokenDetail($usage)],
        );
    }

    /**
     * Finalize a reservation at the reserved minimum (no extra charge, no refund).
     * Used for early-ended turns (cancel, timeout, mid-stream error) so the work
     * the user already received is paid for. Idempotent on $resolutionKey.
     */
    public function settleReservedMinimum(
        Workspace $workspace,
        User $user,
        ?string $conversationId,
        string $resolutionKey,
        string $reason,
        int $reservedCredits = 1,
        ?string $model = null,
        ?TextUsage $usage = null,
    ): void {
        if (! $this->entitlements->metersCredits($workspace)) {
            return;
        }

        if ($model === null || ! $usage instanceof TextUsage) {
            $this->recordResolution(
                workspace: $workspace,
                resolutionKey: $resolutionKey,
                type: AiCreditType::Chat,
                model: 'incomplete',
                inputTokens: 0,
                outputTokens: 0,
                creditsCharged: $reservedCredits,
                remainingDelta: 0,
                usedDelta: 0,
                userId: (string) $user->getKey(),
                conversationId: $conversationId,
                metadata: ['reason' => $reason],
            );

            return;
        }

        $this->recordResolution(
            workspace: $workspace,
            resolutionKey: $resolutionKey,
            type: AiCreditType::Chat,
            model: $model,
            inputTokens: $usage->uncachedInputTokens(),
            outputTokens: $usage->outputTokens,
            creditsCharged: $reservedCredits,
            remainingDelta: 0,
            usedDelta: 0,
            userId: (string) $user->getKey(),
            conversationId: $conversationId,
            metadata: ['reason' => $reason, 'tokens' => $this->tokenDetail($usage)],
        );
    }

    public function recordInternalUsage(string $conversationId, ?string $provider, TextUsage $usage, ?string $reportedModel): void
    {
        $conversation = AgentConversation::query()->find($conversationId);

        if (! $conversation instanceof AgentConversation || $conversation->workspace_id === null) {
            return;
        }

        $model = rescue(fn (): string => Ai::textProvider($provider)->cheapestTextModel(), $reportedModel) ?: 'unknown';

        AiCreditTransaction::query()->create([
            'workspace_id' => $conversation->workspace_id,
            'user_id' => $conversation->participant_id,
            'conversation_id' => $conversationId,
            'idempotency_key' => 'internal-'.Str::ulid(),
            'type' => AiCreditType::Internal,
            'model' => $model,
            'input_tokens' => $usage->uncachedInputTokens(),
            'output_tokens' => $usage->outputTokens,
            'credits_charged' => 0,
            'metadata' => ['tokens' => $this->tokenDetail($usage)],
            'created_at' => now(),
        ]);
    }

    /** @return array{prompt: int, cache_read: int|null, cache_write: int|null} */
    private function tokenDetail(TextUsage $usage): array
    {
        return [
            'prompt' => $usage->inputTokens,
            'cache_read' => $usage->cacheReadInputTokens,
            'cache_write' => $usage->cacheWriteInputTokens,
        ];
    }

    public function calculateCredits(string $model, int $toolCallsCount, int $webSearchCount = 0): int
    {
        $multiplier = $this->registry->multiplierFor($model);
        $toolBonus = (float) config('chat.tool_call_credit_bonus', 0.5);
        $searchCost = (int) config('chat.web_search_credit_cost');

        $raw = ($multiplier) + ($toolCallsCount * $toolBonus);

        return max(1, (int) ceil($raw)) + ($webSearchCount * $searchCost);
    }

    /**
     * Idempotently record a reservation resolution (settle or refund) and apply
     * its balance delta. The (workspace_id, idempotency_key) unique index makes a
     * duplicate or concurrent call a silent no-op. Returns true when this call
     * was the one that resolved the reservation.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function recordResolution(
        Workspace $workspace,
        string $resolutionKey,
        AiCreditType $type,
        string $model,
        int $inputTokens,
        int $outputTokens,
        int $creditsCharged,
        int $remainingDelta,
        int $usedDelta,
        ?string $userId,
        ?string $conversationId,
        array $metadata,
    ): bool {
        return DB::transaction(function () use (
            $workspace, $resolutionKey, $type, $model, $inputTokens, $outputTokens,
            $creditsCharged, $remainingDelta, $usedDelta, $userId, $conversationId, $metadata,
        ): bool {
            $inserted = AiCreditTransaction::query()->insertOrIgnore([
                'id' => (string) Str::ulid(),
                'workspace_id' => $workspace->getKey(),
                'user_id' => $userId,
                'conversation_id' => $conversationId,
                'idempotency_key' => $resolutionKey,
                'type' => $type->value,
                'model' => $model,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'credits_charged' => $creditsCharged,
                'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            if ($remainingDelta !== 0 || $usedDelta !== 0) {
                $balance = AiCreditBalance::query()
                    ->where('workspace_id', $workspace->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $balance instanceof AiCreditBalance) {
                    $bounds = $this->periods->boundsFor($workspace);

                    $balance = AiCreditBalance::query()->create([
                        'workspace_id' => $workspace->getKey(),
                        'credits_remaining' => 0,
                        'credits_used' => 0,
                        'purchased_credits' => 0,
                        'period_starts_at' => $bounds['start'],
                        'period_ends_at' => $bounds['end'],
                    ]);
                }

                $newRemaining = max($balance->credits_remaining + $remainingDelta, 0);

                $balance->update([
                    'credits_remaining' => $newRemaining,
                    'credits_used' => max($balance->credits_used + $usedDelta, 0),
                    'purchased_credits' => $this->purchasedAfter($balance, $newRemaining),
                ]);
            }

            return true;
        });
    }

    public function allowanceFor(Workspace $workspace): int
    {
        return $this->entitlements->creditAllowance($workspace);
    }

    public function resetPeriod(Workspace $workspace, ?string $sysadminId = null): void
    {
        if (! $this->entitlements->metersCredits($workspace)) {
            return;
        }

        DB::transaction(function () use ($workspace, $sysadminId): void {
            $plan = $workspace->plan;
            $allowance = $this->allowanceFor($workspace);

            $previous = AiCreditBalance::query()
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            $bounds = $this->periods->boundsFor($workspace);
            $carry = $sysadminId === null && $this->carriesUnpaidUsage($workspace, $previous, $allowance);
            $purchased = $previous instanceof AiCreditBalance ? $previous->purchased_credits : 0;
            $inPeriod = $carry || $sysadminId !== null ? null : $this->inPeriodBalance($workspace, $previous, $bounds, $allowance);

            [$remaining, $used] = match (true) {
                $carry => [$previous->cappedTrialBalance($allowance), $previous->credits_used],
                $inPeriod !== null => [$inPeriod['remaining'], $inPeriod['used']],
                default => [$allowance + $purchased, 0],
            };

            AiCreditBalance::query()->updateOrCreate(
                ['workspace_id' => $workspace->getKey()],
                [
                    'credits_remaining' => $remaining,
                    'credits_used' => $used,
                    'purchased_credits' => $purchased,
                    'period_starts_at' => $bounds['start'],
                    'period_ends_at' => $bounds['end'],
                ],
            );

            $this->recordReset($workspace, [
                'carried_trial_usage' => $carry,
                'plan' => $plan->value,
                'allowance_granted' => $allowance,
                ...($inPeriod === null ? [] : ['effective_allowance' => $inPeriod['effective']]),
                'previous_credits_remaining' => $previous?->credits_remaining,
                'previous_credits_used' => $previous?->credits_used,
                'sysadmin_id' => $sysadminId,
            ]);
        });
    }

    public function capUnpaidBalance(Workspace $workspace, AiCreditBalance $balance, int $allowance): void
    {
        $cap = $balance->cappedTrialBalance($allowance);
        if ($balance->credits_remaining <= $cap) {
            return;
        }

        $this->recordReset($workspace, [
            'carried_trial_usage' => true,
            'plan' => $workspace->plan->value,
            'allowance_granted' => $allowance,
            'previous_credits_remaining' => $balance->credits_remaining,
            'previous_credits_used' => $balance->credits_used,
            'sysadmin_id' => null,
        ]);

        $balance->update(['credits_remaining' => $cap]);
    }

    /** @param array<string, mixed> $metadata */
    private function recordReset(Workspace $workspace, array $metadata): void
    {
        AiCreditTransaction::query()->create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => null,
            'conversation_id' => null,
            'idempotency_key' => 'sysadmin-reset-'.Str::ulid(),
            'type' => AiCreditType::Adjustment,
            'model' => 'sysadmin',
            'input_tokens' => 0,
            'output_tokens' => 0,
            'credits_charged' => 0,
            'metadata' => ['action' => 'reset_period', ...$metadata],
            'created_at' => now(),
        ]);
    }

    /** @phpstan-assert-if-true AiCreditBalance $previous */
    private function carriesUnpaidUsage(Workspace $workspace, ?AiCreditBalance $previous, int $allowance): bool
    {
        return $previous instanceof AiCreditBalance && $allowance <= Plan::trialCredits()
            && $workspace->hosted_free_grandfathered_at === null
            && ($workspace->pro_trial_used_at !== null || $workspace->subscription() instanceof Subscription)
            && $this->lastAllowance($workspace) <= Plan::trialCredits();
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable}  $bounds
     * @return array{remaining: int, used: int, effective: int}|null
     */
    private function inPeriodBalance(Workspace $workspace, ?AiCreditBalance $previous, array $bounds, int $allowance): ?array
    {
        if (! $previous instanceof AiCreditBalance || ! $previous->period_starts_at->equalTo($bounds['start'])
            || ! $previous->period_ends_at->equalTo($bounds['end'])) {
            return null;
        }

        $granted = $this->lastAllowance($workspace);
        if ($granted <= Plan::trialCredits()) {
            return null;
        }

        // A switch moves only the allowance difference. The effective allowance keeps a deficit, so switching back mints nothing.
        $planRemaining = $previous->credits_remaining - $previous->purchased_credits + $allowance - $granted;

        return [
            'remaining' => $previous->purchased_credits + max(0, $planRemaining),
            'used' => $previous->credits_used,
            'effective' => $allowance + max(0, -$planRemaining),
        ];
    }

    private function lastAllowance(Workspace $workspace): int
    {
        $grant = AiCreditTransaction::query()
            ->where('workspace_id', $workspace->getKey())
            ->where('type', AiCreditType::Adjustment)
            ->whereIn('metadata->action', ['reset_period', 'seed_initial_balance'])
            ->latest()->latest('id')
            ->first();

        return (int) ($grant?->metadata['effective_allowance'] ?? $grant?->metadata['allowance_granted'] ?? 0);
    }

    public function adjust(Workspace $workspace, int $delta, string $reason, string $sysadminId): void
    {
        if ($delta === 0) {
            return;
        }

        DB::transaction(function () use ($workspace, $delta, $reason, $sysadminId): void {
            $balance = AiCreditBalance::query()
                ->where('workspace_id', $workspace->getKey())
                ->lockForUpdate()
                ->first();

            if (! $balance instanceof AiCreditBalance) {
                $bounds = $this->periods->boundsFor($workspace);

                $balance = AiCreditBalance::query()->create([
                    'workspace_id' => $workspace->getKey(),
                    'credits_remaining' => 0,
                    'credits_used' => 0,
                    'purchased_credits' => 0,
                    'period_starts_at' => $bounds['start'],
                    'period_ends_at' => $bounds['end'],
                ]);
            }

            if ($delta > 0) {
                $balance->update([
                    'credits_remaining' => $balance->credits_remaining + $delta,
                ]);
            } else {
                $revoke = abs($delta);
                $newRemaining = max($balance->credits_remaining - $revoke, 0);

                $balance->update([
                    'credits_remaining' => $newRemaining,
                    'purchased_credits' => $this->purchasedAfter($balance, $newRemaining),
                ]);
            }

            AiCreditTransaction::query()->create([
                'workspace_id' => $workspace->getKey(),
                'user_id' => null,
                'conversation_id' => null,
                'idempotency_key' => 'sysadmin-adjust-'.Str::ulid(),
                'type' => AiCreditType::Adjustment,
                'model' => 'sysadmin',
                'input_tokens' => 0,
                'output_tokens' => 0,
                'credits_charged' => abs($delta),
                'metadata' => [
                    'delta' => $delta,
                    'reason' => $reason,
                    'sysadmin_id' => $sysadminId,
                ],
                'created_at' => now(),
            ]);
        });
    }
}
