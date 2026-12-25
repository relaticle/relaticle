<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class PublishSequence
{
    public function __construct(private LockSequence $lock) {}

    public function execute(User $user, Sequence $sequence, int $expectedRevision): SequenceVersion
    {
        return DB::transaction(function () use ($user, $sequence, $expectedRevision): SequenceVersion {
            $current = $this->lock->execute($user, $sequence, $expectedRevision);
            throw_if($current->archived_at !== null, ValidationException::withMessages(['sequence_id' => __('sequences::library.archived')]));
            $definition = Definition::checked($current->draft->toArray(), $user->currentWorkspace, publishing: true, author: $user);
            $previous = $current->publishedVersion;

            if ($previous && ! $current->hasUnpublishedChanges()) {
                return $previous;
            }

            $version = SequenceVersion::query()->create([
                'workspace_id' => $current->workspace_id,
                'sequence_id' => $current->getKey(),
                'publisher_id' => $user->getKey(),
                'ordinal' => ($previous->ordinal ?? 0) + 1,
                'definition' => $definition,
            ]);

            $current->update(['published_version_id' => $version->getKey(), 'revision' => $expectedRevision + 1]);

            return $version;
        });
    }
}
