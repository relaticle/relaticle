<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Filament\Components\RecordChip;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Relaticle\Sequences\Actions\OptOutRun;
use Relaticle\Sequences\Actions\PauseRun;
use Relaticle\Sequences\Actions\ReassignStep;
use Relaticle\Sequences\Actions\RecordContact;
use Relaticle\Sequences\Actions\ResolveStep;
use Relaticle\Sequences\Actions\ResumeRun;
use Relaticle\Sequences\Actions\StopRun;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\Concerns\NotifiesRefusals;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Queries\DeliveryQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\RunProgressQuery;
use Relaticle\Sequences\Queries\SequencesQuery;

final class StepControls extends Component
{
    use NotifiesRefusals;

    public const array FIELDS = ['date', 'reason', 'assignee'];

    private const string DATE_FORMAT = 'Y-m-d\TH:i';

    #[Locked]
    public string $enrollmentId;

    #[Locked]
    public ?string $taskId = null;

    #[Locked]
    public ?string $recordId = null;

    #[Locked]
    public bool $progress = false;

    #[Locked]
    public ?string $stepId = null;

    #[Locked]
    public string $requestId;

    #[Locked]
    public int $revision;

    #[Locked]
    public ?string $saved = null;

    public string $date = '';

    public string $reason = '';

    public string $assignee = '';

    public function mount(string $enrollmentId, bool $progress = false, ?string $taskId = null, ?string $recordId = null): void
    {
        $this->recordId = $recordId;
        $this->enrollmentId = $enrollmentId;
        $this->progress = $progress;
        $this->taskId = $taskId;
        $this->resetValidation();
        $this->loadStep();
    }

    public function apply(string $result): void
    {
        $this->resetValidation();
        $this->saved = null;
        $actor = $this->user();
        $row = $this->row();
        try {
            if ($this->stepId === null) {
                throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
            }
            match ($result) {
                'stopped' => resolve(StopRun::class)->execute($actor, $row, $this->reason, $this->requestId),
                'paused' => resolve(PauseRun::class)->execute($actor, $row, $this->stepId, $this->reason, $this->requestId, $this->revision),
                'resumed' => resolve(ResumeRun::class)->execute($actor, $row, $this->stepId, $this->date($row, 'new_date'), $this->requestId, $this->revision),
                'reassigned' => resolve(ReassignStep::class)->execute($actor, $row, $this->stepId, $this->assignee, $this->requestId, $this->revision),
                'opted_out' => resolve(OptOutRun::class)->execute($actor, $row, $this->stepId, $this->requestId, $this->revision),
                RecordContact::EVENT => resolve(RecordContact::class)->execute($actor, $row, $this->date($row, 'attempt'), $this->requestId, $this->revision),
                default => resolve(ResolveStep::class)->execute($actor, $row, $this->stepId,
                    new StepOutcome($result, $result === 'skipped' ? null : $this->date($row, 'attempt'), $this->revision, $this->taskId), $this->requestId),
            };
            $this->saved = $result;
            Notification::make()->success()->title(__('sequences::progress.'.$result))
                ->body(e((string) Sequence::query()->visibleTo($actor)->whereKey($row->sequence_id)->value('name')))->send();
        } catch (ValidationException $e) {
            throw_unless(isset($e->errors()['stale']), $e);
            $this->refuse('stale', __('sequences::work.stale'));
        }
        $this->loadStep();
        $this->dispatch('step-updated', enrollment: $this->enrollmentId, task: $this->taskChanges());
    }

