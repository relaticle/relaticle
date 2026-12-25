<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Enums\CrmEntity;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Actions\EnrollRecord;
use Relaticle\Sequences\Actions\RequestMailboxConsent;
use Relaticle\Sequences\Actions\StartEnrollmentBatch;
use Relaticle\Sequences\Data\BatchInput;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Data\SendingAllowance;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Livewire\Concerns\NotifiesRefusals;
use Relaticle\Sequences\Models\EnrollmentBatch;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\EnrollmentBatchQuery;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Queries\MailboxChoiceQuery;
use Relaticle\Sequences\Queries\PlanTermsQuery;
use Relaticle\Sequences\Queries\RecordChangesQuery;
use Relaticle\Sequences\Queries\SendingForecastQuery;

final class EnrollRecords extends Component
{
    use NotifiesRefusals;

    private const int SKIPPED_SHOWN = 50;

    #[Locked]
    public bool $opened = false;

    #[Locked]
    public ?string $versionId = null;

    #[Locked]
    public ?string $selected = null;

    /** @var array<string, string> */
    #[Locked]
    public array $sources = [];

    #[Locked]
    public int $previewAt = 0;

    /** @var array<string, string> */
    #[Locked]
    public array $requests = [];

    /** @var array<string, string> */
    #[Locked]
    public array $approvals = [];

    /** @var array<string, string> */
    #[Locked]
    public array $restarts = [];

    /** @var array<string, array{disposition: string, reason: string, enrollmentId: ?string, reviewRequest?: string}> */
    #[Locked]
    public array $results = [];

    /** @var array<string, array<string, mixed>> */
    public array $rows = [];

    public string $search = '';

    public string $startsOn = '';

    /** The mailbox everyone in this enrollment is written to from. */
    #[Locked]
    public ?string $mailboxId = null;

    /** The batch that starts these records in the background, set when they are too many to look at one by one. */
    #[Locked]
    public ?string $batchId = null;

    public bool $explained = false;

    /** @var array<string, true> */
    private array $reviewed = [];

    /** @var array<string, true> */
    private array $chosenAddresses = [];

    /** @param array<string, string> $sources */
    #[On('preview-sequence')]
    public function open(array $sources = [], ?string $versionId = null): void
    {
        abort_if(count($sources) > EnrollmentBatch::MAX_RECORDS, 422);
        $this->reset();
        $this->user();
        if (count($sources) > SequenceOperation::MAX_RECORDS) {
            $this->sources = $sources;
            $this->batchId = (string) Str::ulid();
        } else {
            foreach ($sources as $id => $type) {
                $this->add($type, $id);
            }
            $this->selected = array_key_first($sources);
        }
        $this->opened = true;
        $this->chooseVersion($versionId ?? $this->sequences()->first()?->published_version_id);
        $this->dispatch('show-enrollment');
    }

    #[On('open-batch')]
    public function openBatch(string $id): void
    {
        $batch = resolve(EnrollmentBatchQuery::class)->find($this->user(), $id);
        $this->reset();
        $this->batchId = $batch->id;
        $this->versionId = $batch->version_id;
        $this->startsOn = (string) $batch->input->startsOn;
        $this->mailboxId = $batch->input->mailboxId;
        $this->opened = true;
        $this->dispatch('show-enrollment');
    }

    // Opens the records that wait for a choice, as many as fit in the review.
    public function review(EnrollmentBatchQuery $batches): void
    {
        $batch = $batches->find($this->user(), (string) $this->batchId);
        $open = array_slice($batches->undecided($batch), 0, SequenceOperation::MAX_RECORDS);
        $this->open(array_intersect_key($batch->input->sources, array_flip($open)), Sequence::query()->findOrFail($batch->sequence_id)->published_version_id);
        $this->startsOn = (string) $batch->input->startsOn ?: $this->startsOn;
        $this->mailboxId = $batch->input->mailboxId ?? $this->mailboxId;
    }

    // Whoever started keeps the day they started with, so asking again repeats the same request.
    public function updatingStartsOn(): void
    {
        foreach (array_keys($this->completed()) as $id) {
            $this->rows[$id]['startsOn'] ??= $this->startsOn;
        }
    }

