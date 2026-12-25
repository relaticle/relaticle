<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\AiCreditUse;
use App\Models\User;
use App\Models\Workspace;

interface AiCredits
{
    public const int WEB_SEARCHES = 3;

    public function remaining(Workspace $workspace): int;

    public function reserve(Workspace $workspace, User $user, int $credits, string $key): bool;

    public function release(Workspace $workspace, string $key): void;

    public function charge(Workspace $workspace, User $user, AiCreditUse $use, int $credits, string $model, int $inputTokens, int $outputTokens, int $webSearches, string $key): void;
}
