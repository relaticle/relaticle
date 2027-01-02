<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Actions\Notifications\ArchiveNotification;
use App\Actions\Notifications\RefreshNotificationBell;
use App\Models\Notification;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Notifications\DecisionNeededNotification;

final readonly class RefreshDecisionAlert
{
    public function __construct(private CurrentWorkspace $current, private ArchiveNotification $archive, private RefreshNotificationBell $bell) {}

    // Two people can decide at once, so the count waits for the commit and holds the row the inbox writes to.
    /** @param  DecisionNeededNotification::RUNS|DecisionNeededNotification::PROPOSALS  $kind */
    public function execute(Sequence $sequence, string $kind, ?string $readerId = null): void
    {
        DB::afterCommit(fn () => DB::transaction(function () use ($sequence, $kind, $readerId): void {
            $rows = Notification::query()->whereMorphedTo('subject', $sequence)->whereNull('archived_at')
                ->where('group_key', new DecisionNeededNotification($sequence, (string) $readerId, $kind)->groupKey())
                ->when($readerId, static fn (Builder $query, string $id): Builder => $query->where('notifiable_id', $id))
                ->orderBy('id')->lockForUpdate()->get();

            foreach ($rows as $row) {
                $this->recount($row, $sequence, $kind);
            }
        }));
    }

    /** @param  DecisionNeededNotification::RUNS|DecisionNeededNotification::PROPOSALS  $kind */
    private function recount(Notification $row, Sequence $sequence, string $kind): void
    {
        $reader = User::query()->find($row->notifiable_id);
        if (! $reader instanceof User || ! $reader->belongsToWorkspaceId($sequence->workspace_id)) {
            return;
        }

        $facts = $this->current->within($sequence->workspace_id, static fn (): array => new DecisionNeededNotification($sequence, $reader->id, $kind)->facts());
        if ($facts['count'] === 0) {
            $this->archive->execute($reader, $row);
        } else {
            $row->forceFill(['data' => $facts])->save();
        }
        $this->bell->execute($reader);
    }
}
