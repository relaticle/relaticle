<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Enums\CustomAttributes\TaskField;
use App\Filament\Components\RecordChip;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Contracts\View\View;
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
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\Concerns\NotifiesRefusals;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\DeliveryQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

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

    public function render(EnrollmentPreviewQuery $previews): View
    {
        $actor = $this->user();
        $row = $this->row();
        $sequence = Sequence::query()->findOrFail($row->sequence_id);
        $stops = ! $row->ended_at && $row->changeableBy($actor, Enrollment::STOPPED);
        if ($actor->cannot('view', $sequence)) {
            return view('sequences::components.own-hidden-run', ['canStop' => $stops && $this->stepId !== null]);
        }
        $definition = $row->definition();
        $step = $row->remaining($definition)[0];
        $live = ! $row->ended_at && $this->stepId === $step->id;
        $manages = $row->changeableBy($actor, 'paused');
        $acts = $live && ($manages || $row->changeableBy($actor, $step->outcomes()[0] ?? 'paused'));
        $hold = $row->blockReason();
        $status = $row->progressState();
        $matchNeeded = $row->pendingSignal() !== null;

        return view('sequences::components.resolve-step', [
            'sequence' => $sequence, 'step' => $step, 'state' => $row->run->state, 'zone' => $definition->timezone,
            'status' => $status, 'matchNeeded' => $matchNeeded, 'hold' => in_array($hold, Enrollment::HOLDS, true) ? $hold : null, 'automation' => $row->automationHold(), 'automationText' => $this->progress ? null : $row->automationHoldText(),
            'about' => $this->progress ? null : $this->about($actor, $row, $previews), 'address' => $row->address,
            'suppressed' => $row->address !== null && resolve(DeliveryQuery::class)->suppressed($row->workspace_id, [$row->address]) !== [],
            'canSkip' => $live && $row->canSkip($step) && $row->changeableBy($actor, 'skipped'), 'overdue' => $row->isOverdue($actor->effectiveTimezone()),
            'url' => EditSequence::getUrl(['sequenceId' => $sequence->id, 'enrollment' => $row->id]),
            'members' => User::query()->memberOf($actor->currentWorkspace)->orderBy('name')->pluck('name', 'id'),
            'canAct' => $acts, 'canManage' => $manages, 'canStop' => $live && $stops,
            'canContact' => $manages && ! $matchNeeded && in_array($row->run->state, RecordContact::FROM, true),
            'now' => now()->setTimezone($definition->timezone)->format(self::DATE_FORMAT),
        ]);
    }

    // On the page of the person it writes to, a run names the record it follows. Everywhere else it names the person.
    private function about(User $actor, Enrollment $row, EnrollmentPreviewQuery $previews): ?string
    {
        return $this->recordId !== null && $this->recordId === $row->recipient_id && $this->recordId !== $row->target_id
            ? $row->protected_values['target'] ?? null
            : $previews->recipientLabel($actor, $row);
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
