<?php

declare(strict_types=1);

namespace App\Queries\Opportunities;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use stdClass;

/**
 * @phpstan-type OpportunityTotals array{total_count: int, total_amount: float, open_count: ?int, open_amount: ?float, won_amount: ?float, lost_amount: ?float}
 * @phpstan-type OpportunityAggregates array{group_by: string, rows: list<array{label: string, count: int, total_amount: float}>, total_count: int, total_amount: float, open_count: ?int, open_amount: ?float, won_amount: ?float, lost_amount: ?float, truncated: bool}
 */
final readonly class OpportunityAggregatesQuery
{
    /**
     * Cap on the number of grouped rows returned. Grand totals are computed
     * separately so they stay accurate even when groups exceed this cap.
     */
    private const int MAX_GROUPS = 100;

    /**
     * Aggregate opportunities by stage or company.
     *
     * @return OpportunityAggregates
     */
    public function get(
        User $user,
        string $groupBy,
        ?string $dateFrom = null,
        ?string $dateTo = null,
    ): array {
        abort_unless($user->can('viewAny', Opportunity::class), 403);

        $workspaceId = $user->currentWorkspace->getKey();

        return match ($groupBy) {
            'stage' => $this->byStage($workspaceId, $dateFrom, $dateTo),
            'company' => $this->byCompany($workspaceId, $dateFrom, $dateTo),
            default => abort(422, "Invalid group_by value: {$groupBy}. Must be 'stage' or 'company'."),
        };
    }

    /**
     * @return OpportunityAggregates
     */
    private function byStage(mixed $workspaceId, ?string $dateFrom, ?string $dateTo): array
    {
        $stageFieldId = $this->resolveFieldId($workspaceId, OpportunityField::STAGE->value);
        $amountFieldId = $this->resolveFieldId($workspaceId, OpportunityField::AMOUNT->value);

        $dateClause = $this->dateClause($dateFrom, $dateTo);
        $dateBindings = $this->dateBindings($dateFrom, $dateTo);

        $amountJoin = $amountFieldId !== null
            ? "LEFT JOIN custom_attribute_values amount_cfv ON amount_cfv.entity_id = o.id AND amount_cfv.entity_type = 'opportunity' AND amount_cfv.custom_attribute_id = ?"
            : '';
        $amountSelect = $amountFieldId !== null
            ? 'COALESCE(SUM(amount_cfv.float_value), 0) as total_amount'
            : '0 as total_amount';
        $amountBindings = $amountFieldId !== null ? [$amountFieldId] : [];

        $totals = $this->grandTotals($workspaceId, $amountFieldId, $dateFrom, $dateTo);

        if ($stageFieldId === null) {
            $mappedRows = [[
                'label' => 'Unspecified',
                'count' => $totals['total_count'],
                'total_amount' => $totals['total_amount'],
            ]];

            return $this->buildResult('stage', $mappedRows, $totals);
        }

        $rows = DB::select(
            "SELECT stage_cfv.string_value as stage_option_id, COUNT(*) as count, {$amountSelect}
             FROM opportunities o
             LEFT JOIN custom_attribute_values stage_cfv ON stage_cfv.entity_id = o.id AND stage_cfv.entity_type = 'opportunity' AND stage_cfv.custom_attribute_id = ?
             {$amountJoin}
             WHERE o.workspace_id = ? AND o.deleted_at IS NULL{$dateClause}
             GROUP BY stage_cfv.string_value
             ORDER BY count DESC
             LIMIT ".(self::MAX_GROUPS + 1),
            [$stageFieldId, ...$amountBindings, $workspaceId, ...$dateBindings],
        );

        $stageOptions = DB::table('custom_attribute_options')
            ->where('custom_attribute_id', $stageFieldId)
            ->pluck('name', 'id');

        $mappedRows = [];
        foreach ($rows as $row) {
            $optionId = $row->stage_option_id;
            // An opportunity with no stage and one pointing at a deleted option are
            // different facts, so they must not share a label: callers key on it.
            $label = match (true) {
                $optionId === null => 'Unspecified',
                isset($stageOptions[$optionId]) => (string) $stageOptions[$optionId],
                default => "Unknown stage ({$optionId})",
            };
            $mappedRows[] = [
                'label' => $label,
                'count' => (int) $row->count,
                'total_amount' => (float) $row->total_amount,
            ];
        }

        return $this->buildResult('stage', $mappedRows, $totals);
    }

    /**
     * @return OpportunityAggregates
     */
    private function byCompany(mixed $workspaceId, ?string $dateFrom, ?string $dateTo): array
    {
        $amountFieldId = $this->resolveFieldId($workspaceId, OpportunityField::AMOUNT->value);

        $dateClause = $this->dateClause($dateFrom, $dateTo);
        $dateBindings = $this->dateBindings($dateFrom, $dateTo);

        $amountJoin = $amountFieldId !== null
            ? "LEFT JOIN custom_attribute_values amount_cfv ON amount_cfv.entity_id = o.id AND amount_cfv.entity_type = 'opportunity' AND amount_cfv.custom_attribute_id = ?"
            : '';
        $amountSelect = $amountFieldId !== null
            ? 'COALESCE(SUM(amount_cfv.float_value), 0) as total_amount'
            : '0 as total_amount';
        $amountBindings = $amountFieldId !== null ? [$amountFieldId] : [];

        $rows = DB::select(
            "SELECT COALESCE(c.name, 'No Company') as label, COUNT(*) as count, {$amountSelect}
             FROM opportunities o
             LEFT JOIN companies c ON c.id = o.company_id AND c.workspace_id = o.workspace_id AND c.deleted_at IS NULL
             {$amountJoin}
             WHERE o.workspace_id = ? AND o.deleted_at IS NULL{$dateClause}
             GROUP BY c.id, c.name
             ORDER BY count DESC
             LIMIT ".(self::MAX_GROUPS + 1),
            [...$amountBindings, $workspaceId, ...$dateBindings],
        );

        $mappedRows = [];
        foreach ($rows as $row) {
            $mappedRows[] = [
                'label' => (string) $row->label,
                'count' => (int) $row->count,
                'total_amount' => (float) $row->total_amount,
            ];
        }

        $totals = $this->grandTotals($workspaceId, $amountFieldId, $dateFrom, $dateTo);

        return $this->buildResult('company', $mappedRows, $totals);
    }

    /**
     * Grand totals across ALL matching opportunities, independent of the grouped
     * row cap, so reported counts and pipeline value stay correct when the number
     * of groups exceeds the cap.
     *
     * @return OpportunityTotals
     */
    private function grandTotals(mixed $workspaceId, mixed $amountFieldId, ?string $dateFrom, ?string $dateTo): array
    {
        $dateClause = $this->dateClause($dateFrom, $dateTo);
        $dateBindings = $this->dateBindings($dateFrom, $dateTo);

        $amountJoin = $amountFieldId !== null
            ? "LEFT JOIN custom_attribute_values amount_cfv ON amount_cfv.entity_id = o.id AND amount_cfv.entity_type = 'opportunity' AND amount_cfv.custom_attribute_id = ?"
            : '';
        $amountSelect = $amountFieldId !== null
            ? 'COALESCE(SUM(amount_cfv.float_value), 0) as total_amount'
            : '0 as total_amount';
        $amountBindings = $amountFieldId !== null ? [$amountFieldId] : [];

        $stage = resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $workspaceId, CrmEntity::Opportunity->value)
            ->first(fn (CustomAttribute $field): bool => $field->active && $field->code === OpportunityField::STAGE->value);

        $stages = collect(DB::select(
            "SELECT stage_cfv.string_value as stage_option_id, COUNT(*) as count, {$amountSelect}
             FROM opportunities o
             LEFT JOIN custom_attribute_values stage_cfv ON stage_cfv.entity_id = o.id AND stage_cfv.entity_type = 'opportunity' AND stage_cfv.custom_attribute_id = ?
             {$amountJoin}
             WHERE o.workspace_id = ? AND o.deleted_at IS NULL{$dateClause}
             GROUP BY stage_cfv.string_value",
            [$stage?->getKey(), ...$amountBindings, $workspaceId, ...$dateBindings],
        ));

        // A deal with no stage, or one whose option was deleted, is not closed, so it counts as open.
        $closedIds = $stage?->terminalOptionIds() ?? [];
        $open = $closedIds === [] ? null : $stages->reject(fn (stdClass $row): bool => in_array($row->stage_option_id, $closedIds, true));

        return [
            'total_count' => (int) $stages->sum('count'),
            'total_amount' => (float) $stages->sum('total_amount'),
            'open_count' => $open instanceof Collection ? (int) $open->sum('count') : null,
            'open_amount' => $open instanceof Collection && $amountFieldId !== null ? (float) $open->sum('total_amount') : null,
            'won_amount' => $amountFieldId === null ? null : $this->amountIn($stages, $stage, OptionCategory::Completed),
            'lost_amount' => $amountFieldId === null ? null : $this->amountIn($stages, $stage, OptionCategory::Cancelled),
        ];
    }

    // A stage list with no option in the category cannot say, so the amount is null rather than zero.
    /** @param  Collection<int, stdClass>  $stages */
    private function amountIn(Collection $stages, ?CustomAttribute $stage, OptionCategory $category): ?float
    {
        $optionIds = $stage?->optionIdsIn($category) ?? [];

        return $optionIds === [] ? null : (float) $stages->whereIn('stage_option_id', $optionIds)->sum('total_amount');
    }

    private function resolveFieldId(mixed $workspaceId, string $code): mixed
    {
        return CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', 'opportunity')
            ->where('code', $code)
            ->active()
            ->value('id');
    }

    private function dateClause(?string $dateFrom, ?string $dateTo): string
    {
        $clause = '';

        if ($dateFrom !== null) {
            $clause .= ' AND o.created_at >= ?';
        }

        if ($dateTo !== null) {
            $clause .= ' AND o.created_at <= ?';
        }

        return $clause;
    }

    /**
     * @return list<string>
     */
    private function dateBindings(?string $dateFrom, ?string $dateTo): array
    {
        $bindings = [];

        if ($dateFrom !== null) {
            $bindings[] = $dateFrom;
        }

        if ($dateTo !== null) {
            $bindings[] = $dateTo.' 23:59:59';
        }

        return $bindings;
    }

    /**
     * @param  list<array{label: string, count: int, total_amount: float}>  $rows
     * @param  OpportunityTotals  $totals
     * @return OpportunityAggregates
     */
    private function buildResult(string $groupBy, array $rows, array $totals): array
    {
        $truncated = count($rows) > self::MAX_GROUPS;

        return [
            'group_by' => $groupBy,
            'rows' => array_slice($rows, 0, self::MAX_GROUPS),
            ...$totals,
            'truncated' => $truncated,
        ];
    }
}
