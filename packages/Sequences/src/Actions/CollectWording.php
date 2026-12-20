<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Relaticle\Sequences\Data\WordingRequest;
use Relaticle\Sequences\Models\Sequence;

final readonly class CollectWording
{
    // A result reaches only the draft it was asked for: same person, sequence, step, field, saved revision and field text.
    /** @return array{state: string, text: ?string} */
    public function execute(User $user, Sequence $sequence, string $requestId, string $stepId, string $field, string $text): array
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $sequence->workspace_id === $workspace->id && $user->can('update', $sequence), 403);
        $key = WordingRequest::keyFor($requestId);
        $stored = Cache::get($key);
        if (! is_array($stored)) {
            return ['state' => 'failed', 'text' => null];
        }
        abort_unless($stored['workspace_id'] === $workspace->id && $stored['user_id'] === $user->id && $stored['sequence_id'] === $sequence->id, 403);
        $live = Sequence::query()->whereKey($sequence->id)->value('revision');
        if ($stored['step_id'] !== $stepId || $stored['field'] !== $field || $stored['revision'] !== WordingRequest::revisionOf((int) $live, $text)) {
            Cache::forget($key);

            return ['state' => 'stale', 'text' => null];
        }

        return ['state' => $stored['state'], 'text' => $stored['state'] === 'ready' ? $stored['text'] : null];
    }
}
