<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\AiCredits;
use App\Enums\AiCreditUse;
use App\Models\User;
use App\Models\Workspace;

final readonly class FreeAiCredits implements AiCredits
{
    public function remaining(Workspace $workspace): int
    {
        return PHP_INT_MAX;
    }

    public function reserve(Workspace $workspace, User $user, int $credits, string $key): bool
    {
        return true;
    }

    public function release(Workspace $workspace, string $key): void {}

    public function charge(Workspace $workspace, User $user, AiCreditUse $use, int $credits, string $model, int $inputTokens, int $outputTokens, int $webSearches, string $key): void {}
}
