<?php

declare(strict_types=1);

namespace App\Queries\Crm;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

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
            $fields = $this->fields($workspaceId);
            $stage = $fields->get(OpportunityField::STAGE->value);
            $amount = $fields->get(OpportunityField::AMOUNT->value);
            $tasks = $this->tasks($workspaceId, $fields->get(TaskField::STATUS->value));
            $counts = $this->counts($user->currentWorkspace, $tasks->clone(), $fields->get(TaskField::DUE_DATE->value), $today);
            $stages = $this->opportunityAggregates->summaryStages($user, $stage, $amount)
                ->leftJoinSub($this->activity($workspaceId, $tasks), 'activity', 'activity.opportunity_id', '=', 'opportunities.id')
                ->selectRaw('COUNT(*) FILTER (WHERE activity.has_open_task IS NOT TRUE) AS without_open_task')
                ->selectRaw('COUNT(*) FILTER (WHERE activity.opportunity_id IS NULL) AS without_activity')
                ->get();

            return [
                'as_of' => ['date' => $today->toDateString(), 'timezone' => $timezone],
                'companies' => ['total' => (int) $counts->companies],
                'people' => ['total' => (int) $counts->people],
                'opportunities' => $this->opportunityAggregates->summary($stages, $stage, $amount instanceof CustomAttribute),
                'tasks' => [
                    'total' => (int) $counts->tasks,
                    'overdue' => (int) $counts->overdue,
                    'due_this_week' => (int) $counts->due_this_week,
                ],
                'notes' => ['total' => (int) $counts->notes],
            ];
        });
    }

    /** @return Collection<string, CustomAttribute> */
    private function fields(string $workspaceId): Collection
    {
        return CustomAttribute::query()->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('active', true)
            ->where(fn (EloquentBuilder $fields): EloquentBuilder => $fields
                ->where(fn (EloquentBuilder $query): EloquentBuilder => $query->where('entity_type', CrmEntity::Opportunity->value)
                    ->whereIn('code', [OpportunityField::STAGE->value, OpportunityField::AMOUNT->value]))
                ->orWhere(fn (EloquentBuilder $query): EloquentBuilder => $query->where('entity_type', CrmEntity::Task->value)
                    ->whereIn('code', [TaskField::STATUS->value, TaskField::DUE_DATE->value])))
            ->with(['options' => static function (HasMany $options) use ($workspaceId): void {
                $options->chaperone('customAttribute')->without('customAttribute')
                    ->withoutGlobalScopes()->where('tenant_id', $workspaceId);
            }])
            ->get()
            ->keyBy('code');
    }

    private function tasks(string $workspaceId, ?CustomAttribute $status): Builder
    {
        return Task::query()->withoutGlobalScope(WorkspaceScope::class)->where('tasks.workspace_id', $workspaceId)->listed()->toBase()
            ->leftJoin('custom_attribute_values as closed', function (JoinClause $join) use ($status): void {
                $join->on('closed.entity_id', '=', 'tasks.id')
                    ->on('closed.tenant_id', '=', 'tasks.workspace_id')
                    ->where('closed.entity_type', CrmEntity::Task->value)
                    ->where('closed.custom_attribute_id', $status?->getKey())
                    ->whereIn('closed.string_value', $status?->terminalOptionIds() ?? []);
            });
    }

    private function activity(string $workspaceId, Builder $tasks): Builder
    {
        $links = $tasks->join('taskables', 'taskables.task_id', '=', 'tasks.id')
            ->where('taskables.taskable_type', CrmEntity::Opportunity->value)
            ->selectRaw('taskables.taskable_id AS opportunity_id, closed.entity_id IS NULL AS is_open_task');

        $notes = Note::query()->withoutGlobalScope(WorkspaceScope::class)->where('notes.workspace_id', $workspaceId)->toBase()
            ->join('noteables', 'noteables.note_id', '=', 'notes.id')
            ->where('noteables.noteable_type', CrmEntity::Opportunity->value)
            ->selectRaw('noteables.noteable_id AS opportunity_id, FALSE AS is_open_task');

        // Group IDs by byte, without language sorting. Each opportunity must contribute its amount once.
        return DB::query()->fromSub($links->unionAll($notes), 'links')
            ->selectRaw('opportunity_id COLLATE "C" AS opportunity_id, BOOL_OR(is_open_task) AS has_open_task')
            ->groupByRaw('opportunity_id COLLATE "C"');
    }

    private function counts(Workspace $workspace, Builder $tasks, ?CustomAttribute $dueDate, CarbonImmutable $today): stdClass
    {
        $workspaceId = $workspace->getKey();

        return $tasks->leftJoinSub(Task::actionableIds($workspace), 'actionable', 'actionable.id', '=', 'tasks.id')
            ->leftJoin('custom_attribute_values as due', function (JoinClause $join) use ($dueDate): void {
                $join->on('due.entity_id', '=', 'tasks.id')
                    ->on('due.tenant_id', '=', 'tasks.workspace_id')
                    ->where('due.entity_type', CrmEntity::Task->value)
                    ->where('due.custom_attribute_id', $dueDate?->getKey());
            })
            ->selectRaw('COUNT(*) AS tasks')
            ->selectRaw('COUNT(*) FILTER (WHERE closed.entity_id IS NULL AND actionable.id IS NOT NULL AND due.datetime_value < ?) AS overdue', [$today->utc()])
            ->selectRaw('COUNT(*) FILTER (WHERE closed.entity_id IS NULL AND actionable.id IS NOT NULL AND due.datetime_value >= ? AND due.datetime_value < ?) AS due_this_week', [$today->utc(), $today->addDays(7)->utc()])
            ->selectSub(Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->selectRaw('COUNT(*)'), 'companies')
            ->selectSub(People::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->selectRaw('COUNT(*)'), 'people')
            ->selectSub(Note::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspaceId)->selectRaw('COUNT(*)'), 'notes')
            ->firstOrFail();
    }
}
