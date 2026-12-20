<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Models\Sequence;

final readonly class SaveSequence
{
    /** @param  array<string, mixed>  $draft */
    public function execute(User $user, ?Sequence $sequence, array $draft, int $expectedRevision): Sequence
    {
        abort_unless($sequence instanceof Sequence ? $user->can('update', $sequence) : $user->can('create', Sequence::class), 403);

        $name = $draft['name'] ?? null;
        $validated = Validator::make([
            'name' => is_string($name) ? trim($name) : $name,
            'revision' => $expectedRevision,
        ], [
            'name' => ['required', 'string', 'max:'.Sequence::NAME_MAX_LENGTH],
            'revision' => [$sequence instanceof Sequence ? 'min:1' : 'size:0', 'integer'],
        ])->validate();

        if (! $sequence instanceof Sequence) {
            return Sequence::query()->create([
                'workspace_id' => $user->currentWorkspace->getKey(),
                'author_id' => $user->getKey(),
                'name' => $validated['name'],
                'revision' => 1,
                'draft' => new Definition,
            ]);
        }

        $saved = Sequence::query()->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->whereKey($sequence->getKey())
            ->where('revision', $expectedRevision)
            ->update(['name' => $validated['name'], 'revision' => $expectedRevision + 1]);

        if (! $saved) {
            throw ValidationException::withMessages(['revision' => __('sequences::sequences.conflict')]);
        }

        return $sequence->refresh();
    }
}