    public function updatedStartsOn(): void
    {
        if (! Date::hasFormat($this->startsOn, 'Y-m-d')) {
            $this->startsOn = '';
        }
        $this->planAgain();
    }

    // The choice holds for everyone who did not start yet, also for a record that had another owner.
    public function sendFrom(string $mailboxId): void
    {
        $user = $this->user();
        $choices = resolve(MailboxChoiceQuery::class)->for($user, $this->version($user) ?? abort(404));
        if (! in_array($mailboxId, array_column([...$choices['own'], ...$choices['teammates']], 'id'), true)) {
            Notification::make()->warning()->title(__('sequences::authority.consent'))->send();

            return;
        }
        $started = $this->completed();
        foreach (array_keys($this->rows) as $id) {
            if (isset($started[$id])) {
                $this->rows[$id]['mailboxId'] ??= $this->mailboxId;
            } else {
                unset($this->rows[$id]['mailboxId'], $this->rows[$id]['ownerId']);
            }
        }
        $this->mailboxId = $mailboxId;
        $this->planAgain();
    }

    public function askForMailbox(string $mailboxId, RequestMailboxConsent $request): void
    {
        $user = $this->user();
        $mailbox = ConnectedAccount::query()->with('user')->where('workspace_id', $user->currentWorkspace->id)->findOrFail($mailboxId);
        $request->execute($user, Sequence::query()->findOrFail(($this->version($user) ?? abort(404))->sequence_id), $mailbox);
        Notification::make()->success()->title(__('sequences::mail.mailbox.asked', ['name' => $mailbox->user?->name]))->send();
    }

    // The plan of everyone who did not start yet changed, so it is shown and approved again.
    private function planAgain(): void
    {
        $this->resetValidation();
        $started = $this->completed();
        $this->requests = array_intersect_key($this->requests, $started);
        $this->approvals = array_intersect_key($this->approvals, $started);
        $this->results = array_intersect_key($this->results, $started);
    }

    public function chooseVersion(?string $id): void
    {
        $this->reset('rows', 'requests', 'approvals', 'restarts', 'results');
        $this->resetValidation();
        $this->previewAt = now()->getTimestamp();
        $today = static fn (?string $version): string => now(SequenceVersion::query()->find($version)?->definition->timezone)->toDateString();
        // A day nobody chose stays today, also in the timezone of the next sequence.
        $this->startsOn = in_array($this->startsOn, ['', $today($this->versionId)], true) ? $today($id) : max($this->startsOn, $today($id));
        $this->versionId = $id;
        // The mailbox is stored from the start, so a new default later never replaces the one that was shown.
        $version = SequenceVersion::query()->find($id);
        $this->mailboxId = $version instanceof SequenceVersion ? resolve(SendingForecastQuery::class)->mailbox($this->user(), $version)?->id : null;
    }

    public function add(string $type, string $id): void
    {
        abort_unless(CrmEntity::tryFrom($type) && Str::isUlid($id), 422);
        $this->search = '';
        if (! isset($this->sources[$id]) && count($this->sources) >= SequenceOperation::MAX_RECORDS) {
            Notification::make()->warning()->title(__('sequences::enroll.limit', ['max' => SequenceOperation::MAX_RECORDS]))->send();

            return;
        }
        $this->sources[$id] = $type;
        $this->selected = $id;
    }

    public function remove(string $id): void
    {
        $this->resetValidation();
        unset($this->sources[$id], $this->rows[$id], $this->requests[$id], $this->approvals[$id], $this->restarts[$id], $this->results[$id]);
        if ($this->selected === $id) {
            $this->selected = array_key_first(array_diff_key($this->sources, $this->completed()));
        }
    }

    public function select(string $id): void
    {
        abort_unless(isset($this->sources[$id]), 422);
        $this->selected = $id;
        $this->reviewed[$id] = true;
    }

    public function updatedRows(mixed $value, ?string $key): void
    {
        if ($key === null || str_ends_with($key, '.notes')) {
            return;
        }

        $id = Str::before($key, '.');
        if ($key === "$id.ownerId") {
            $this->rows[$id]['mailboxId'] = $this->mailboxOf((string) $value);
        }
        if ($key === "$id.address") {
            $this->chosenAddresses[$id] = true;
        } else {
            $this->reviewed[$id] = true;
        }
    }

