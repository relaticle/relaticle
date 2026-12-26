<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use App\Contracts\AiCredits;
use App\Contracts\Entitlements;
use App\Enums\AiCreditUse;
use App\Models\User;
use App\Models\Workspace;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Enums\RefundCause;

final readonly class MeteredAiCredits implements AiCredits
{
    public function __construct(private CreditService $credits, private Entitlements $entitlements) {}

    public function remaining(Workspace $workspace): int
    {
        if (! $this->entitlements->metersCredits($workspace)) {
            return PHP_INT_MAX;
        }

        // hasCredits() seeds the balance of a workspace that has none yet, as the chat gate does.
        return $this->credits->hasCredits($workspace) ? $this->credits->getBalance($workspace) : 0;
    }

    public function reserve(Workspace $workspace, User $user, int $credits, string $key): bool
    {
        return $credits <= 0 || $this->credits->reserveCredit($workspace, "reserve-{$key}", userId: (string) $user->getKey(), credits: $credits);
    }

    public function release(Workspace $workspace, string $key): void
    {
        if (! $this->entitlements->metersCredits($workspace)) {
            return;
        }

        $reserved = $this->credits->reservedCredits($workspace, "reserve-{$key}");
        if ($reserved > 0) {
            $this->credits->refundReservation($workspace, RefundCause::Failed, $reserved, "resolve-{$key}");
        }
    }

    // Settles the reservation, so the balance moves only by what the price differs from it.
    public function charge(Workspace $workspace, User $user, AiCreditUse $use, int $credits, string $model, int $inputTokens, int $outputTokens, int $webSearches, string $key): void
    {
        $this->credits->settleFlatReservation(
            workspace: $workspace,
            user: $user,
            type: match ($use) {
                AiCreditUse::Autofill => AiCreditType::Autofill,
                AiCreditUse::Sequence => AiCreditType::Sequence,
            },
            credits: $credits,
            model: $model,
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
            webSearchCount: min($webSearches, self::WEB_SEARCHES),
            reservationKey: "reserve-{$key}",
            resolutionKey: "resolve-{$key}",
        );
    }
}
