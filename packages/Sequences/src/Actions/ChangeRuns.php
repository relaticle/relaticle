<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Jobs\ChangeRunsJob;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Timing\StepSchedule;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class ChangeRuns
{
    /** @var list<string> */
    public const array COMMANDS = ['paused', 'resumed', 'stopped'];

    /** The runs changed at once. More go on in the background, in groups of this size. */
    public const int GROUP = 25;

    public function __construct(private PauseRun $pause, private ResumeRun $resume, private StopRun $stop, private StepSchedule $schedule) {}

    /**
     * Each run is checked and changed on its own, so one that ended or belongs to someone else holds back nobody.
     *
     * @param  list<string>  $ids
     * @param  string  $detail  the reason to pause or stop, or the day to resume on
     * @return string|null the queued batch that goes on, or null when everyone was handled
     */
    public function execute(User $user, string $command, array $ids, string $detail, string $requestId): ?string
    {
        $workspace = $user->currentWorkspace;
        abort_unless($workspace && $user->can('viewAny', Sequence::class) && $user->can('create', Task::class), 403);
        Validator::make(['command' => $command, 'reason' => $detail, 'day' => $detail], [
            'command' => ['required', Rule::in(self::COMMANDS)],
            ...($command === 'resumed' ? ['day' => ['required', 'date_format:Y-m-d']] : ['reason' => ['required', 'max:255']]),
        ])->validate();
        if (count($ids) > self::GROUP) {
            $jobs = array_map(static fn (array $group): ChangeRunsJob => new ChangeRunsJob($workspace->id, $user->id, $command, $group, $detail, $requestId), array_chunk($ids, self::GROUP));

            return Bus::batch($jobs)->allowFailures()->onQueue('imports')->dispatch()->id;
        }

        foreach (Enrollment::query()->visibleTo($user)->whereKey($ids)->with('run.version')->get() as $row) {
            try {
                $this->change($user, $row, $command, $detail, $requestId);
            } catch (HttpException|ModelNotFoundException|ValidationException) {
                // It ended, moved on or belongs to someone else, so it stays as it is.
            }
        }

        return null;
    }

    private function change(User $user, Enrollment $row, string $command, string $detail, string $requestId): void
    {
        if ($command === 'stopped') {
            $this->stop->execute($user, $row, $detail, $requestId);

            return;
        }
        if ($command === 'paused') {
            $this->pause->execute($user, $row, $row->run->step_id, $detail, $requestId);

            return;
        }
        // Resuming a run that asks about a reply answers the question, and that takes a look at the reply.
        if ($row->pendingSignal() !== null) {
            return;
        }
        $definition = $row->definition();
        $date = $this->schedule->window(now()->addMinutes(2)->startOfMinute()->max(Date::parse($detail, $definition->timezone)), $definition);
        $this->resume->execute($user, $row, $row->run->step_id, $date, $requestId);
    }
}
