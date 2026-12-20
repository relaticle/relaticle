<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\User;
use App\Support\CurrentSource;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Timing\StepSchedule;

final readonly class ResolveStep
{
    public function __construct(private ChangeEnrollment $change, private CloseReminder $close, private StepSchedule $schedule) {}

    public function execute(User $user, Enrollment $enrollment, string $stepId, StepOutcome $outcome, string $requestId): void
    {
        $this->change->execute($user, $enrollment, $stepId, $requestId, $outcome->result, function (Enrollment $row, User $actor) use ($stepId, $outcome): void {
            $run = $row->run;
            $definition = $row->definition();
            $steps = $row->remaining($definition);
            $step = array_shift($steps);
            $next = $steps[0] ?? null;
            $expiry = $outcome->result === 'expired' && CurrentSource::get() === CreationSource::SYSTEM
                && $run->wake_at?->lessThanOrEqualTo(now()) && $row->expiryAt($step, $next)?->lessThanOrEqualTo(now());
            $open = $run->state === 'open' && in_array($run->expected_event, ["resolve:$stepId", "outcome:$stepId"], true);
            $passes = $outcome->result === 'skipped' && $row->canSkipHeld($step);
            if (! $open && ! $passes && (! $expiry || $run->state !== 'waiting')) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            if (! $expiry && ! $passes && ! in_array($outcome->result, $step->outcomes(), true)) {
                throw ValidationException::withMessages(['outcome' => __('sequences::work.invalid')]);
            }
            $at = $outcome->attemptedAt;
            if ($outcome->attempted() !== ($at instanceof CarbonImmutable) || $at?->isFuture()) {
                throw ValidationException::withMessages(['date' => __('sequences::work.actual')]);
            }

            $this->close->execute($actor, $row, $outcome->attempted(), $outcome->taskId);
            if ($outcome->result === 'reached' || ! $next) {
                $run->transition($outcome->result === 'reached' ? 'reached' : 'finished');
                $row->update(['ended_at' => now()]);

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
            if (! User::query()->memberOf($actor->currentWorkspace)->whereKey($row->assignee($next))->exists()) {
                $row->pauseBySystem('departed');
            }
        }, $outcome->revision, attemptedAt: $outcome->attemptedAt);
    }
}
