<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\LikePattern;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;

final readonly class SequenceReportQuery
{
    /** @var array<string, list<string>> each status and the progress states of Enrollment::PROGRESS_SQL it counts */
    public const array STATUSES = [
        'waiting' => ['waiting', 'queued'],
        'review' => ['pending', 'approval_needed', 'review_needed', 'match_needed'],
        'paused' => ['paused'],
        'held' => ['automation_held'],
        'failed' => ['failed'],
        'active' => ['open'],
        'finished' => ['finished', 'contacted', 'replied', 'meeting_booked', 'stage_reached', 'stopped', 'dismissed'],
    ];

    /** @var array<string, list<string>> each recorded outcome and the event reasons it counts */
    public const array EVENTS = [
        'emails_sent' => ['sent', 'message_sent', 'marked_sent'],
        'replies' => ['replied'],
        'contacts_made' => ['contacted'],
        'meetings' => ['meeting_booked'],
        'opt_outs' => ['opted_out'],
        'bounces' => ['bounced'],
    ];

    /** @var list<string> why a finished run ended */
    public const array EXITS = ['completed', 'replied', 'meeting_booked', 'stage_reached', 'contacted', 'stopped', 'opted_out', 'bounced', 'dismissed'];

    /** @var list<string> the filters a report and a run listing take */
    public const array FILTERS = ['status', 'outcome', 'owner', 'from', 'to'];

    public const string NO_OWNER = 'none';

    // An opt-out or a bounce ended a stopped run only when it was recorded no later than the stop. exit() holds the same rule.
    private const string BEFORE_STOP = " and exists (select 1 from sequence_run_events as stopped where stopped.run_id = sequence_runs.id and stopped.reason = 'stopped'"
        .' and stopped.occurred_at >= sequence_run_events.occurred_at)';

    private const string EXIT_SQL = "case when sequence_runs.state = 'finished' then 'completed'"
        ." when sequence_runs.state = 'stopped' and exists (select 1 from sequence_run_events where sequence_run_events.run_id = sequence_runs.id and sequence_run_events.reason = 'opted_out'".self::BEFORE_STOP.") then 'opted_out'"
        ." when sequence_runs.state = 'stopped' and exists (select 1 from sequence_run_events where sequence_run_events.run_id = sequence_runs.id and sequence_run_events.reason = 'bounced'".self::BEFORE_STOP.") then 'bounced'"
        .' else sequence_runs.state end';

    public static function exit(Enrollment $row): ?string
    {
        $state = $row->run->state;
        if (! in_array($state, self::STATUSES['finished'], true)) {
            return null;
        }
        if ($state !== 'stopped') {
            return $state === 'finished' ? 'completed' : $state;
        }
        $events = $row->run->events;
        $stops = $events->where('reason', 'stopped');
        $ended = static fn (string $reason): bool => $events->where('reason', $reason)
            ->contains(static fn (RunEvent $event): bool => $stops->contains(static fn (RunEvent $stop): bool => $stop->occurred_at >= $event->occurred_at));

        return match (true) {
            $ended('opted_out') => 'opted_out',
            $ended('bounced') => 'bounced',
            default => 'stopped',
        };
    }

    /**
     * Every total counts the runs this viewer may see. The dates narrow every total. The status, outcome and owner narrow the
     * totals of the other two, never their own, so a total is the number of runs its criteria open. `runs` is the sum of the seven statuses, `opened` what all filters open.
     *
     * @param  array<array-key, mixed>  $filters
     * @return array<string, mixed>
     */
    public function forUser(User $user, Sequence $sequence, array $filters): array
    {
        abort_unless($user->can('viewAny', Sequence::class), 403);
        abort_unless($sequence->workspace_id === $user->currentWorkspace->id, 404);
        $filters = $this->filters($user, $filters);
        $runs = fn (string ...$without): Builder => $this->narrow($this->visible($user, $sequence->id), Arr::except($filters, $without), $user);
        $chosen = [...array_fill_keys(self::FILTERS, null), ...$filters];
        $criteria = static fn (string $filter, string $value): array => array_filter(['sequence_id' => $sequence->id, ...$chosen, $filter => $value]);
        $progress = $this->grouped($runs('status'), Enrollment::PROGRESS_SQL);
        $statuses = array_map(static fn (array $states): int => array_sum(Arr::only($progress, $states)), self::STATUSES);
        $exits = $this->grouped($runs('outcome'), self::EXIT_SQL);
        $events = $this->events($runs('outcome'), $user);

        return [
            'sequence_id' => $sequence->id,
            'name' => $sequence->name,
            'filters' => $chosen,
            'runs' => array_sum($statuses),
            'opened' => isset($filters['status']) ? $statuses[$filters['status']] : array_sum($statuses),
            'proposals' => Proposal::query()->visibleTo($user)->where('sequence_id', $sequence->id)->where('state', Proposal::OPEN)->count(),
            'statuses' => array_map(static fn (string $key): array => [
                'key' => $key, 'label' => Enrollment::stateLabel(self::STATUSES[$key][0]), 'runs' => $statuses[$key], 'criteria' => $criteria('status', $key),
            ], array_keys(self::STATUSES)),
            'events' => array_map(static fn (string $key): array => [
                'key' => $key, 'label' => __("sequences::report.event.$key"),
                'events' => $events[$key]['events'] ?? 0, 'runs' => $events[$key]['runs'] ?? 0, 'criteria' => $criteria('outcome', $key),
            ], array_keys(self::EVENTS)),
            'exits' => array_map(static fn (string $key): array => [
                'key' => $key, 'label' => __("sequences::report.exit.$key"), 'runs' => $exits[$key] ?? 0, 'criteria' => $criteria('outcome', $key),
            ], self::EXITS),
            'owners' => $this->owners($user, $sequence, Arr::except($filters, 'owner'), $criteria),
        ];
    }

    /**
     * Whoever owns a run the viewer may see is listed whatever the filters, with the runs the status and outcome filters leave.
     * Runs with no owner share one row, last, with the id none.
     *
     * @param  array{status?: string, outcome?: string, from?: string, to?: string}  $others
     * @param  Closure(string, string): array<string, string>  $criteria
     * @return list<array{id: string, name: ?string, runs: int, criteria: array<string, string>}>
     */
    private function owners(User $user, Sequence $sequence, array $others, Closure $criteria): array
    {
        $count = static fn (Builder $runs): Collection => $runs->toBase()
            ->selectRaw("coalesce(sequence_enrollments.owner_id::text, '".self::NO_OWNER."') as owner, count(*) as runs")
            ->groupBy('sequence_enrollments.owner_id')->pluck('runs', 'owner')->map(static fn (mixed $runs): int => is_numeric($runs) ? (int) $runs : 0);
        $listed = $count($this->visible($user, $sequence->id));
        $counted = $others === [] ? $listed : $count($this->narrow($this->visible($user, $sequence->id), $others, $user));
        $names = User::query()->inWorkspace($user->currentWorkspace->id)->whereKey($listed->keys()->reject(self::NO_OWNER)->all())->orderBy('name')->pluck('name', 'id');
        $ids = [...$names->keys()->all(), ...$listed->keys()->diff($names->keys())->sortBy(static fn (int|string $id): bool => $id === self::NO_OWNER)->all()];

        return array_map(static fn (int|string $id): array => [
            'id' => (string) $id, 'name' => $names[$id] ?? null, 'runs' => $counted[$id] ?? 0, 'criteria' => $criteria('owner', (string) $id),
        ], $ids);
    }

    /**
     * The runs a total opens: the ones this viewer may see, narrowed by the same filters.
     *
     * @param  array<array-key, mixed>  $filters
     * @return Builder<Enrollment>
     */
    public function runs(User $user, array $filters, ?string $sequenceId = null): Builder
    {
        return $this->narrow($this->visible($user, $sequenceId), $this->filters($user, $filters), $user);
    }

    /**
     * The runs the Recipients list shows under its filters and search. Unordered, so a caller may narrow it, sort it or read it in chunks.
     *
     * @param  array<array-key, mixed>  $filters  the status may also be Enrollment::DECISION, which only this list knows
     * @return Builder<Enrollment>
     */
    public function listed(User $user, string $sequenceId, array $filters, string $search = ''): Builder
    {
        $undecided = ($filters['status'] ?? null) === Enrollment::DECISION;
        $query = $this->runs($user, $undecided ? Arr::except($filters, 'status') : $filters, $sequenceId)
            ->when($undecided, static fn (Builder $query): Builder => $query->needingDecision());
        if (blank($search)) {
            return $query;
        }
        $pattern = '%'.LikePattern::escape(trim($search)).'%';

        return $query->where(static fn (Builder $query): Builder => $query->where('protected_values->target', 'ilike', $pattern)
            ->orWhere('protected_values->recipient', 'ilike', $pattern)->orWhere('address', 'ilike', $pattern));
    }

    /** @return Builder<Enrollment> */
    private function visible(User $user, ?string $sequenceId): Builder
    {
        $query = Enrollment::query()->visibleTo($user);

        return $sequenceId === null ? $query : $query->where('sequence_enrollments.sequence_id', $sequenceId);
    }

    /**
     * @param  array<array-key, mixed>  $filters
     * @return array{status?: string, outcome?: string, owner?: string, from?: string, to?: string}
     */
    private function filters(User $user, array $filters): array
    {
        /** @var array{status?: string, outcome?: string, owner?: string, from?: string, to?: string} $checked */
        $checked = Validator::make(array_filter(Arr::only($filters, self::FILTERS), filled(...)), [
            'from' => ['date_format:Y-m-d'],
            'to' => ['bail', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['string', Rule::in(array_keys(self::STATUSES))],
            'outcome' => ['string', Rule::in([...array_keys(self::EVENTS), ...self::EXITS])],
            'owner' => ['bail', 'string', Rule::anyOf([['ulid'], [Rule::in([self::NO_OWNER])]]), static function (string $attribute, string $owner, Closure $fail) use ($user): void {
                if ($owner !== self::NO_OWNER && ! User::query()->memberOf($user->currentWorkspace)->whereKey($owner)->exists()
                    && ! Enrollment::query()->visibleTo($user)->where('owner_id', $owner)->exists()) {
                    $fail(__('sequences::report.unknown_owner'));
                }
            }],
        ])->validate();

        return $checked;
    }

    /**
     * @param  Builder<Enrollment>  $query
     * @param  array{status?: string, outcome?: string, owner?: string, from?: string, to?: string}  $filters
     * @return Builder<Enrollment>
     */
    private function narrow(Builder $query, array $filters, User $user): Builder
    {
        $workspaceId = $user->currentWorkspace->id;
        $day = static fn (string $date): CarbonImmutable => Date::parse($date, $user->effectiveTimezone());
        if (isset($filters['from'])) {
            $query->where('sequence_enrollments.created_at', '>=', $day($filters['from'])->utc());
        }
        if (isset($filters['to'])) {
            $query->where('sequence_enrollments.created_at', '<', $day($filters['to'])->addDay()->utc());
        }
        if (isset($filters['owner'])) {
            $filters['owner'] === self::NO_OWNER
                ? $query->whereNull('sequence_enrollments.owner_id')
                : $query->where('sequence_enrollments.owner_id', $filters['owner']);
        }
        if (isset($filters['status'])) {
            $this->whereRun($query, $workspaceId, Enrollment::PROGRESS_SQL, self::STATUSES[$filters['status']]);
        }
        $outcome = $filters['outcome'] ?? null;
        if ($outcome === null) {
            return $query;
        }
        if (! isset(self::EVENTS[$outcome])) {
            $this->whereRun($query, $workspaceId, self::EXIT_SQL, [$outcome]);

            return $query;
        }

        return $query->whereExists(RunEvent::query()->withoutGlobalScope(WorkspaceScope::class)->where('sequence_run_events.workspace_id', $workspaceId)
            ->whereColumn('sequence_run_events.run_id', 'sequence_enrollments.run_id')->whereIn('sequence_run_events.reason', self::EVENTS[$outcome])->selectRaw('1'));
    }

    /**
     * @param  Builder<Enrollment>  $query
     * @param  literal-string  $sql
     * @param  list<string>  $values
     */
    private function whereRun(Builder $query, string $workspaceId, string $sql, array $values): void
    {
        $query->whereHas('run', static fn (Builder $run): Builder => $run->withoutGlobalScope(WorkspaceScope::class)
            ->where('sequence_runs.workspace_id', $workspaceId)->whereIn(new Expression("($sql)"), $values));
    }

    /**
     * @param  Builder<Enrollment>  $runs
     * @param  literal-string  $sql
     * @return array<string, int>
     */
    private function grouped(Builder $runs, string $sql): array
    {
        return $runs->join('sequence_runs', 'sequence_runs.id', '=', 'sequence_enrollments.run_id')->toBase()
            ->selectRaw("$sql as grouped, count(*) as runs")->groupBy('grouped')->pluck('runs', 'grouped')
            ->map(static fn (mixed $runs): int => is_numeric($runs) ? (int) $runs : 0)->all();
    }

    /**
     * Each event is one row with its own id, so a replayed signal or a retried job cannot add to a total.
     *
     * @param  Builder<Enrollment>  $runs
     * @return array<string, array{events: int, runs: int}>
     */
    private function events(Builder $runs, User $user): array
    {
        $kind = 'case '.implode(' ', array_map(
            static fn (string $key, array $reasons): string => "when sequence_run_events.reason in ('".implode("', '", $reasons)."') then '$key'",
            array_keys(self::EVENTS), self::EVENTS,
        )).' end';

        return RunEvent::query()->withoutGlobalScope(WorkspaceScope::class)->where('sequence_run_events.workspace_id', $user->currentWorkspace->id)
            ->whereIn('sequence_run_events.reason', Arr::flatten(self::EVENTS))
            ->whereIn('sequence_run_events.run_id', $runs->select('sequence_enrollments.run_id'))->toBase()
            ->selectRaw("$kind as kind, count(*) as events, count(distinct sequence_run_events.run_id) as runs")->groupBy('kind')->get()
            // A recipient opts out once: the link and a member's own record of it on the same run are one opt-out.
            ->mapWithKeys(static fn (object $row): array => [(string) $row->kind => [
                'events' => (int) ($row->kind === 'opt_outs' ? $row->runs : $row->events), 'runs' => (int) $row->runs,
            ]])->all();
    }
}
