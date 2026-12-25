<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Contracts\Entitlements;
use App\Enums\CrmEntity;
use App\Models\Favorite;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Support\LikePattern;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Relaticle\EmailIntegration\Data\AgentConnection;
use Relaticle\Sequences\Data\AutomationHold;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Variable;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceSignal;
use Relaticle\Sequences\Models\SequenceSuppression;
use Relaticle\Sequences\Models\SequenceVersion;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class SequencesQuery
{
    /** @var list<string> the parts of a run that tell what its sequence says */
    private const array SEQUENCE_CONTENT = ['step', 'message', 'hold', 'automation_hold', 'change'];

    /** @var list<string> */
    public const array GROUPS = ['status', 'author'];

    /** @var array<string, string> what each of SequenceOperation::SORTS orders by */
    private const array SORT_COLUMNS = ['name' => 'name', 'created_at' => 'created_at', 'last_activity' => 'last_activity_at', 'in_progress' => 'in_progress'];

    public function __construct(
        private EnrollmentPreviewQuery $previews,
        private VariableValuesQuery $variables,
        private StageOptionsQuery $stages,
        private AuthorityQuery $authority,
        private DeliveryQuery $delivery,
        private RecordChangesQuery $changes,
        private EntryQuery $entry,
        private SequenceReportQuery $report,
        private Entitlements $entitlements,
        private ConversationQuery $conversation,
    ) {}

    public function authorize(User $user): void
    {
        if ($user->cannot('viewAny', Sequence::class)) {
            $this->requirePlan($user, SequenceOperation::LIST);
            abort(403);
        }
    }

    /**
     * Reading and stopping outlive the plan. Everything else asks for it.
     *
     * @param  array<string, mixed>  $row
     */
    public function requirePlan(User $user, string $operation, array $row = []): void
    {
        if ($operation === SequenceOperation::COMMAND && ($row['command'] ?? null) === Enrollment::STOPPED) {
            return;
        }
        $workspace = $user->currentWorkspace;
        abort_if($workspace instanceof Workspace && ! $this->entitlements->allowsSequences($workspace), 402, (string) __('sequences::subscribe.required'));
    }

    /**
     * @return array{data: list<array<string, mixed>>, total?: int, from?: int, page?: int, has_more?: bool}
     */
    public function read(User $user, string $operation, mixed $data, ?AgentConnection $connection = null): array
    {
        $this->authorize($user);
        if ($operation === SequenceOperation::PREVIEW) {
            $this->requirePlan($user, $operation);
        }
        $request = new SequenceOperation($operation);
        $input = $request->input($data);

        return match ($operation) {
            SequenceOperation::LIST => $this->page($this->library($user, $input), $input, function (array $rows): array {
                $states = $this->authority->states($rows);

                return array_map(fn (Sequence $row): array => $this->sequence($row, automation: $states[$row->id]), $rows);
            }),
            SequenceOperation::RUNS => $this->page($this->runs($user, $input), $input, function (array $rows) use ($user): array {
                $suppressed = $rows === [] ? [] : $this->delivery->suppressed($rows[0]->workspace_id, array_map(static fn (Enrollment $row): ?string => $row->address, $rows));
                $this->delivery->loadEmails(new Collection($rows));
                $this->conversation->loadAnswered($user, $rows);

                return array_map(fn (Enrollment $row): array => $this->run($user, $row, $suppressed), $rows);
            }),
            SequenceOperation::GET => ['data' => [[
                ...$this->sequence($sequence = $this->find($user, (string) $input['sequence_id']), detail: true),
                'entry' => $this->entry($user, $sequence),
                'variables' => array_values(array_map(static fn (Variable $variable): array => $variable->toArray(), $this->variables->catalog($user->currentWorkspace))),
                'exit_stage_options' => collect($this->stages->names($user->currentWorkspace))
                    ->map(static fn (string $name, string $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            ]]],
            SequenceOperation::REPORT => ['data' => [$this->report->forUser($user, $this->find($user, (string) $input['sequence_id']), $input)]],
            SequenceOperation::PREVIEW => ['data' => $this->previewRows($user, $request, is_array($input['records']) ? $input['records'] : [], $connection)],
            default => throw new InvalidArgumentException("[{$operation}] is not a read."),
        };
    }

    public function find(User $user, string $id): Sequence
    {
        abort_unless($user->can('viewAny', Sequence::class), 403);

        return $this->sequences($user)->with('publishedVersion')->findOrFail($id);
    }

    /**
     * @param  array{state: string, earlier: int}|null  $automation
     * @return array<string, mixed>
     */
    public function sequence(Sequence $sequence, bool $detail = false, ?array $automation = null): array
    {
        return [
            'id' => $sequence->id,
            'name' => $sequence->name,
            'description' => $sequence->description,
            'status' => $sequence->status(),
            'author_id' => $sequence->author_id,
            'revision' => $sequence->revision,
            'accept_starts' => $sequence->enabled,
            'version_id' => $sequence->published_version_id,
            'version' => $sequence->publishedVersion?->ordinal,
            'unpublished_changes' => $sequence->hasUnpublishedChanges(),
            ...$this->automation($automation ?? $this->authority->states([$sequence])[$sequence->id]),
            ...(array_key_exists('in_progress', $sequence->getAttributes()) ? [
                'in_progress' => $sequence->in_progress,
                'last_activity_at' => $sequence->last_activity_at->toIso8601String(),
            ] : []),
            ...($detail ? [
                'draft' => $sequence->draft->toArray(),
                'published' => $sequence->publishedVersion?->definition->toArray(),
            ] : []),
        ];
    }

    /** @return array<string, mixed> */
    private function entry(User $user, Sequence $sequence): array
    {
        $state = $this->entry->state($user, $sequence);

        return [
            'state' => $state['state'], 'note' => $state['note'], 'since' => $state['at'], 'starts_as' => $state['starter'],
            'open_proposals' => $state['open'], 'proposals' => $this->entry->proposals($user, $sequence),
        ];
    }

    /**
     * @param  array{state: string, earlier: int}  $automation
     * @return array{automation: string, automation_note: ?string}
     */
    private function automation(array $automation): array
    {
        ['state' => $state, 'earlier' => $earlier] = $automation;
        $notes = array_filter([
            match (true) {
                in_array($state, ['tasks', 'earlier'], true) => null,
                in_array($state, ['draft', 'inactive', 'active', 'off'], true) => (string) __("sequences::authority.agent_$state"),
                default => (string) __('sequences::authority.agent_review'),
            },
            $earlier > 0 ? trans_choice('sequences::authority.agent_earlier', $earlier) : null,
        ]);

        return ['automation' => $state, 'automation_note' => $notes === [] ? null : implode(' ', $notes)];
    }

    /**
     * @param  array<string, SequenceSuppression>|null  $suppressed  the suppressed addresses of the page, looked up once
     * @return array<string, mixed>
     */
    public function run(User $user, Enrollment $row, ?array $suppressed = null): array
    {
        $run = $row->run;
        $step = $row->remaining($row->definition())[0];
        $target = $row->target;
        $shown = isset($row->prepared[$step->id]['revision']) ? $this->conversation->shown($user, PreparedStep::fromArray($step->id, $row->prepared[$step->id]), $row) : null;
        $hold = $row->heldStep();
        $automation = $row->automationHold();
        $detail = $row->automationHoldText();
        $name = array_key_exists('sequence_name', $row->getAttributes()) ? $row->getAttribute('sequence_name') : $this->sequences($user)->whereKey($row->sequence_id)->value('name');
        // A run owner without access to the sequence reads that the run exists, and stops it with step_id and revision.
        $hidden = $name === null ? array_fill_keys(self::SEQUENCE_CONTENT, null) : [];

        return [
            'id' => $row->id,
            'sequence_id' => $row->sequence_id,
            'name' => $name,
            'target' => $target?->getAttribute(CrmEntity::from($row->target_type)->titleColumn()),
            'target_id' => $row->target_id,
            'target_type' => $row->target_type,
            'owner_id' => $row->owner_id,
            'assignee_id' => $row->assignee($step),
            'recipient_id' => $row->recipient_id,
            'address' => $row->address,
            'version_id' => $run->version_id,
            'state' => $row->progressState(),
            'ended' => $row->ended_at !== null,
            'revision' => $run->getAttribute('events_count') ?? $run->events()->count(),
            'step_id' => $step->id,
            'step' => $step->toArray(),
            'outcomes' => match (true) {
                $run->state === 'open' => $step->outcomes(),
                $row->canSkipHeld($step) => ['skipped'],
                default => [],
            },
            'planned_at' => $run->steps->firstWhere('step_id', $step->id)?->planned_at?->toIso8601String(),
            'message' => $shown instanceof PreparedStep ? ['subject' => $shown->subject, 'body' => $shown->bodyForMember(), 'prepared_at' => $shown->preparedAt] : null,
            'delivery' => ($delivery = $this->delivery->message($row)) === null ? null : Arr::only($delivery, ['state', 'sender', 'recipient', 'error']),
            'hold' => $hold instanceof PreparedStep ? ['changes' => $hold->changeTexts(), 'reasons' => $hold->reasonTexts()] : null,
            'match' => $this->match($row),
            'automation_hold' => $automation === null ? null : ['reason' => $automation, 'detail' => $detail, 'recovery' => AutomationHold::recovery($automation)],
            'change' => $automation === AutomationHold::CHANGE_CONFLICT && $target instanceof Model && $user->can('view', $target) ? array_map(static fn (array $field): array => [
                'field' => $field['label'], 'enrolled' => $field['enrolled']['text'] ?? null, 'current' => $field['current']['text'], 'proposed' => $field['proposed']['text'],
            ], $this->changes->compare($target, $step, $row->field_values, $row->definition()->timezone)['fields']) : null,
            'wait' => $row->waitReason(),
            'resumes_at' => $row->awayUntil()?->toIso8601String(),
            'suppressed' => isset(($suppressed ?? $this->delivery->suppressed($row->workspace_id, [$row->address]))[(string) $row->address]),
            ...$hidden,
            ...($hidden === [] ? [] : ['outcomes' => []]),
        ];
    }

    /** @return array{kind: string, reason: ?string}|null */
    private function match(Enrollment $row): ?array
    {
        $id = $row->pendingSignal();
        $signal = $id === null ? null : SequenceSignal::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $row->workspace_id)->find($id);

        return $signal ? [
            'kind' => $signal->kind,
            'reason' => $row->run->events()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $row->workspace_id)
                ->where('event_key', "signal:$id")->value('detail'),
        ] : null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function preview(User $user, array $row, ?AgentConnection $connection = null): array
    {
        $sequence = $this->find($user, (string) $row['sequence_id']);
        $version = $this->published($sequence);
        $input = SequenceOperation::enrollment($row);

        return $this->previewed($sequence, $version, $row, $input, $this->previews->preview($user, $version, $input, $connection));
    }

    /**
     * Rows of one sequence are read together, so a person two rows share is an overlap here as it is when they enroll in this order.
     *
     * @param  array<array-key, mixed>  $records
     * @return list<array<string, mixed>>
     */
    private function previewRows(User $user, SequenceOperation $request, array $records, ?AgentConnection $connection): array
    {
        $results = $rows = $sequences = $inputs = [];
        foreach ($records as $index => $record) {
            $key = "row:$index";
            [$results[$key]] = $request->each([$record], function (array $row) use ($user, $key, &$rows, &$sequences, &$inputs): array {
                $sequence = $sequences[(string) $row['sequence_id']] ??= $this->find($user, (string) $row['sequence_id']);
                $this->published($sequence);
                $inputs[$sequence->id][$key] = SequenceOperation::enrollment($row);

                return $rows[$key] = $row;
            });
        }
        foreach ($inputs as $id => $group) {
            $version = $this->published($sequences[$id]);
            try {
                $previews = $this->previews->previewMany($user, $version, $group, $connection);
            } catch (HttpException $exception) {
                $results = [...$results, ...array_fill_keys(array_keys($group), ['error' => SequenceOperation::errorText($exception)])];

                continue;
            }
            foreach ($group as $key => $input) {
                $preview = $this->previewed($sequences[$id], $version, $rows[$key], $input, $previews[$key]);
                $results[$key] = [...$preview, 'steps' => array_map(static fn (array $step): array => Arr::only($step, ['id', 'kind', 'title', 'mode']), $preview['steps'])];
            }
        }

        return array_values($results);
    }

    private function published(Sequence $sequence): SequenceVersion
    {
        return $sequence->publishedVersion ?? throw ValidationException::withMessages(['sequence_id' => __('sequences::editor.publish_first')]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function previewed(Sequence $sequence, SequenceVersion $version, array $row, EnrollmentInput $input, EnrollmentPreview $preview): array
    {
        $target = $preview->target;
        $record = array_filter([
            ...$row,
            'version_id' => $version->id,
            'preview_at' => $input->previewAt,
            'target' => $target ? $target->getMorphClass().':'.$target->getKey() : null,
            'owner_id' => $preview->owner?->id,
            'recipient_id' => $preview->recipient?->id,
            'address' => $preview->address ?? ($input->address === '' ? '' : null),
            'approval' => $preview->approval($version->id),
        ], static fn (mixed $value): bool => $value !== null);

        return [
            'sequence_id' => $sequence->id,
            'sequence' => $sequence->name,
            'accept_starts' => $sequence->enabled,
            'source_id' => $input->sourceId,
            'name' => $preview->name,
            'disposition' => $preview->disposition(),
            'reasons' => $preview->reasons,
            'notices' => $preview->notices,
            'overlap' => $preview->overlap,
            'restart_after' => $preview->restartId,
            'existing_id' => $preview->existingId,
            'targets' => $preview->targets,
            'people' => $preview->people,
            'addresses' => $preview->addresses,
            'owner' => $preview->owner?->name,
            'steps' => array_map(static fn (Step $step): array => $step->toArray(), $preview->steps),
            'dates' => array_map(static fn (CarbonImmutable $date): string => $date->toIso8601String(), $preview->dates),
            'messages' => array_map(static fn (PreparedStep $step): array => [
                'subject' => $step->subject, 'body' => $step->body, 'pending' => $step->pending,
            ], $preview->rendered),
            'protected' => array_map(static fn (array $value): ?string => $value['text'], $preview->baselines),
            'record' => $record,
        ];
    }

    /**
     * The list every surface shows, with how many people are in progress and when something last happened. Archived sequences show only under their own filter.
     *
     * @param  array<string, mixed>  $input
     * @param  string  $group  one of GROUPS, which comes before the sorting
     * @return Builder<Sequence>
     */
    public function library(User $user, array $input, string $group = ''): Builder
    {
        $open = Enrollment::query()->visibleTo($user)->whereNull('ended_at')->whereColumn('sequence_enrollments.sequence_id', 'sequences.id')->selectRaw('count(*)');
        $activity = RunEvent::query()->withoutGlobalScope(WorkspaceScope::class)
            ->join('sequence_enrollments', 'sequence_enrollments.run_id', '=', 'sequence_run_events.run_id')->whereColumn('sequence_enrollments.sequence_id', 'sequences.id')
            ->selectRaw('greatest(sequences.updated_at, max(sequence_run_events.occurred_at))');
        $query = $this->sequences($user)->with(['publishedVersion', 'members'])->addSelect(['in_progress' => $open, 'last_activity_at' => $activity]);

        if (is_string($input['search'] ?? null)) {
            $query->where('name', 'ilike', '%'.LikePattern::escape($input['search']).'%');
        }
        if (isset($input['author_id'])) {
            $query->where('author_id', $input['author_id']);
        }
        if (isset($input['favorite'])) {
            $starred = Favorite::query()->ownedBy($user, $user->currentWorkspace->id)->where('record_type', new Sequence()->getMorphClass())->select('record_id');
            $query->whereIn('sequences.id', $starred, not: ! $input['favorite']);
        }
        isset($input['status']) ? $query->inStatus($input['status']) : $query->whereNull('archived_at');
        match ($group) {
            'status' => $query->orderByDesc('enabled')->orderByRaw('published_version_id is null'),
            // An author who left has no name here, so those come last.
            'author' => $query->orderBy(User::query()->memberOf($user->currentWorkspace)->whereColumn('users.id', 'sequences.author_id')->select('name'))->orderBy('author_id'),
            default => $query,
        };

        return $query->orderBy(self::SORT_COLUMNS[$input['sort'] ?? 'created_at'], $input['direction'] ?? 'asc');
    }

    /**
     * @param  array<string, mixed>  $input
     * @return Builder<Enrollment>
     */
    private function runs(User $user, array $input): Builder
    {
        $query = $this->report->runs($user, $input)
            ->with(['run' => static fn (BelongsTo $run): BelongsTo => $run->withCount('events'), 'run.steps', 'run.version', 'run.sequenceMessages', 'run.retryEvent', 'target'])
            ->addSelect(array_map(fn (string $column): Builder => $this->sequences($user)->select($column)->whereColumn('sequences.id', 'sequence_enrollments.sequence_id'),
                ['sequence_name' => 'name', 'published_version_id' => 'published_version_id']))
            ->where(Arr::only($input, ['sequence_id']));

        if (isset($input['target_id'])) {
            $query->involving($input['target_id']);
        }

        if (isset($input['enrollment_id'])) {
            $query->whereKey($input['enrollment_id']);
        }

        if (isset($input['due'])) {
            $day = today($user->effectiveTimezone());
            $query->whereNull('ended_at')->whereHas('run', static fn (Builder $run): Builder => $run
                ->whereIn('state', ['waiting', 'open'])
                ->whereHas('steps', static fn (Builder $step): Builder => $step
                    ->whereColumn('sequence_step_runs.step_id', 'sequence_runs.step_id')
                    ->where(static fn (Builder $dates): Builder => match ($input['due']) {
                        'today' => $dates->where('planned_at', '>=', $day->utc())->where('planned_at', '<', $day->addDay()->utc()),
                        'overdue' => $dates->where('planned_at', '<', $day->utc()),
                        default => $dates->where('planned_at', '>=', $day->addDay()->utc()),
                    })));
        }

        return $query;
    }

    /**
     * @template TModel of Sequence|Enrollment
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $input
     * @param  callable(array<int, TModel>): array<int, array<string, mixed>>  $shape
     * @return array{data: list<array<string, mixed>>, total: int, from: int, page: int, has_more: bool}
     */
    private function page(Builder $query, array $input, callable $shape): array
    {
        $page = $query->orderBy('id')->paginate(
            is_numeric($input['per_page'] ?? null) ? (int) $input['per_page'] : 15,
            page: is_numeric($input['page'] ?? null) ? (int) $input['page'] : 1,
        );

        return [
            'data' => array_values($shape($page->items())),
            'total' => $page->total(),
            'from' => $page->firstItem() ?? 0,
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
        ];
    }

    /** @return Builder<Sequence> */
    private function sequences(User $user): Builder
    {
        return Sequence::query()->visibleTo($user);
    }
}
