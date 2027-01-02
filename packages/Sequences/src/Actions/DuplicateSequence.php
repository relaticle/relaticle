<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Sequences\Models\Sequence;

final readonly class DuplicateSequence
{
    // The copy keeps the workspace level of its source, so copying never shows a hidden sequence to more people.
    public function execute(User $user, Sequence $sequence, string $requestId, ?int $revision = null): Sequence
    {
        abort_unless($user->can('view', $sequence) && $user->can('create', Sequence::class), 403);

        return DB::transaction(function () use ($user, $sequence, $requestId, $revision): Sequence {
            $source = Sequence::query()->visibleTo($user)->lockForUpdate()->findOrFail($sequence->id);
            $id = $this->id($user, $source, $requestId);
            $copy = Sequence::query()->visibleTo($user)->find($id);
            if ($copy instanceof Sequence) {
                return $copy;
            }
            $source->refuseStale($revision);

            return Sequence::query()->forceCreate([
                'id' => $id,
                'workspace_id' => $source->workspace_id,
                'author_id' => $user->getKey(),
                'name' => $source->copyName(),
                'description' => $source->description,
                'access' => $source->access,
                'revision' => 1,
                'draft' => $source->draft,
            ]);
        });
    }

    // A repeated request has to find the copy it made, so the id follows from the request: the time of the source, then a hash.
    private function id(User $user, Sequence $source, string $requestId): string
    {
        $hash = hash('sha256', implode(':', [$source->id, $user->id, $requestId]));
        $digits = array_map(static fn (string $pair): string => '0123456789abcdefghjkmnpqrstvwxyz'[hexdec($pair) % 32], array_slice(str_split($hash, 2), 0, 16));

        return Str::lower(Str::substr($source->id, 0, 10)).implode('', $digits);
    }
}