    public function render(): View
    {
        $actor = $this->user();
        $row = $this->row();
        $sequence = Sequence::query()->findOrFail($row->sequence_id);
        $stops = ! $row->ended_at && $row->changeableBy($actor, Enrollment::STOPPED);
        if ($actor->cannot('view', $sequence)) {
            return view('sequences::components.own-hidden-run', ['canStop' => $stops && $this->stepId !== null]);
        }
        $definition = $row->definition();
        $steps = $row->remaining($definition);
        $step = $steps[0];
        $live = ! $row->ended_at && $this->stepId === $step->id;
        $manages = $row->changeableBy($actor, 'paused');
        $acts = $live && ($manages || $row->changeableBy($actor, $step->outcomes()[0] ?? 'paused'));
        $matchNeeded = $row->pendingSignal() !== null;
        $members = User::query()->memberOf($actor->currentWorkspace)->orderBy('name')->pluck('name', 'id');
        $suppressed = $row->address !== null && resolve(DeliveryQuery::class)->suppressed($row->workspace_id, [$row->address]) !== [];

        return view('sequences::components.resolve-step', [
            'sequence' => $sequence, 'step' => $step, 'state' => $row->run->state, 'zone' => $definition->timezone,
            'status' => $row->progressState(), 'live' => $live, 'ended' => $row->ended_at !== null, 'matchNeeded' => $matchNeeded, 'automation' => $row->automationHold(),
            'card' => $this->progress ? null : [
                'place' => $this->place($row, $definition, count($steps)), 'planned' => $live ? $this->planned($row, $definition) : null, 'about' => $this->about($actor, $row),
                'note' => $live ? $this->note($actor, $row, $steps, $members, $definition->timezone) : null, 'warning' => $live ? $this->warning($actor, $row, $suppressed) : null,
            ],
            'address' => $row->address, 'suppressed' => $suppressed,
            'canSkip' => $live && $row->canSkip($step) && $row->changeableBy($actor, 'skipped'), 'overdue' => $row->isOverdue($actor->effectiveTimezone()),
            'url' => EditSequence::getUrl(['sequenceId' => $sequence->id, 'enrollment' => $row->id]),
            'members' => $members,
            'canAct' => $acts, 'canManage' => $manages, 'canStop' => $live && $stops,
            'canContact' => $manages && ! $matchNeeded && in_array($row->run->state, RecordContact::FROM, true),
            'now' => now()->setTimezone($definition->timezone)->format(self::DATE_FORMAT),
        ]);
    }

    private function place(Enrollment $row, Definition $definition, int $remaining): string
    {
        $total = count($row->input()->steps($definition));

        return __('sequences::progress.step_of', ['number' => $total - $remaining + 1, 'total' => $total]);
    }

    // A paused run has no date until someone resumes it with a new one.
    private function planned(Enrollment $row, Definition $definition): ?CarbonImmutable
    {
        return $row->run->state === 'paused' ? null
            : $row->run->steps->firstWhere('step_id', $row->run->step_id)?->planned_at->setTimezone($definition->timezone);
    }

    /** @return array{name: string, icon: string}|null the person a run writes to, or on that person's own page the other record it follows */
    private function about(User $actor, Enrollment $row): ?array
    {
        $own = $this->recordId !== null && $this->recordId === $row->recipient_id;
        if ($own && $row->recipient_id === $row->target_id) {
            return null;
        }
        $name = $own ? $row->protected_values['target'] ?? null : resolve(EnrollmentPreviewQuery::class)->recipientLabel($actor, $row);

        return $name === null ? null : ['name' => $name, 'icon' => ($own ? CrmEntity::from($row->target_type) : CrmEntity::People)->icon()];
    }

    /**
     * @param  non-empty-list<Step>  $steps
     * @param  Collection<string, string>  $members
     * @return ?string why the run is paused, or who does what it waits for when that is not the reader
     */
    private function note(User $actor, Enrollment $row, array $steps, Collection $members, string $zone): ?string
    {
        $progress = resolve(RunProgressQuery::class);
        $status = $row->progressState();
        $waitsForSomeone = match ($status) {
            'paused' => $row->awayUntil() instanceof CarbonImmutable,
            'open' => $row->assignee($steps[0]) !== $actor->id,
            'approval_needed', 'review_needed', 'match_needed', 'failed' => ! $row->decidedBy($actor),
            default => false,
        };
        if ($waitsForSomeone) {
            return $progress->next($row, $steps, $members, $zone);
        }

        return $status === 'paused' ? $progress->cause($row) : null;
    }

