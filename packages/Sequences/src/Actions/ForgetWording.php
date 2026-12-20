<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Relaticle\Sequences\Data\WordingRequest;
use Relaticle\Sequences\Models\Sequence;

final readonly class ForgetWording
{
    // A request its asker closed or dropped: a job that has not started yet refunds it and calls no model.
    public function execute(User $user, Sequence $sequence, string $requestId): void
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $sequence->workspace_id === $workspace->id && $user->can('update', $sequence), 403);
        $key = WordingRequest::keyFor($requestId);
        $stored = Cache::get($key);
        if (! is_array($stored)) {
            return;
        }
        abort_unless($stored['workspace_id'] === $workspace->id && $stored['user_id'] === $user->id && $stored['sequence_id'] === $sequence->id, 403);
        Cache::forget($key);
    }
}
