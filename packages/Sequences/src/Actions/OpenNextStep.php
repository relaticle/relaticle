<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class OpenNextStep
{
    public function __construct(private StepSchedule $schedule) {}

    // With an actual time, every later step is planned again from the moment the work really happened.
    public function execute(Enrollment $row, Workspace $workspace, ?CarbonImmutable $at): void
    {
        $run = $row->run;
        $definition = $row->definition();
        $steps = array_slice($row->remaining($definition), 1);
        $next = $steps[0] ?? null;
        if (! $next) {
            $row->end('finished');

            return;
        }

        if ($at instanceof CarbonImmutable) {
            $dates = $this->schedule->forecast($at, $steps, $definition);
            $run->reschedule($dates);
            $due = $dates[$next->id];
        } else {
            $due = $run->steps()->where('step_id', $next->id)->sole()->planned_at;
        }
        $run->transition('waiting', $due, stepId: $next->id);
        if (! User::query()->memberOf($workspace)->whereKey($row->assignee($next))->exists()) {
            $row->pauseBySystem('departed');
        }
    }
}
