<?php

declare(strict_types=1);

namespace App\Queries\Crm;

use App\Data\ListQuery;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Queries\Opportunities\OpportunitiesQuery;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use DateTimeInterface;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

final readonly class CrmSummaryQuery
{
    public function __construct(
        private OpportunityAggregatesQuery $opportunityAggregates,
    ) {}

    /** @return array<string, mixed> */
    public function get(User $user): array
    {
        foreach (CrmEntity::cases() as $entity) {
            abort_unless($user->can('viewAny', $entity->model()), 403);
        }

        $workspaceId = (string) $user->currentWorkspace->getKey();
        $timezone = $user->effectiveTimezone();
        $today = Date::now($timezone)->startOfDay();
        $cacheKey = "crm_summary_{$workspaceId}_{$timezone}_{$today->toDateString()}";

        return Cache::remember($cacheKey, 60, function () use ($user, $workspaceId, $timezone, $today): array {
            $opportunities = $this->opportunityAggregates->get($user, 'stage');
            $rows = collect($opportunities['rows']);

            // Two stage options may share a name, so group rather than assign by label:
            // assigning would drop every row but the last of each group.
            $byStage = $rows
                ->groupBy('label')
                ->map(fn (Collection $group): array => [
                    'count' => (int) $group->sum(fn (array $row): int => (int) $row['count']),
                    'total_amount' => (float) $group->sum(fn (array $row): float => (float) $row['total_amount']),
                ])
                ->all();

            return [
                'as_of' => [
                    'date' => $today->toDateString(),
                    'timezone' => $timezone,
                ],
                'companies' => ['total' => Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->count()],
                'people' => ['total' => People::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->count()],
                'opportunities' => [
                    'total' => $opportunities['total_count'],
                    'by_stage' => $byStage,
                    'open_count' => $opportunities['open_count'],
                    ...$this->activityGaps($user, $opportunities['open_count']),
                    'total_open_value' => $opportunities['open_amount'],
                    'total_won_value' => $opportunities['won_amount'],
                    'total_lost_value' => $opportunities['lost_amount'],
                    'truncated' => $opportunities['truncated'],
                ],
                'tasks' => $this->taskSummary($workspaceId, $today->clone()->utc(), $today->clone()->addDays(7)->utc()),
                'notes' => ['total' => Note::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->count()],
            ];
        });
    }

    /** @return array{open_without_open_task: ?int, open_without_tasks_or_notes: ?int} */
    private function activityGaps(User $user, ?int $openCount): array
    {
        $count = static fn (array $filter): ?int => $openCount === null ? null : resolve(OpportunitiesQuery::class)
            ->for($user, new ListQuery(filter: ['is_open' => ['$eq' => true], ...$filter]))->count();

        return [
            'open_without_open_task' => $count(['$not' => ['tasks' => ['is_open' => ['$eq' => true]]]]),
            'open_without_tasks_or_notes' => $count(['tasks' => ['$is_empty' => true], 'notes' => ['$is_empty' => true]]),
        ];
    }

    /** @return array{total: int, overdue: int, due_this_week: int} */
    private function taskSummary(string $workspaceId, DateTimeInterface $todayUtc, DateTimeInterface $weekEndUtc): array
    {
        $total = Task::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->count();
        $fields = $this->taskFieldMetadata($workspaceId);
        $dueDateFieldId = $fields['due_field_id'];

        if ($dueDateFieldId === null) {
            return ['total' => $total, 'overdue' => 0, 'due_this_week' => 0];
        }

        $row = DB::table('tasks as task')
            ->leftJoin('custom_attribute_values as due_cfv', function (JoinClause $join) use ($dueDateFieldId): void {
                $join->on('due_cfv.entity_id', '=', 'task.id')
                    ->where('due_cfv.entity_type', 'task')
                    ->where('due_cfv.custom_attribute_id', $dueDateFieldId);
            })
            ->where('task.workspace_id', $workspaceId)
            ->whereNull('task.deleted_at')
            ->when($fields['terminal_option_ids'] !== [], function (QueryBuilder $query) use ($fields): void {
                $query->whereNotExists(function (QueryBuilder $status) use ($fields): void {
                    $status->select(DB::raw(1))
                        ->from('custom_attribute_values as status_cfv')
                        ->whereColumn('status_cfv.entity_id', 'task.id')
                        ->where('status_cfv.entity_type', 'task')
                        ->where('status_cfv.custom_attribute_id', $fields['status_field_id'])
                        ->whereIn('status_cfv.string_value', $fields['terminal_option_ids']);
                });
            })
            ->selectRaw(
                'COUNT(*) FILTER (WHERE due_cfv.datetime_value < ?) as overdue,
                 COUNT(*) FILTER (WHERE due_cfv.datetime_value >= ? AND due_cfv.datetime_value < ?) as due_this_week',
                [$todayUtc, $todayUtc, $weekEndUtc],
            )
            ->first();

        return [
            'total' => $total,
            'overdue' => (int) ($row->overdue ?? 0),
            'due_this_week' => (int) ($row->due_this_week ?? 0),
        ];
    }

    /** @return array{due_field_id: ?string, status_field_id: ?string, terminal_option_ids: list<string>} */
    private function taskFieldMetadata(string $workspaceId): array
    {
        $row = DB::table('custom_attributes as field')
            ->where('field.tenant_id', $workspaceId)
            ->where('field.entity_type', 'task')
            ->where('field.active', true)
            ->whereIn('field.code', [TaskField::DUE_DATE->value, TaskField::STATUS->value])
            ->selectRaw(implode(', ', [
                'MAX(CASE WHEN field.code = ? THEN field.id END) AS due_field_id',
                'MAX(CASE WHEN field.code = ? THEN field.id END) AS status_field_id',
            ]), [TaskField::DUE_DATE->value, TaskField::STATUS->value])
            ->first();

        $statusFieldId = $row?->status_field_id !== null ? (string) $row->status_field_id : null;

        return [
            'due_field_id' => $row?->due_field_id !== null ? (string) $row->due_field_id : null,
            'status_field_id' => $statusFieldId,
            'terminal_option_ids' => $this->field($workspaceId, CrmEntity::Task->value, $statusFieldId)?->terminalOptionIds() ?? [],
        ];
    }

    private function field(string $workspaceId, string $entityType, ?string $fieldId): ?CustomAttribute
    {
        if ($fieldId === null) {
            return null;
        }

        return resolve(WorkspaceCustomAttributes::class)->forEntity($workspaceId, $entityType)->firstWhere('id', $fieldId);
    }
}