    public function follow(string $id, string $target): void
    {
        $this->select($id);
        $this->rows[$id]['target'] = $target;
        unset($this->rows[$id]['recipientId'], $this->rows[$id]['address'], $this->restarts[$id]);
    }

    public function recipient(string $id, string $person): void
    {
        $this->select($id);
        $this->rows[$id]['recipientId'] = $person;
        unset($this->rows[$id]['address'], $this->restarts[$id]);
    }

    public function restart(string $id): void
    {
        $this->select($id);
        $version = $this->version($this->user()) ?? abort(404);
        $preview = resolve(EnrollmentPreviewQuery::class)->preview($this->user(), $version, $this->input($id));
        if ($preview->restartId && $this->approvals[$id] === $preview->approval($version->id)) {
            $this->restarts[$id] = $preview->restartId;
            unset($this->requests[$id], $this->results[$id]);
        }
    }

    public function start(EnrollRecord $enroll, StartEnrollmentBatch $start): void
    {
        $user = $this->user();
        $version = $this->version($user) ?? abort(404);
        $this->resetValidation();
        if ($this->batchId !== null) {
            $start->execute($user, $version, $this->batchId, $this->sources, $this->startsOn, $this->mailboxId);
            $this->sources = [];
            $this->dispatch('sequence-batch-started');

            return;
        }
        $inputs = [];
        foreach ($this->sources as $id => $type) {
            abort_unless(isset($this->requests[$id], $this->approvals[$id]), 422);
            $inputs[$id] = $this->input($id);
        }
        $review = [];
        foreach ($inputs as $id => $input) {
            if (($this->results[$id]['reviewRequest'] ?? null) === $this->requests[$id]) {
                $review[] = $id;

                continue;
            }
            $result = $enroll->execute($user, $version, $input, $this->requests[$id]);
            $this->results[$id] = (array) $result;
            if ($result->disposition === 'review') {
                $review[] = $id;
                $this->results[$id]['reviewRequest'] = $this->requests[$id];
            }
        }
        if ($review !== []) {
            $this->select($review[0]);
            $this->search = '';
            if ($this->results[$review[0]]['reason'] === 'changed') {
                Notification::make()->warning()->title(__('sequences::progress.changed'))->send();
            }
        }

        $enrollment = $this->results[$this->selected]['enrollmentId'] ?? Arr::first(array_filter(array_column($this->results, 'enrollmentId')));
        if ($enrollment) {
            $this->opened = $review !== [];
            $this->dispatch('sequence-enrolled', sequenceId: $version->sequence_id, enrollment: $enrollment, partial: $this->opened,
                url: EditSequence::getUrl(['sequenceId' => $version->sequence_id, 'enrollment' => $enrollment]));
        }
    }

    /** @return array<string, string> */
    private function completed(): array
    {
        return array_filter(array_map(static fn (array $result): ?string => $result['disposition'] === 'review' ? null : $result['disposition'], $this->results));
    }

    private function input(string $id): EnrollmentInput
    {
        return EnrollmentInput::checked(CrmEntity::from($this->sources[$id]), $id, ['startsOn' => $this->startsOn, 'mailboxId' => $this->mailboxId, ...$this->rows[$id] ?? []],
            $this->previewAt, $this->approvals[$id] ?? null, $this->restarts[$id] ?? null);
    }

    // A record with another owner is written to from the mailbox of that person.
    private function mailboxOf(string $ownerId): ?string
    {
        if ($this->mailboxId === null) {
            return null;
        }
        $terms = resolve(PlanTermsQuery::class);
        $workspaceId = $this->user()->currentWorkspace->id;

        return ($terms->holders($workspaceId, [$this->mailboxId])[$this->mailboxId] ?? null) === $ownerId
            ? $this->mailboxId : $terms->mailbox($workspaceId, $ownerId)?->id;
    }

