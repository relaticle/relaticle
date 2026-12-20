<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Data\AutomationHold;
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
            $row->setRelation('run', $run);
            if (CurrentSource::get() === CreationSource::WEB && $run->expected_event === $eventKey && in_array($row->automationHold(), AutomationHold::CONNECTION, true)) {
                $row->releaseFromConnection($actor->id, CreationSource::WEB->value);
            }
            $now = now();
            $this->advance->execute($run, $stepId, $eventKey, 'retried', $now, $now);
        });
    }
}
