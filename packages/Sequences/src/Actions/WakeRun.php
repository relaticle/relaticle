<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Timing\StepSchedule;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class WakeRun
{
    public function __construct(private EndRun $end, private ReopenStep $reopen, private StepSchedule $schedule) {}

    // A pause with a time ends by itself: a question nobody answered, or the absence an automatic reply named.
    public function execute(Workspace $workspace, Enrollment $row): void
    {
        $question = $row->pendingSignal();
        if ($question !== null) {
            $this->end->execute($workspace, $row, 'finished', ['event_key' => "unanswered:$question", 'source' => 'system', 'reason' => 'unanswered']);

            return;
        }

        $run = $row->run;
        $key = "returned:$run->expected_event";
        $run->restore();
        $run->events()->create([
            'workspace_id' => $workspace->id, 'step_id' => $run->step_id, 'event_key' => $key, 'source' => 'system', 'reason' => 'resumed', 'occurred_at' => now(),
        ]);
        if (in_array($run->state, ['waiting', 'open'], true) && $run->steps()->where('step_id', $run->step_id)->sole()->planned_at->isPast()) {
            $this->replan($workspace, $row);
        }
    }

    // The steps whose dates passed during the absence move on with it, or all of them would come at once.
    private function replan(Workspace $workspace, Enrollment $row): void
    {
        $owner = User::query()->memberOf($workspace)->find($row->owner_id);
        if (! $owner instanceof User) {
            $row->pauseBySystem('departed');

            return;
        }
        $owner->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);
        Auth::guard('web')->setUser($owner);
        $date = $this->schedule->window(now()->addMinute(), $row->definition());
        try {
            DB::transaction(fn () => Context::scope(fn () => $this->reopen->execute($row, $owner, $date), hidden: [ChangeEnrollment::class => $row->run_id]));
        } catch (AuthorizationException|ValidationException|HttpException) {
            $row->run->refresh();
            $row->pauseBySystem('held');
        }
    }
}