    /** @return array<string, list<array{key: string, label: string, text: ?string}>> */
    private function writes(SequenceVersion $version): array
    {
        $writes = [];
        foreach ($version->definition->steps as $step) {
            if ($step->kind === 'update') {
                $writes[$step->id] = resolve(RecordChangesQuery::class)->listed($version->workspace_id, $step, $version->definition->timezone);
            }
        }

        return $writes;
    }

    public function render(): View
    {
        if (! $this->opened) {
            return view('sequences::livewire.enroll-records');
        }

        $user = $this->user();
        $version = $this->version($user);
        if ($this->batchId !== null) {
            return view('sequences::livewire.enroll-records', ['version' => $version, 'sequences' => $this->sequences(), ...$this->batch($user, $version)]);
        }
        $previews = $version instanceof SequenceVersion ? $this->previews($user, $version) : [];
        $completed = $this->completed();
        $remaining = collect(array_diff_key($previews, $completed));
        $included = count(array_unique(array_filter(array_column($this->results, 'enrollmentId'))));
        $finished = $remaining->isEmpty() && $included > 0;
        [$members, $owners] = resolve(EnrollmentPreviewQuery::class)->members($user);
        $ready = $remaining->reject(static fn (EnrollmentPreview $row): bool => $row->reasons || $row->duplicate)->count();

        return view('sequences::livewire.enroll-records', [
            'version' => $version,
            'sequences' => $this->sequences(),
            'batch' => null,
            ...$this->sending($user, $version, $remaining->filter(fn (EnrollmentPreview $row): bool => $row->mailboxId === $this->mailboxId && ! $row->reasons && ! $row->duplicate)->count()),
            'members' => $members,
            'owners' => $owners,
            'matches' => resolve(EnrollmentPreviewQuery::class)->search($user, $this->search, array_keys($this->sources)),
            'previews' => $previews,
            'writes' => $version instanceof SequenceVersion ? $this->writes($version) : [],
            'sendsMail' => $version instanceof SequenceVersion && $version->definition->sendsMail(),
            'completed' => $completed,
            'included' => $included,
            'finished' => $finished,
            'active' => $remaining->get($this->selected),
            'ready' => $ready,
            'waiting' => $remaining->count() - $ready,
            'counts' => $remaining->countBy(static fn (EnrollmentPreview $preview): string => $preview->disposition()),
        ]);
    }

    /** @return array<string, mixed> */
    private function batch(User $user, ?SequenceVersion $version): array
    {
        $batches = resolve(EnrollmentBatchQuery::class);
        $batch = $this->sources === [] ? $batches->find($user, (string) $this->batchId) : null;
        if ($batch instanceof EnrollmentBatch) {
            return ['batch' => $batches->progress($batch), 'refusals' => [], 'skipped' => $this->explained ? $this->skipped($user, $batch) : [],
                ...$this->sending($user, $version, 0)];
        }

        return [
            'batch' => ['total' => count($this->sources), 'people' => new BatchInput($this->sources)->onlyPeople()], 'skipped' => [],
            'refusals' => $version instanceof SequenceVersion ? resolve(EnrollmentPreviewQuery::class)->refusals($user, $version, $this->mailboxId) : [],
            ...$this->sending($user, $version, count($this->sources)),
        ];
    }

    /** @return array{mailbox: ?ConnectedAccount, choices: array<string, list<array<string, mixed>>>, closed: bool, lastEmail: ?CarbonImmutable} */
    private function sending(User $user, ?SequenceVersion $version, int $people): array
    {
        $forecast = resolve(SendingForecastQuery::class);
        $mailbox = $version instanceof SequenceVersion ? $forecast->mailbox($user, $version, $this->mailboxId) : null;

        return [
            'mailbox' => $mailbox,
            'choices' => $version instanceof SequenceVersion ? resolve(MailboxChoiceQuery::class)->for($user, $version) : ['own' => [], 'teammates' => [], 'ask' => []],
            'closed' => $mailbox && SendingAllowance::of($mailbox)->isEmpty(),
            'lastEmail' => $version instanceof SequenceVersion && $mailbox ? $forecast->lastFirstEmail($user, $version, $people, $this->startsOn, $this->mailboxId)?->setTimezone($version->definition->timezone) : null,
        ];
    }

