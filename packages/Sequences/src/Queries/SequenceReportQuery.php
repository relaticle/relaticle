<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\LikePattern;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use stdClass;

/** The totals count runs. The rates, steps, owners and weeks count people: somebody with two runs is one person, and a run without a person stands for itself. */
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

    private const string SENT = "('sent', 'message_sent', 'marked_sent')";

    // What shows that a step began. A run points at its next step while it still waits for the day of that step.
    private const string BEGAN = "('opened', 'sent', 'completed', 'skipped', 'expired', 'message_sent', 'marked_sent', 'blocked', 'retrying',"
        ." 'note_added', 'record_changed', 'record_unchanged')";

    private const string STARTED = "sequence_runs.state not in ('pending', 'dismissed')";

    private const string EMAILED = 'exists (select 1 from sequence_run_events as mail where mail.run_id = sequence_runs.id and mail.reason in '.self::SENT.')';

    // The event of a found reply holds when it was processed, and its signal when it was written.
    // Without the cast to the type of signal.id, Postgres reads every signal.
    private const string REPLIED_AT = '(select min(coalesce(signal.occurred_at, reply.occurred_at)) from sequence_run_events as reply'
        ." left join sequence_signals as signal on signal.id = split_part(reply.event_key, ':', 2)::char(26)"
        ." where reply.run_id = sequence_runs.id and reply.reason = 'replied')";

    private const string COUNTS = 'count(distinct person) filter (where started) as started, count(distinct person) filter (where started and contacted) as contacted,'
        .' count(distinct person) filter (where emailed) as emailed, count(distinct person) filter (where emailed and replied_at is not null) as replied';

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

    /** @param array{count: int, of: int} $rate */
    public static function percent(array $rate): ?int
    {
        return $rate['of'] === 0 ? null : (int) round(100 * $rate['count'] / $rate['of']);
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
        $mailboxes = $this->mailboxes($user->currentWorkspace->id);

        return [
            'sequence_id' => $sequence->id,
            'name' => $sequence->name,
            'filters' => $chosen,
            'runs' => array_sum($statuses),
            'opened' => isset($filters['status']) ? $statuses[$filters['status']] : array_sum($statuses),
            'proposals' => Proposal::query()->visibleTo($user)->where('sequence_id', $sequence->id)->where('state', Proposal::OPEN)->count(),
            'deleted' => $this->deleted($user, $sequence, $filters),
            ...$this->rates($runs(), $mailboxes !== []),
            'steps' => $this->steps($runs(), $sequence, $mailboxes !== []),
            'weeks' => $this->weeks($runs(), $user->effectiveTimezone(), $mailboxes !== []),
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
            'owners' => $this->owners($user, $sequence, Arr::except($filters, 'owner'), $criteria, $mailboxes),
        ];
    }

    /**
     * Whoever owns a run the viewer may see is listed whatever the filters, with the runs the status and outcome filters leave.
     * Runs with no owner share one row, last, with the id none.
     *
     * @param  array{status?: string, outcome?: string, from?: string, to?: string}  $others
     * @param  Closure(string, string): array<string, string>  $criteria
     * @param  list<string>  $mailboxes  the members with a connected mailbox
     * @return list<array{id: string, name: ?string, runs: int, reply_rate: array{count: int, of: int}|null, contact_rate: array{count: int, of: int}, criteria: array<string, string>}>
     */
    private function owners(User $user, Sequence $sequence, array $others, Closure $criteria, array $mailboxes): array
    {
        $count = static fn (Builder $runs): Collection => $runs->toBase()
            ->selectRaw("coalesce(sequence_enrollments.owner_id::text, '".self::NO_OWNER."') as owner, count(*) as runs")
            ->groupBy('sequence_enrollments.owner_id')->pluck('runs', 'owner')->map(static fn (mixed $runs): int => is_numeric($runs) ? (int) $runs : 0);
        $listed = $count($this->visible($user, $sequence->id));
        $counted = $others === [] ? $listed : $count($this->narrow($this->visible($user, $sequence->id), $others, $user));
        $names = User::query()->inWorkspace($user->currentWorkspace->id)->whereKey($listed->keys()->reject(self::NO_OWNER)->all())->orderBy('name')->pluck('name', 'id');
        $rates = $this->ownerRates($this->narrow($this->visible($user, $sequence->id), $others, $user), $mailboxes);
        $none = static fn (int|string $id): array => ['reply_rate' => in_array((string) $id, $mailboxes, true) ? ['count' => 0, 'of' => 0] : null, 'contact_rate' => ['count' => 0, 'of' => 0]];
        $ids = [...$names->keys()->all(), ...$listed->keys()->diff($names->keys())->sortBy(static fn (int|string $id): bool => $id === self::NO_OWNER)->all()];

        return array_map(static fn (int|string $id): array => [
            'id' => (string) $id, 'name' => $names[$id] ?? null, 'runs' => $counted[$id] ?? 0, ...($rates[$id] ?? $none($id)), 'criteria' => $criteria('owner', (string) $id),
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

    /**
     * Runs whose record or person was deleted. No list shows them, so this number opens nothing and stands outside every other total.
     *
     * @param  array{status?: string, outcome?: string, owner?: string, from?: string, to?: string}  $filters
     */
    private function deleted(User $user, Sequence $sequence, array $filters): int
    {
        $all = Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)->where('sequence_enrollments.workspace_id', $user->currentWorkspace->id)
            ->where('sequence_enrollments.sequence_id', $sequence->id);

        return $this->narrow($all, $filters, $user)
            ->whereNotIn('sequence_enrollments.id', Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)
                ->where('sequence_enrollments.sequence_id', $sequence->id)->withLiveTarget()->select('sequence_enrollments.id'))->count();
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

    /** @return list<string> the members of the workspace whose mailbox is connected, so a reply to them can be found */
    private function mailboxes(string $workspaceId): array
    {
        if (! EmailIntegrationServiceProvider::enabled()) {
            return [];
        }

        return array_values(ConnectedAccount::query()->where('workspace_id', $workspaceId)->connected()->distinct()->pluck('user_id')->all());
    }

    /**
     * @param  Builder<Enrollment>  $runs
     * @return array{reply_rate: array{count: int, of: int}|null, contact_rate: array{count: int, of: int}}
     */
    private function rates(Builder $runs, bool $seesReplies): array
    {
        return $this->rate(DB::query()->fromSub($this->people($runs), 'people')->selectRaw(self::COUNTS)->first(), $seesReplies);
    }

    /**
     * @param  Builder<Enrollment>  $runs
     * @param  list<string>  $mailboxes
     * @return array<string, array{reply_rate: array{count: int, of: int}|null, contact_rate: array{count: int, of: int}}>
     */
    private function ownerRates(Builder $runs, array $mailboxes): array
    {
        return DB::query()->fromSub($this->people($runs), 'people')->selectRaw('owner_id, '.self::COUNTS)->groupBy('owner_id')->get()
            ->mapWithKeys(fn (object $row): array => [
                $row->owner_id ?? self::NO_OWNER => $this->rate($row, in_array($row->owner_id, $mailboxes, true)),
            ])->all();
    }

    /**
     * Every step of the published version in its order, then the steps an earlier version had and somebody reached.
     *
     * @param  Builder<Enrollment>  $runs
     * @return list<array{id: string, title: string, kind: string, removed: bool, people: int, emails_sent: int, reply_rate: array{count: int, of: int}|null}>
     */
    private function steps(Builder $runs, Sequence $sequence, bool $seesReplies): array
    {
        $counts = $this->stepCounts($runs);
        $versions = SequenceVersion::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $sequence->workspace_id)->where('sequence_id', $sequence->id)->orderByDesc('ordinal')->get();
        $current = $versions->firstWhere('id', $sequence->published_version_id)?->definition->steps ?? [];
        $known = new Collection([...$current, ...$versions->flatMap(static fn (SequenceVersion $version): array => $version->definition->steps)])->unique('id');
        $listed = array_column($current, 'id');

        return array_values($known->filter(static fn (Step $step): bool => in_array($step->id, $listed, true) || $counts->has($step->id))
            ->map(static function (Step $step) use ($counts, $listed, $seesReplies): array {
                $row = $counts->get($step->id);
                $emailed = (int) ($row->emailed ?? 0);

                return [
                    'id' => $step->id, 'title' => $step->title, 'kind' => $step->kind, 'removed' => ! in_array($step->id, $listed, true),
                    'people' => (int) ($row->people ?? 0), 'emails_sent' => (int) ($row->emails_sent ?? 0),
                    'reply_rate' => $seesReplies && ($step->kind === 'email' || $emailed > 0) ? ['count' => (int) ($row->replied ?? 0), 'of' => $emailed] : null,
                ];
            })->all());
    }

    /**
     * The people who started in each week, and how many of them replied, whenever that was. The weeks add up to the two rates,
     * because somebody with two runs stands in one week: that of the run with the reply, else that of the newest run.
     *
     * @param  Builder<Enrollment>  $runs
     * @return list<array{week: string, started: int, replied: int|null}>
     */
    private function weeks(Builder $runs, string $timezone, bool $seesReplies): array
    {
        $proof = DB::query()->fromSub($this->people($runs), 'people')->where('started', true)
            ->selectRaw('distinct on (person) created_at, (emailed and replied_at is not null) as replied')
            ->orderByRaw('person, (emailed and replied_at is not null) desc, created_at desc, run_id desc');
        $counts = DB::query()->fromSub($proof, 'proof')
            ->selectRaw("to_char(date_trunc('week', created_at at time zone 'UTC' at time zone ?), 'YYYY-MM-DD') as week, count(*) as started, count(*) filter (where replied) as replied", [$timezone])
            ->groupBy('week')->orderBy('week')->get()->keyBy('week');
        if ($counts->isEmpty()) {
            return [];
        }
        $weeks = [];
        $last = Date::parse((string) $counts->keys()->last());
        for ($week = Date::parse((string) $counts->keys()->first()); $week->lessThanOrEqualTo($last); $week = $week->addWeek()) {
            $row = $counts->get($week->toDateString());
            $weeks[] = ['week' => $week->toDateString(), 'started' => (int) ($row->started ?? 0), 'replied' => $seesReplies ? (int) ($row->replied ?? 0) : null];
        }

        return $weeks;
    }

    /**
     * A reply belongs to the last email sent before it, whatever step the run stood on when it came.
     *
     * @param  Builder<Enrollment>  $runs
     * @return Collection<array-key, stdClass>
     */
    private function stepCounts(Builder $runs): Collection
    {
        $began = 'select run_id, step_id, id, reason from sequence_run_events where step_id is not null and reason in '.self::BEGAN
            ." union all select run_id, step_id, null, 'prepared' from sequence_messages";
        $answered = 'select mail.id from sequence_run_events as mail where mail.run_id = people.run_id and mail.reason in '.self::SENT
            .' and mail.occurred_at <= people.replied_at order by mail.occurred_at desc, mail.id desc limit 1';

        return DB::query()->fromSub($this->people($runs), 'people')
            ->join(DB::raw("($began) as began"), 'began.run_id', '=', 'people.run_id')
            ->leftJoin(DB::raw("lateral ($answered) as answered"), DB::raw('true'), '=', DB::raw('true'))
            ->where('started', true)
            ->selectRaw('began.step_id, count(distinct person) as people, count(*) filter (where began.reason in '.self::SENT.') as emails_sent,'
                .' count(distinct person) filter (where began.reason in '.self::SENT.') as emailed, count(distinct person) filter (where began.id = answered.id) as replied')
            ->groupBy('began.step_id')->get()->keyBy('step_id');
    }

    /** @param  Builder<Enrollment>  $runs */
    private function people(Builder $runs): QueryBuilder
    {
        return $runs->join('sequence_runs', 'sequence_runs.id', '=', 'sequence_enrollments.run_id')->toBase()
            ->select(['sequence_enrollments.run_id', 'sequence_enrollments.owner_id', 'sequence_enrollments.created_at'])
            ->selectRaw('coalesce(sequence_enrollments.recipient_id, sequence_enrollments.run_id) as person, '.self::STARTED.' as started,'
                ." sequence_runs.state in ('contacted', 'replied', 'meeting_booked') as contacted, ".self::EMAILED.' as emailed, '.self::REPLIED_AT.' as replied_at');
    }

    /** @return array{reply_rate: array{count: int, of: int}|null, contact_rate: array{count: int, of: int}} */
    private function rate(?object $row, bool $seesReplies): array
    {
        return [
            'reply_rate' => $seesReplies ? ['count' => (int) ($row->replied ?? 0), 'of' => (int) ($row->emailed ?? 0)] : null,
            'contact_rate' => ['count' => (int) ($row->contacted ?? 0), 'of' => (int) ($row->started ?? 0)],
        ];
    }
}
