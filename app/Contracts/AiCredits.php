<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;
use App\Models\Workspace;

interface AiCredits
{
    public const int WEB_SEARCHES = 3;

    public function affordable(Workspace $workspace): bool;

    public function quote(string $model, bool $web): int;

    public function charge(Workspace $workspace, User $user, string $model, int $inputTokens, int $outputTokens, int $webSearches, string $key): void;
}
