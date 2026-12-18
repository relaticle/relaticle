<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use App\Contracts\AiCredits;
use App\Contracts\Entitlements;
use App\Models\User;
use App\Models\Workspace;
use Relaticle\Chat\Enums\AiCreditType;

final readonly class MeteredAiCredits implements AiCredits
{
    public function __construct(private CreditService $credits, private Entitlements $entitlements) {}

    public function affordable(Workspace $workspace): bool
    {
        return ! $this->entitlements->metersCredits($workspace) || $this->credits->hasCredits($workspace);
    }

    public function quote(string $model, bool $web): int
    {
        return $this->credits->calculateCredits($model, 0, $web ? self::WEB_SEARCHES : 0);
    }

    public function charge(Workspace $workspace, User $user, string $model, int $inputTokens, int $outputTokens, int $webSearches, string $key): void
    {
        $this->credits->deduct(
            workspace: $workspace,
            user: $user,
            type: AiCreditType::Autofill,
            model: $model,
            inputTokens: $inputTokens,
            outputTokens: $outputTokens,
            idempotencyKey: $key,
            webSearchCount: min($webSearches, self::WEB_SEARCHES),
        );
    }
}
