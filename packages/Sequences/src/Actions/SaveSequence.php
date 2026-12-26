<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Models\Sequence;

final readonly class SaveSequence
{
    public function __construct(private LockSequence $lock) {}

    /** @param  array<string, mixed>  $draft */
    public function execute(User $user, ?Sequence $sequence, array $draft, int $expectedRevision): Sequence
    {
        abort_unless($sequence instanceof Sequence ? $user->can('update', $sequence) : $user->can('create', Sequence::class), 403);

        $name = $draft['name'] ?? null;
        $validated = Validator::make([
            'name' => is_string($name) ? trim($name) : $name,
            'revision' => $expectedRevision,
            ...Arr::only($draft, ['description']),
        ], [
            'name' => ['required', 'string', 'max:'.Sequence::NAME_MAX_LENGTH],
            'description' => ['nullable', 'string', 'max:'.Sequence::DESCRIPTION_MAX_LENGTH],
            'revision' => [$sequence instanceof Sequence ? 'min:1' : 'size:0', 'integer'],
        ])->validate();

        unset($draft['name'], $draft['description']);
        $texts = Arr::only($validated, ['name', 'description']);

        if (! $sequence instanceof Sequence) {
            $defaults = new Definition(timezone: $user->effectiveTimezone());

            return Sequence::query()->create([
                'workspace_id' => $user->currentWorkspace->getKey(),
                'author_id' => $user->getKey(),
                ...$texts,
                'revision' => 1,
                'draft' => Definition::checked($draft + $defaults->toArray(), $user->currentWorkspace, author: $user),
            ]);
        }

        return DB::transaction(function () use ($user, $sequence, $expectedRevision, $texts, $draft): Sequence {
            $current = $this->lock->execute($user, $sequence, $expectedRevision);
            if ($draft !== []) {
                $current->draft = Definition::checked($draft + $current->draft->toArray(), $user->currentWorkspace, author: $user);
            }

            $current->update([...$texts, 'revision' => $expectedRevision + 1]);

            return $current;
        });
    }
}
