<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Models\User;
use App\Support\LikePattern;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\Sequences\Actions\ApproveMessage;
use Relaticle\Sequences\Actions\ChangeRuns;
use Relaticle\Sequences\Actions\ConfirmRecordChange;
use Relaticle\Sequences\Actions\ResolveMatch;
use Relaticle\Sequences\Actions\ResolveOverlap;
use Relaticle\Sequences\Actions\ResolveProposal;
use Relaticle\Sequences\Actions\ResumeRun;
use Relaticle\Sequences\Actions\RetryReminder;
use Relaticle\Sequences\Actions\ReviewPreparedStep;
use Relaticle\Sequences\Actions\SettleMessage;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Livewire\Concerns\NotifiesRefusals;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Queries\EnrollmentBatchQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\EntryQuery;
use Relaticle\Sequences\Queries\RunProgressQuery;
use Relaticle\Sequences\Queries\SequenceReportQuery;

#[On('ai-write-completed')]
#[On('sequence-published')]
#[On('sequence-batch-started')]
final class Recipients extends Component
{
    use NotifiesRefusals;

    #[Locked]
    public string $sequenceId;

    #[Locked]
    public ?string $selected = null;

    #[Locked]
    public ?string $preferred = null;

    #[Locked]
    public ?string $proposal = null;

    /** The waiting message whose text is being changed. */
    #[Locked]
    public ?string $editing = null;

    #[Locked]
    public int $limit = 50;

    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $outcome = '';

    #[Url(except: '')]
    public string $owner = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    /** @var list<string> the runs ticked for a change of many */
    public array $chosen = [];

    /** Every run under the current filters, also the ones the list does not show yet. */
    public bool $everyone = false;

    /** The filters the ticks were made under. Other filters void them. */
    #[Locked]
    public string $scope = '';

    #[Locked]
    public ?string $asking = null;

    public string $reason = '';

    public string $resumesOn = '';

    /** @var array{batch: ?string, command: string, request: string, asked: int}|null the change that runs */
    #[Locked]
    public ?array $changing = null;

    private ?Sequence $sequence = null;

    public function mount(string $sequenceId, ?string $enrollment = null): void
    {
        $this->sequenceId = $sequenceId;
        if ($enrollment) {
            $this->select($enrollment);
        }
    }

    #[On('show-recipients')]
    public function show(string $enrollment): void
    {
        $this->reset('search', 'status', 'outcome', 'owner', 'from', 'to', 'limit');
        $this->select($enrollment);
    }

    public function select(string $id): void
    {
        $this->resetValidation();
        $this->preferred = $this->rows()->findOrFail($id)->id;
        $this->proposal = null;
        $this->editing = null;
    }

    public function selectProposal(string $id): void
    {
        $this->resetValidation();
        $this->proposal = $this->proposals()->findOrFail($id)->id;
    }

    public function accept(string $id, ResolveProposal $resolve): void
    {
        abort_unless($this->proposal === $id, 409);
        $this->resetValidation();
        try {
            $enrollment = $resolve->execute($this->user(), $this->proposals()->findOrFail($id), true);
        } catch (ValidationException $e) {
            $this->refuse('proposal', __('sequences::trigger.refused', ['reason' => Arr::first(Arr::flatten($e->errors()))]));

            return;
        }
        $this->proposal = null;
        $this->preferred = $enrollment;
        $this->status = '';
    }

    public function dismiss(string $id, ResolveProposal $resolve): void
    {
        abort_unless($this->proposal === $id, 409);
        $this->resetValidation();
        $resolve->execute($this->user(), $this->proposals()->findOrFail($id), false);
        $open = $this->proposals()->where('state', Proposal::OPEN);
        $this->proposal = (clone $open)->where('id', '<', $id)->orderByDesc('id')->value('id') ?? $open->orderBy('id')->value('id');
    }

    public function more(): void
    {
        $this->limit += 50;
    }

    public function clearFilters(): void
    {
        $this->reset('status', 'outcome', 'owner', 'from', 'to', 'limit');
    }

    public function ask(?string $command): void
    {
        abort_unless($command === null || in_array($command, ChangeRuns::COMMANDS, true), 422);
        $this->resetValidation();
        $this->asking = $command;
        $this->reason = '';
        $this->resumesOn = today($this->user()->effectiveTimezone())->toDateString();
    }

