<?php

declare(strict_types=1);

namespace App\Queries\Crm;

use App\Data\OpportunityStages;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Queries\Opportunities\OpportunityAggregatesQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\OptionCategory;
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

        $read = function () use ($workspaceId, $timezone, $today): array {
            $counts = $this->snapshot($workspaceId, $today);
            $stages = collect($this->stages($counts));
            if ($counts->pending || $stages->sum('count') !== $counts->opportunities) {
                $counts = $this->snapshot($workspaceId, $today, live: true);
                $stages = collect($this->stages($counts));
            }

            return [
                'as_of' => ['date' => $today->toDateString(), 'timezone' => $timezone],
                'companies' => ['total' => (int) $counts->companies],
                'people' => ['total' => (int) $counts->people],
                'opportunities' => $this->opportunityAggregates->summary($stages, $this->options($counts), $counts->has_amount),
                'tasks' => [
                    'total' => (int) $counts->tasks,
                    'overdue' => (int) $counts->overdue,
                    'due_this_week' => (int) $counts->due_this_week,
                ],
                'notes' => ['total' => (int) $counts->notes],
            ];
        };

        return DB::transactionLevel() > 0 ? $read() : Cache::remember($cacheKey, 60, $read);
    }

    /** @return list<stdClass> */
    private function stages(stdClass $counts): array
    {
        return json_decode($counts->stages ?? '[]', flags: JSON_THROW_ON_ERROR);
    }

    private function options(stdClass $counts): OpportunityStages
    {
        $names = $won = $lost = [];
        foreach (json_decode($counts->options ?? '[]', flags: JSON_THROW_ON_ERROR) as $option) {
            $names[$option->id] = $counts->encrypted && ! in_array($option->name, [null, '', '0'], true)
                ? Crypt::decryptString($option->name)
                : (string) $option->name;
            if ($option->category === OptionCategory::Completed->value) {
                $won[] = $option->id;
            } elseif ($option->category === OptionCategory::Cancelled->value) {
                $lost[] = $option->id;
            }
        }

        return new OpportunityStages($names, $won, $lost);
    }

    private function snapshot(string $workspaceId, CarbonImmutable $today, bool $live = false): stdClass
    {
        $source = $live ? 'live_opportunity_summary_facts' : 'opportunity_summary_facts';

        return DB::selectOne(<<<SQL
            WITH fields AS (
                SELECT id, code, settings->>'encrypted' = 'true' AS encrypted FROM custom_attributes
                WHERE tenant_id = :workspace AND active AND (
                    (entity_type = 'opportunity' AND code IN ('stage', 'amount')) OR
                    (entity_type = 'task' AND code IN ('status', 'due_date'))
                )
            ), statuses AS (
                SELECT id::text, settings->>'category' AS category FROM custom_attribute_options
                WHERE tenant_id = :workspace AND custom_attribute_id = (SELECT id FROM fields WHERE code = 'status')
            ), closed AS (
                SELECT id FROM statuses WHERE category IN ('completed', 'cancelled')
                    AND EXISTS (SELECT FROM statuses WHERE category = 'completed')
            ), stages AS (
                SELECT CASE WHEN EXISTS (SELECT FROM fields WHERE code = 'stage') THEN stage_id END AS stage_option_id,
                    count(*) AS count, coalesce(sum(amount) FILTER (WHERE EXISTS (SELECT FROM fields WHERE code = 'amount')), 0) AS total_amount,
                    count(*) FILTER (WHERE task_statuses <@ ARRAY(SELECT id FROM closed)) AS without_open_task,
                    count(*) FILTER (WHERE NOT has_note AND cardinality(task_statuses) = 0) AS without_activity
                FROM $source WHERE workspace_id = :workspace GROUP BY 1 ORDER BY count DESC
            )
            SELECT (SELECT encrypted FROM fields WHERE code = 'stage') AS encrypted,
                (SELECT json_agg(opts) FROM (
                    SELECT id, name, settings->>'category' AS category FROM custom_attribute_options
                    WHERE tenant_id = :workspace AND custom_attribute_id = (SELECT id FROM fields WHERE code = 'stage')
                ) opts) AS options,
                EXISTS (SELECT FROM opportunity_summary_changes WHERE transaction_id = pg_current_xact_id_if_assigned()) AS pending,
                EXISTS (SELECT FROM fields WHERE code = 'amount') AS has_amount,
                (SELECT json_agg(stages) FROM stages) AS stages,
                (SELECT count(*) FROM opportunities WHERE workspace_id = :workspace AND deleted_at IS NULL) AS opportunities,
                (SELECT count(*) FROM companies WHERE workspace_id = :workspace AND deleted_at IS NULL) AS companies,
                (SELECT count(*) FROM people WHERE workspace_id = :workspace AND deleted_at IS NULL) AS people,
                (SELECT count(*) FROM notes WHERE workspace_id = :workspace AND deleted_at IS NULL) AS notes,
                count(*) AS tasks,
                count(*) FILTER (WHERE done.id IS NULL AND due.datetime_value < :today) AS overdue,
                count(*) FILTER (WHERE done.id IS NULL AND due.datetime_value >= :today AND due.datetime_value < :next_week) AS due_this_week
            FROM tasks t
            LEFT JOIN custom_attribute_values done ON done.tenant_id = t.workspace_id AND done.entity_type = 'task' AND done.entity_id = t.id
                AND done.custom_attribute_id = (SELECT id FROM fields WHERE code = 'status') AND done.string_value = ANY(ARRAY(SELECT id FROM closed))
            LEFT JOIN custom_attribute_values due ON due.tenant_id = t.workspace_id AND due.entity_type = 'task' AND due.entity_id = t.id
                AND due.custom_attribute_id = (SELECT id FROM fields WHERE code = 'due_date')
            WHERE t.workspace_id = :workspace AND t.deleted_at IS NULL
            SQL, ['workspace' => $workspaceId, 'today' => $today->utc(), 'next_week' => $today->addDays(7)->utc()]);
    }
}
