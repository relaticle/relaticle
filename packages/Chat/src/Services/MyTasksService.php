<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use App\Enums\CrmEntity;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\Chat\Data\MyTaskItem;

final readonly class MyTasksService
{
    public const int MAX_ITEMS = 5;

    /**
     * @return Collection<int, MyTaskItem>
     */
    public function forUser(User $user, Workspace $workspace): Collection
    {
        /**
         * "Overdue" and "today" are claims about the user's calendar, not the server's:
         * bounded on UTC midnight a task due 23:00 UTC reads as overdue to anyone east
         * of London for most of their working day. Compute the boundaries in the user's
         * zone, then compare in UTC where the stored values live.
         *
         * Both boundaries are taken from local midnight before converting: a local day
         * is 23 or 25 hours long across a DST transition, so adding a day to the already
         * converted value would put the end of "today" an hour off twice a year.
         */
        $timezone = $user->effectiveTimezone();
        $startOfToday = Date::now($timezone)->startOfDay()->utc();
        $startOfDayAfter = Date::now($timezone)->startOfDay()->addDay()->utc();

        $meta = $this->resolveFieldMetadata($workspace);
        $dueFieldId = $meta->dueFieldId;

        $query = $this->openTasks($user, $workspace, $meta);

        if ($dueFieldId !== null) {
            $query
                ->select(['t.id', 't.title', 't.created_at', 'due.datetime_value as due_at'])
                ->leftJoin('custom_attribute_values as due', function (JoinClause $join) use ($dueFieldId): void {
                    $join->on('due.entity_id', '=', 't.id')
                        ->where('due.entity_type', '=', 'task')
                        ->where('due.custom_attribute_id', '=', $dueFieldId);
                })
                ->orderByRaw('due.datetime_value ASC NULLS LAST');
        } else {
            $query
                ->select(['t.id', 't.title', 't.created_at'])
                ->selectRaw('NULL as due_at');
        }

        $rows = $query
            ->selectSub($this->companyName(), 'company_name')
            ->latest('t.created_at')
            ->limit(self::MAX_ITEMS)
            ->get();

        $urls = resolve(CanonicalRecordUrl::class);

        return $rows->map(function (object $row) use ($urls, $workspace, $timezone, $startOfToday, $startOfDayAfter): MyTaskItem {
            $dueAt = $row->due_at !== null ? Date::parse($row->due_at)->setTimezone($timezone) : null;

            return new MyTaskItem(
                id: (string) $row->id,
                title: (string) $row->title,
                dueAt: $dueAt,
                severity: $dueAt instanceof CarbonImmutable ? $this->severity($dueAt, $startOfToday, $startOfDayAfter) : null,
                editUrl: $urls->buildOrFail(CrmEntity::Task, (string) $row->id, $workspace),
                companyName: $row->company_name,
            );
        })->values();
    }

    private function openTasks(User $user, Workspace $workspace, MyTasksFieldMetadata $meta): Builder
    {
        return DB::table('tasks as t')
            ->join('task_user as tu', 'tu.task_id', '=', 't.id')
            ->where('t.workspace_id', $workspace->getKey())
            ->whereIn('t.id', Task::actionableIds($workspace))
            ->where('tu.user_id', $user->getKey())
            ->when($meta->terminalOptionIds !== [], function (Builder $query) use ($meta): void {
                $query->whereNotExists(function (Builder $sub) use ($meta): void {
                    $sub->select(DB::raw(1))
                        ->from('custom_attribute_values as st')
                        ->whereColumn('st.entity_id', 't.id')
                        ->where('st.entity_type', 'task')
                        ->where('st.custom_attribute_id', $meta->statusFieldId)
                        ->whereIn('st.string_value', $meta->terminalOptionIds);
                });
            });
    }

    private function companyName(): Builder
    {
        return DB::table('taskables as link')
            ->join('companies as c', 'c.id', '=', 'link.taskable_id')
            ->select('c.name')
            ->whereColumn('link.task_id', 't.id')
            ->whereColumn('c.workspace_id', 't.workspace_id')
            ->where('link.taskable_type', CrmEntity::Company->value)
            ->whereNull('c.deleted_at')
            ->oldest('link.id')
            ->limit(1);
    }

    /**
     * Whether the tenant still has a completed status option to complete a task into.
     *
     * Reuses the same memoized lookup as the list query, so the dashboard can hide
     * a completion control that would fail on every click: a field with no completed
     * option carries no terminal ids either.
     */
    public function hasCompletedStatusOption(Workspace $workspace): bool
    {
        return $this->resolveFieldMetadata($workspace)->terminalOptionIds !== [];
    }

    /**
     * Resolves the per-tenant custom-attribute IDs the main query needs.
     *
     * One round-trip pulls both the `due_date` and `status` field IDs, and a second
     * reads the status options that close a task. Memoized on the
     * application container so concurrent dashboard renders within the same
     * request reuse the result instead of refiring the lookups each time.
     */
    private function resolveFieldMetadata(Workspace $workspace): MyTasksFieldMetadata
    {
        $cacheKey = MyTasksFieldMetadata::class.':'.$workspace->getKey();

        if (app()->bound($cacheKey)) {
            /** @var MyTasksFieldMetadata $cached */
            $cached = resolve($cacheKey);

            return $cached;
        }

        $row = DB::table('custom_attributes as cf')
            ->where('cf.tenant_id', $workspace->getKey())
            ->where('cf.entity_type', 'task')
            ->whereIn('cf.code', ['due_date', 'status'])
            ->selectRaw(implode(', ', [
                "MAX(CASE WHEN cf.code = 'due_date' THEN cf.id END) AS due_field_id",
                "MAX(CASE WHEN cf.code = 'status' THEN cf.id END) AS status_field_id",
            ]))
            ->first();

        $statusFieldId = $row?->status_field_id !== null ? (string) $row->status_field_id : null;

        $meta = new MyTasksFieldMetadata(
            dueFieldId: $row?->due_field_id !== null ? (string) $row->due_field_id : null,
            statusFieldId: $statusFieldId,
            terminalOptionIds: $statusFieldId === null ? [] : resolve(WorkspaceCustomAttributes::class)
                ->forEntity($workspace, CrmEntity::Task->value)
                ->firstWhere('id', $statusFieldId)
                ?->terminalOptionIds() ?? [],
        );

        app()->instance($cacheKey, $meta);

        return $meta;
    }

    private function severity(CarbonImmutable $dueAt, CarbonImmutable $startOfToday, CarbonImmutable $startOfDayAfter): string
    {
        if ($dueAt->lt($startOfToday)) {
            return 'overdue';
        }

        if ($dueAt->lt($startOfDayAfter)) {
            return 'today';
        }

        return 'tomorrow';
    }
}

/**
 * @internal Memoization holder for resolved custom-attribute IDs per workspace.
 */
final readonly class MyTasksFieldMetadata
{
    /** @param list<string> $terminalOptionIds */
    public function __construct(
        public ?string $dueFieldId,
        public ?string $statusFieldId,
        public array $terminalOptionIds,
    ) {}
}
