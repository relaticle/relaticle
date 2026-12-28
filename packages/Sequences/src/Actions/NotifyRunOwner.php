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
    public function __construct(private RefreshDecisionAlert $refresh) {}

    public function execute(Run $run): void
    {
        if (! $run->wasChanged(['state', 'expected_event'])) {
            return;
        }
        $asks = $run->state !== 'pending' && $this->needsDecision($run->state, $run->expected_event);
        if (! $asks && ! $this->needsDecision($run->getOriginal('state'), $run->getOriginal('expected_event'))) {
            return;
        }

        $row = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $run->workspace_id)
            ->where('run_id', $run->id)->first(['sequence_id', 'owner_id']);
        $sequence = $row instanceof Enrollment ? Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $run->workspace_id)->find($row->sequence_id) : null;
        if (! $sequence instanceof Sequence) {
            return;
        }
        if ($asks) {
            User::query()->find($row->owner_id)?->notify(new DecisionNeededNotification($sequence, $row->owner_id, DecisionNeededNotification::RUNS));

            return;
        }
        $this->refresh->execute($sequence, DecisionNeededNotification::RUNS, $row->owner_id);
    }

    private function needsDecision(string $state, ?string $expected): bool
    {
        return match ($state) {
            'failed', 'pending' => true,
            'waiting' => $expected === Run::WAIT.SequenceMessage::APPROVAL,
            'paused' => Str::startsWith((string) $expected, Run::MATCH),
            default => false,
        };
    }
}
