<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Execution\Actions\AdvanceRun;
use Relaticle\Sequences\Models\Enrollment;

final readonly class RetryReminder
{
    public function __construct(private AdvanceRun $advance) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, string $eventKey): void
    {
        DB::transaction(function () use ($user, $enrollment, $stepId, $eventKey): void {
            $workspace = $user->currentWorkspace;
            $actor = User::query()->memberOf($workspace)->find($user->id);
            $actor?->setRelation('currentWorkspace', $workspace);
            abort_unless($actor && $actor->can('create', Task::class), 403);
            $row = Enrollment::query()->visibleTo($actor)->lockForUpdate()->findOrFail($enrollment->id);
            abort_unless($row->owner_id === $actor->id, 403);
            if ($row->ended_at) {
                return;
            }

            $run = $row->run()->lockForUpdate()->firstOrFail();
            $now = now();
            $this->advance->execute($run, $stepId, $eventKey, 'retried', $now, $now);
        });
    }
}