    /** @return array<string, array{name: string, reason: string}> */
    private function skipped(User $user, EnrollmentBatch $batch): array
    {
        $answers = array_slice(resolve(EnrollmentBatchQuery::class)->skipped($batch), 0, self::SKIPPED_SHOWN);
        $inputs = [];
        foreach (array_keys($answers) as $id) {
            $inputs[$id] = $batch->input->record($id, $user->id, $batch->created_at->getTimestamp());
        }
        $rows = resolve(EnrollmentPreviewQuery::class)->previewMany($user, SequenceVersion::query()->findOrFail($batch->version_id), $inputs);

        foreach ($rows as $id => $row) {
            $skipped[$id] = ['name' => $row->name, 'reason' => (string) __('sequences::bulk.'.($answers[$id] === 'existing' ? 'already' : 'nothing'))];
        }

        return $skipped ?? [];
    }

    /** @return array<string, EnrollmentPreview> */
    private function previews(User $user, SequenceVersion $version): array
    {
        $inputs = [];
        foreach ($this->sources as $id => $type) {
            $inputs[$id] = $this->input($id);
        }

        $previews = resolve(EnrollmentPreviewQuery::class)->previewMany($user, $version, $inputs);
        $defaults = [];
        foreach ($version->definition->steps as $step) {
            $defaults[$step->id] = Arr::only($step->toArray(), ['gap', 'unit', 'title', 'notes']);
        }

        foreach (array_diff_key($previews, $this->completed()) as $id => $preview) {
            $this->requests[$id] ??= (string) Str::ulid();
            $planShown = $id === $this->selected && isset($this->reviewed[$id]);
            if (! isset($this->approvals[$id]) || $planShown || isset($this->chosenAddresses[$id])) {
                $this->approvals[$id] = $preview->approval($version->id);
                if (isset($this->results[$id]['reviewRequest']) && $inputs[$id]->approval !== $this->approvals[$id]) {
                    $this->requests[$id] = (string) Str::ulid();
                }
            }
            $target = $preview->target;
            $this->rows[$id]['target'] ??= $target ? $target->getMorphClass().':'.$target->getKey() : '';
            $this->rows[$id]['ownerId'] ??= $preview->owner->id ?? $user->id;
            $this->rows[$id]['address'] ??= $preview->address;
            if ($id === $this->selected) {
                $this->rows[$id]['overrides'] = array_replace_recursive($defaults, $inputs[$id]->overrides);

                continue;
            }

            foreach ($this->rows[$id]['overrides'] ?? [] as $stepId => $changes) {
                if (! is_array($changes) || ! isset($defaults[$stepId])) {
                    continue;
                }
                foreach ($defaults[$stepId] as $field => $default) {
                    $value = $changes[$field] ?? null;
                    if ($value === $default || ($field === 'gap' && $value === (string) $default)) {
                        unset($this->rows[$id]['overrides'][$stepId][$field]);
                    }
                }
                if ($this->rows[$id]['overrides'][$stepId] === []) {
                    unset($this->rows[$id]['overrides'][$stepId]);
                }
            }
            if (($this->rows[$id]['overrides'] ?? null) === []) {
                unset($this->rows[$id]['overrides']);
            }
        }

        return $previews;
    }

    /** @return Collection<int, Sequence> the published sequences this member may enroll in */
    private function sequences(): Collection
    {
        $user = $this->user();

        return Sequence::query()->visibleTo($user)->whereNull('archived_at')->whereNotNull('published_version_id')->with('publishedVersion:id,ordinal', 'members')
            ->orderByDesc('enabled')->orderBy('name')->get(['id', 'workspace_id', 'author_id', 'access', 'name', 'published_version_id', 'enabled'])
            ->filter(static fn (Sequence $sequence): bool => $user->can('enroll', $sequence))->values();
    }

    private function version(User $user): ?SequenceVersion
    {
        $version = SequenceVersion::query()->find($this->versionId);
        abort_unless(! $version instanceof SequenceVersion || $user->can('enroll', Sequence::query()->findOrFail($version->sequence_id)), 403);

        return $version;
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant())
            && $user->can('viewAny', Sequence::class) && $user->can('create', Task::class), 403);

        return $user;
    }
}
