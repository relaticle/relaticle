<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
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
            // Every live run to this address in the workspace: its queued mail is taken back and its step checked again.
            $this->runs->execute($workspace->id, [$canonical])->each(fn (Run $run): bool => $this->cancel->execute($run));
        });
    }
}