    public function change(ChangeRuns $change): void
    {
        $user = $this->user();
        abort_unless($this->asking !== null, 409);
        $this->resetValidation();
        $rows = $this->taken($user, resolve(SequenceReportQuery::class))->get('sequence_enrollments.id');
        $ids = array_values($rows->map(static fn (Enrollment $row): string => $row->id)->all());
        $request = (string) Str::ulid();
        $batch = $change->execute($user, $this->asking, $ids, $this->asking === 'resumed' ? $this->resumesOn : trim($this->reason), $request);
        $this->changing = ['batch' => $batch, 'command' => $this->asking, 'request' => $request, 'asked' => count($ids)];
        $this->reset('asking', 'chosen', 'everyone', 'reason');
        $this->settleChange();
    }

    public function settleChange(): void
    {
        if ($this->changing === null || ($this->changing['batch'] !== null && Bus::findBatch($this->changing['batch'])?->finished() === false)) {
            return;
        }
        ['command' => $command, 'request' => $request, 'asked' => $asked] = $this->changing;
        $this->changing = null;
        $done = RunEvent::query()->whereIn('run_id', $this->rows()->select('run_id'))->where('event_key', RunEvent::commandKey($this->user()->id, $request))->count();
        $notice = Notification::make()->title(trans_choice("sequences::bulk.changed.$command", $done));
        $done === $asked ? $notice->success() : $notice->warning()->body(trans_choice('sequences::bulk.unchanged', $asked - $done));
        $notice->send();
    }

    public function refreshStep(string $enrollment): void
    {
        if ($this->selected === $enrollment) {
            $this->preferred = $enrollment;
            $this->status = '';
            $this->editing = null;
            $this->resetValidation();
        }
    }

