<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Relaticle\Sequences\Jobs\StopRunsJob;
use Relaticle\Sequences\Models\Sequence;

final readonly class StopAllRuns
{
    public function execute(User $user, Sequence $sequence, string $reason): void
    {
        abort_unless($user->can('update', $sequence), 403);
        Validator::make(['reason' => $reason], ['reason' => ['required', 'max:255']])->validate();

        dispatch(new StopRunsJob($sequence->workspace_id, $sequence->id, $user->id, trim($reason), (string) Str::ulid()))->afterCommit();
    }
}
