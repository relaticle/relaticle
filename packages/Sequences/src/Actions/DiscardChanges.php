<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class DiscardChanges
{
    public function __construct(private LockSequence $lock) {}

    public function execute(User $user, Sequence $sequence, int $expectedRevision): void
    {
        DB::transaction(function () use ($user, $sequence, $expectedRevision): void {
            $current = $this->lock->execute($user, $sequence, $expectedRevision);
            $version = $current->publishedVersion;
            throw_unless($version instanceof SequenceVersion, ValidationException::withMessages(['draft' => __('sequences::editor.live_none')]));

            $current->update(['draft' => $version->definition, 'revision' => $expectedRevision + 1]);
        });
    }
}