    public function resolve(string $id, bool $approve, ResolveOverlap $resolve): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $resolve->execute($this->user(), $this->rows()->findOrFail($id), $approve);
        $this->preferred = $id;
        $this->status = '';
    }

    public function retry(string $id, string $stepId, string $eventKey, RetryReminder $retry): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $retry->execute($this->user(), $this->rows()->findOrFail($id), $stepId, $eventKey);
        $this->preferred = $id;
        $this->status = '';
    }

    public function review(string $id, string $stepId, string $hold, ReviewPreparedStep $review): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        try {
            $review->execute($this->user(), $this->rows()->findOrFail($id), $stepId, $hold, (string) Str::ulid());
        } catch (ValidationException $e) {
            throw_unless(isset($e->errors()['stale']), $e);
            $this->refuse('review', __('sequences::variables.review_stale'));
        }
        $this->preferred = $id;
        $this->status = '';
    }

    public function edit(?string $messageId): void
    {
        $this->resetValidation();
        $this->editing = $messageId;
    }

    public function approve(string $id, string $messageId, string $revision, ApproveMessage $approve): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $row = $this->rows()->findOrFail($id);
        try {
            $approve->execute($this->user(), SequenceMessage::query()->where('run_id', $row->run_id)->findOrFail($messageId), $revision);
        } catch (ValidationException $e) {
            throw_unless(isset($e->errors()['message']), $e);
            $this->refuse('message', $e->errors()['message'][0]);
        }
        $this->preferred = $id;
        $this->status = '';
    }

    public function settle(string $id, string $messageId, string $choice, ?string $at = null): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $row = $this->rows()->findOrFail($id);
        $format = 'Y-m-d\TH:i';
        $sentAt = $at !== null && Date::hasFormat($at, $format) ? Date::createFromFormat('!'.$format, $at, $row->definition()->timezone)->utc() : null;
        try {
            resolve(SettleMessage::class)->execute($this->user(), SequenceMessage::query()->where('run_id', $row->run_id)->findOrFail($messageId), $choice, $sentAt);
        } catch (ValidationException $e) {
            throw_unless(isset($e->errors()['message']), $e);
            $this->refuse('message', $e->errors()['message'][0]);
        }
        $this->preferred = $id;
        $this->status = '';
    }

    public function confirmChange(string $id, string $stepId, string $seen, ConfirmRecordChange $confirm): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        try {
            $confirm->execute($this->user(), $this->rows()->findOrFail($id), $stepId, $seen);
        } catch (ValidationException $e) {
            throw_unless(isset($e->errors()['change']), $e);
            $this->refuse('change', $e->errors()['change'][0]);
        }
        $this->preferred = $id;
        $this->status = '';
    }

    public function confirmMatch(string $id, string $signalId, ResolveMatch $resolve): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $resolve->execute($this->user(), $this->rows()->findOrFail($id), $signalId, (string) Str::ulid());
        $this->preferred = $id;
        $this->status = '';
    }

    public function declineMatch(string $id, string $signalId, ResumeRun $resume): void
    {
        abort_unless($this->selected === $id, 409);
        $this->resetValidation();
        $row = $this->rows()->findOrFail($id);
        $run = $row->run()->withCount('events')->firstOrFail();
        $row->setRelation('run', $run);
        if ($row->pendingSignal() !== $signalId) {
            throw ValidationException::withMessages(['stale' => __('sequences::work.stale')]);
        }
        $resume->execute($this->user(), $row, $run->step_id, null, (string) Str::ulid(), $run->events_count);
        $this->preferred = $id;
        $this->status = '';
    }

    public function render(SequenceReportQuery $reports): View
    {
        $user = $this->user();
        $report = $this->report($reports, $user);
        if ($this->scope !== $this->filterKey()) {
            $this->reset('chosen', 'everyone', 'asking');
            $this->scope = $this->filterKey();
        }
        $filters = array_filter($report['filters']);
        $query = $reports->listed($user, $this->sequenceId, [...$filters, 'status' => $this->status], $this->search);
        $changesAll = $user->can('changeRuns', [$this->sequence(), Enrollment::STOPPED]);
        $selects = ($changesAll && $this->asking !== null) || $this->rows()->whereNull('ended_at')->changeable($user, $this->sequence(), Enrollment::STOPPED)->exists();
        $rows = (clone $query)->with('run.steps', 'recipient.media')->urgentFirst()->limit($this->limit + 1)->get();
        $more = $rows->count() > $this->limit;
        $rows = $rows->take($this->limit);
        $preferred = $this->preferred ?? $this->selected;
        if ($more && $preferred && $rows->doesntContain($preferred)) {
            $selected = $query->with('run.steps', 'recipient.media')->find($preferred);
            if ($selected) {
                $rows->prepend($selected);
            }
        }
        $rows->filter(static fn (Enrollment $row): bool => $row->run->state === 'failed')->loadMissing('run.events');
        $proposals = $filters === [] ? $this->proposed() : new Collection;
        $more = $more || $proposals->count() > $this->limit;
        $proposals = $proposals->take($this->limit);
        $undecided = $reports->runs($user, Arr::except($filters, 'status'), $this->sequenceId)->needingDecision()->count();
        $this->proposal = ($proposals->find($this->proposal) ?? ($rows->isEmpty() ? $proposals->first() : null))?->id;
        $active = $this->proposal ? null : ($rows->find($preferred) ?? $rows->first());
        $this->selected = $active?->id;
        $canEnroll = $user->can('enroll', $this->sequence());
        $progress = $active ? resolve(RunProgressQuery::class)->forUser($user, $active) : null;

        return view('sequences::livewire.recipients', [
            'rows' => $rows, 'more' => $more, 'active' => $active, 'report' => $report,
            'opened' => $this->status === Enrollment::DECISION ? $undecided : $report['opened'],
            'undecided' => $undecided + (Arr::except($filters, 'status') === [] ? $report['proposals'] : 0),
            'count' => $report['proposals'] + ($filters === [] ? $report['runs'] : $reports->runs($user, [], $this->sequenceId)->count()),
            'batch' => $canEnroll ? resolve(EnrollmentBatchQuery::class)->open($user, $this->sequenceId) : null,
            'ticked' => $this->everyone ? $this->ticked($user, $reports)->count() : count($this->chosen),
            'takes' => $this->asking === null ? 0 : $this->taken($user, $reports)->count(),
            'commands' => array_filter(ChangeRuns::COMMANDS, fn (string $command): bool => $user->can('changeOwnRuns', [$this->sequence(), $command]) || $user->can('changeRuns', [$this->sequence(), $command])),
            'selects' => $selects, 'changesAll' => $changesAll,
            'proposals' => $proposals, 'entry' => resolve(EntryQuery::class),
            'canEnroll' => $canEnroll,
            'versionId' => $this->sequence()->published_version_id,
            'labels' => resolve(EnrollmentPreviewQuery::class)->progressLabels($user, $rows),
            'progress' => $progress,
            'recovery' => ($progress['state'] ?? null) === 'failed' && ! $progress['hold'] && ! $progress['automation'] ? $this->recovery($active->blockEvent() ?? $progress['events']->last()) : null,
        ]);
    }

    private function filterKey(): string
    {
        return json_encode($this->only('status', 'outcome', 'owner', 'from', 'to', 'search'), JSON_THROW_ON_ERROR);
    }

    /** @return Builder<Enrollment> the runs the asked command changes */
    private function taken(User $user, SequenceReportQuery $reports): Builder
    {
        return $this->ticked($user, $reports)->taking((string) $this->asking)->changeable($user, $this->sequence(), (string) $this->asking);
    }

    /** @return Builder<Enrollment> */
    private function ticked(User $user, SequenceReportQuery $reports): Builder
    {
        $listed = $reports->listed($user, $this->sequenceId, $this->only('status', 'outcome', 'owner', 'from', 'to'), $this->search)
            ->changeable($user, $this->sequence(), Enrollment::STOPPED);

        return $this->everyone && $this->scope === $this->filterKey() ? $listed : $listed->whereKey($this->chosen);
    }

    /**
     * A filter value from a link that nobody defined is dropped, so the list shows every run instead of an error.
     *
     * @return array<string, mixed>
     */
    private function report(SequenceReportQuery $reports, User $user): array
    {
        $sequence = $this->sequence();
        $filters = fn (): array => [...$this->only('outcome', 'owner', 'from', 'to'), 'status' => $this->status === Enrollment::DECISION ? '' : $this->status];
        try {
            return $reports->forUser($user, $sequence, $filters());
        } catch (ValidationException $e) {
            $this->reset(...array_keys($e->errors()));

            return $reports->forUser($user, $sequence, $filters());
        }
    }

    /** @return list<string> */
    protected function inlineErrors(): array
    {
        return ['reason', 'day'];
    }

    private function recovery(RunEvent $event): string
    {
        $reason = $event->blockReason();
        if ($reason === null) {
            return __('sequences::progress.exhausted');
        }
        if ($reason === 'workspace') {
            return __('sequences::progress.restore_workspace');
        }

        $field = TaskField::tryFrom($reason);

        return $field ? __('sequences::progress.restore_field', [
            'field' => $field->getDisplayName(),
            'type' => CustomAttributesType::getFieldType($field->getFieldType())->label,
        ]) : __('sequences::progress.check_access');
    }

    /** @return Collection<int, Proposal> */
    private function proposed(): Collection
    {
        $query = $this->proposals()->where('state', Proposal::OPEN);
        if (filled($this->search)) {
            $pattern = '%'.LikePattern::escape(trim($this->search)).'%';
            $query->whereHasMorph('target', array_column(CrmEntity::linkable(), 'value'),
                static fn (Builder $record, string $model): Builder => $record
                    ->where(CrmEntity::from((string) array_search($model, CrmEntity::morphMap(), true))->titleColumn(), 'ilike', $pattern));
        }

        return $query->with('target', 'recipient.media')->orderByDesc('id')->limit($this->limit + 1)->get();
    }

    /** @return Builder<Proposal> */
    private function proposals(): Builder
    {
        return Proposal::query()->visibleTo($this->user())->where('sequence_id', $this->sequenceId);
    }

    /** @return Builder<Enrollment> */
    private function rows(): Builder
    {
        return Enrollment::query()->visibleTo($this->user())->where('sequence_id', $this->sequenceId);
    }

    private function sequence(): Sequence
    {
        return $this->sequence ??= Sequence::query()->findOrFail($this->sequenceId);
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()) && $user->can('view', $this->sequence()), 403);

        return $user;
    }
}
