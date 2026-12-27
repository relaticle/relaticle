<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Jetstream\CancelInactivityDeletion;
use App\Contracts\Billing;
use App\Enums\DeletionReason;
use App\Jobs\Concerns\DeletesStoredEmail;
use App\Models\Workspace;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\CountCrashesAsExceptions;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Jetstream\Contracts\DeletesTeams;

#[CountCrashesAsExceptions]
#[DeleteWhenMissingModels]
#[MaxExceptions(2)]
#[Timeout(300)]
#[Tries(50)]
#[UniqueFor(900)]
final class PurgeWorkspace implements ShouldBeUnique, ShouldQueue
{
    use DeletesStoredEmail;
    use Queueable;

    public function __construct(public readonly Workspace $workspace)
    {
        $this->onQueue('imports');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->workspace->getKey();
    }

    public function handle(DeletesTeams $deletesWorkspaces, Billing $billing, CancelInactivityDeletion $cancelInactivityDeletion): void
    {
        $lockDueWorkspace = fn (): ?Workspace => $this->lockDueWorkspace($billing, $cancelInactivityDeletion);

        if (! $this->deleteStoredEmail(static fn (): int => $lockDueWorkspace()?->deleteStoredEmailBatch() ?? 0)) {
            return;
        }

        $purged = DB::transaction(static function () use ($deletesWorkspaces, $lockDueWorkspace): bool {
            $workspace = $lockDueWorkspace();

            if (! $workspace instanceof Workspace) {
                return false;
            }

            $deletesWorkspaces->delete($workspace);

            return true;
        });

        if ($purged) {
            Log::info('Purged workspace', ['workspace_id' => $this->workspace->getKey(), 'name' => $this->workspace->name]);
        }
    }

    private function lockDueWorkspace(Billing $billing, CancelInactivityDeletion $cancelInactivityDeletion): ?Workspace
    {
        $workspace = Workspace::query()->whereKey($this->workspace->getKey())->lockForUpdate()->first();

        if (! $workspace instanceof Workspace || ! $workspace->isDeletionDue()) {
            return null;
        }

        if ($workspace->deletion_reason === DeletionReason::Inactivity && ! $billing->inactivityDeletionStands($workspace)) {
            $cancelInactivityDeletion->execute($workspace);

            Log::info('Cancelled an inactivity deletion that no longer stands', ['workspace_id' => $workspace->getKey()]);

            return null;
        }

        return $workspace;
    }
}
