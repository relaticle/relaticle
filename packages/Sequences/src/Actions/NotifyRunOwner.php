<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Illuminate\Support\Str;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Notifications\DecisionNeededNotification;

final readonly class NotifyRunOwner
{
    public function execute(Run $run): void
    {
        $expected = (string) $run->expected_event;
        $stuck = match ($run->state) {
            'failed' => true,
            'waiting' => $expected === Run::WAIT.SequenceMessage::APPROVAL,
            'paused' => Str::startsWith($expected, 'match:'),
            default => false,
        };
        if (! $stuck || ! $run->wasChanged(['state', 'expected_event'])) {
            return;
        }

        $row = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $run->workspace_id)
            ->where('run_id', $run->id)->whereNull('ended_at')->first(['sequence_id', 'owner_id']);
        $sequence = $row instanceof Enrollment ? Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $run->workspace_id)->find($row->sequence_id) : null;
        if ($sequence instanceof Sequence) {
            User::query()->find($row->owner_id)?->notify(new DecisionNeededNotification($sequence, $row->owner_id, DecisionNeededNotification::RUNS));
        }
    }
}