    private function warning(User $actor, Enrollment $row, bool $suppressed): ?string
    {
        $decides = $row->decidedBy($actor);
        $match = $decides ? resolve(SequencesQuery::class)->match($row) : null;

        return match ($row->progressState()) {
            'review_needed' => $decides ? (string) __($row->blockReason() === 'review' ? 'sequences::variables.held_changes' : 'sequences::variables.held_values') : null,
            'match_needed' => $match === null ? null : SequenceSignal::question($match['kind'], $match['reason'] ?? 'ambiguous'),
            'automation_held' => $suppressed && $row->automationHold() === 'suppressed' ? null : $row->automationHoldText(),
            'failed' => $row->failureText(),
            default => null,
        };
    }

    /** @return list<string> */
    protected function inlineErrors(): array
    {
        return self::FIELDS;
    }

    private function hasOpenTask(Enrollment $row): bool
    {
        return $row->reminders()->whereNull('closed_at')->where('step_id', $row->run->step_id)->where('task_id', $this->taskId)->exists();
    }

    /** @return array<string, mixed> */
    private function taskChanges(): array
    {
        if (! $this->taskId || $this->saved === 'paused') {
            return [];
        }

        $task = Task::query()->with('customAttributeValues.customAttribute')->find($this->taskId);
        if (! $task || $this->user()->cannot('update', $task)) {
            return [];
        }
        $changes = [];
        if (! $this->saved || $this->saved === 'reassigned') {
            $changes['assignees'] = $task->assignees()->memberOf($this->user()->currentWorkspace)->get()->map(static fn (User $member): array => [
                'value' => $member->id, 'name' => $member->name, 'html' => RecordChip::forRecord($member)->toHtml(),
            ]);
        }
        $values = $task->customAttributeValues->keyBy('customAttribute.code');
        if (! $this->saved || $this->saved === 'resumed') {
            $changes['due_date'] = $values->get(TaskField::DUE_DATE->value)?->datetime_value?->setTimezone(FilamentTimezone::get())->toDateTimeString();
        }
        if (! in_array($this->saved, ['reassigned', 'resumed'], true)) {
            $changes['status'] = $values->get(TaskField::STATUS->value)?->getValue();
        }

        return $changes;
    }

    private function date(Enrollment $row, string $label): CarbonImmutable
    {
        $format = self::DATE_FORMAT;
        $this->validate(['date' => ['required', 'date_format:'.$format]], attributes: [
            'date' => __("sequences::work.$label"),
        ]);
        $date = Date::createFromFormat('!'.$format, $this->date, $row->definition()->timezone);
        if ($date->format($format) !== $this->date) {
            throw ValidationException::withMessages(['date' => __('sequences::work.invalid')]);
        }

        return $date->utc();
    }

    private function loadStep(): void
    {
        $row = $this->row();
        $definition = $row->definition();
        $this->stepId = $this->taskId && ! $this->hasOpenTask($row) ? null : $row->run->step_id;
        $this->revision = $row->run->events_count;
        $this->requestId = (string) Str::ulid();
        $this->date = $row->run->state === 'paused' ? '' : now()->setTimezone($definition->timezone)->format(self::DATE_FORMAT);
        $this->assignee = $row->assignee($row->remaining($definition)[0]) ?? '';
        $this->reason = '';
    }

    private function row(): Enrollment
    {
        $row = Enrollment::query()->visibleTo($this->user())->findOrFail($this->enrollmentId);
        $row->setRelation('run', $row->run()->withCount('events')->firstOrFail());

        return $row;
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()), 403);

        return $user;
    }
}
