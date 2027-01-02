<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\TriggerSwitch;

final readonly class SetSequenceEnabled
{
    public function __construct(private LockSequence $lock) {}

    public function execute(User $user, Sequence $sequence, int $expectedRevision, bool $enabled): Sequence
    {
        return DB::transaction(function () use ($user, $sequence, $expectedRevision, $enabled): Sequence {
            $current = $this->lock->execute($user, $sequence, $expectedRevision);
            throw_if($enabled && $current->archived_at !== null, ValidationException::withMessages(['enabled' => __('sequences::library.archived')]));
            if ($enabled) {
                $version = $current->publishedVersion;
                if (! $version) {
                    throw ValidationException::withMessages(['enabled' => __('sequences::editor.publish_first')]);
                }

                Definition::checked($version->definition->toArray(), $user->currentWorkspace, publishing: true, author: $user);
            }

            if ($enabled && ! $current->enabled) {
                // Changes made while the sequence took no starts are old data to its trigger.
                TriggerSwitch::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $current->workspace_id)
                    ->where('version_id', $current->published_version_id)->whereNull('off_at')->update(['live_since' => now()]);
            }
            $current->update(['enabled' => $enabled, 'revision' => $expectedRevision + 1]);

            return $current;
        });
    }
}
