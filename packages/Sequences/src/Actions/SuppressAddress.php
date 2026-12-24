<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Support\CurrentSource;
use App\Support\EmailAddress;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\SequenceSuppression;

final readonly class SuppressAddress
{
    public function __construct(private LockAddress $lock, private LockAddressRuns $runs, private CancelRunMail $cancel) {}

    public function execute(Workspace $workspace, string $address, string $reason, string $eventId, ?string $recordedBy = null): void
    {
        $canonical = EmailAddress::canonicalize($address);

        $this->lock->execute($workspace->id, $canonical, function () use ($workspace, $canonical, $reason, $eventId, $recordedBy): void {
            SequenceSuppression::query()->withoutGlobalScope(WorkspaceScope::class)->insertOrIgnore([
                'id' => new SequenceSuppression()->newUniqueId(), 'workspace_id' => $workspace->id, 'address' => $canonical,
                'reason' => $reason, 'event_id' => $eventId, 'recorded_by' => $recordedBy, 'created_at' => now()->toDateTimeString(),
            ]);
            if ($reason === SequenceSuppression::UNSUBSCRIBED) {
                SequenceSuppression::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->id)->live()
                    ->where('address', $canonical)->whereNot('reason', $reason)->update(['reason' => $reason, 'recorded_by' => null]);
            }
            // Every live run to this address in the workspace: its queued mail is taken back and its step checked again.
            $this->runs->execute($workspace->id, [$canonical])->each(function (Run $run) use ($reason, $eventId, $recordedBy): void {
                $this->cancel->execute($run);
                if ($reason !== SequenceSuppression::BOUNCED) {
                    $this->record($run, $eventId, $recordedBy);
                }
            });
        });
    }

    // The opt-out is history on each live run, once. It moves no run. OptOutRun writes the event of its own run.
    private function record(Run $run, string $eventId, ?string $recordedBy): void
    {
        $events = $run->events()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $run->workspace_id);
        if ($eventId === "run:$run->id" || $events->where('reason', 'opted_out')->exists()) {
            return;
        }

        $run->events()->create([
            'workspace_id' => $run->workspace_id, 'step_id' => $run->step_id, 'event_key' => "opted_out:$eventId", 'actor_id' => $recordedBy,
            'source' => $recordedBy === null ? 'system' : CurrentSource::get()->value, 'reason' => 'opted_out', 'occurred_at' => now(),
        ]);
    }
}
