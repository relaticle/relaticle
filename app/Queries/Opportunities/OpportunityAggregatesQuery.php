<?php

declare(strict_types=1);

namespace App\Queries\Opportunities;

use App\Data\ListQuery;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Queries\ViewerZone;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use stdClass;

/**
 * @phpstan-type OpportunityGroup array{label: string, count: int, total_amount: float}
 * @phpstan-type OpportunityTotals array{total_count: int, total_amount: float, open_count: ?int, open_amount: ?float, won_amount: ?float, lost_amount: ?float}
 * @phpstan-type OpportunityAggregates array{group_by: string, rows: list<OpportunityGroup>, total_count: int, total_amount: float, open_count: ?int, open_amount: ?float, won_amount: ?float, lost_amount: ?float, truncated: bool}
 */
final readonly class OpportunityAggregatesQuery
{
    private const int MAX_GROUPS = 100;

    /**
     * @param  array<string, mixed>  $filter
     * @return OpportunityAggregates
     */
    public function get(
        User $user,
        string $groupBy,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        array $filter = [],
    ): array {
        $list = new ListQuery(filter: $filter, viewerZone: ViewerZone::lenient($user->effectiveTimezone()));
        $matching = resolve(OpportunitiesQuery::class)->for($user, $list)->getEloquentBuilder()->reorder()->toBase();

        $workspaceId = (string) $user->currentWorkspace->getKey();
        $attributes = resolve(WorkspaceCustomAttributes::class)
            ->forEntity($workspaceId, CrmEntity::Opportunity->value)
            ->where('active', true)
            ->keyBy('code');
        $stage = $attributes->get(OpportunityField::STAGE->value);
        $amount = $attributes->get(OpportunityField::AMOUNT->value);

        $opportunities = $this->opportunities($matching, $amount, $dateFrom, $dateTo);
        $stages = $this->byStage($opportunities->clone(), $stage);

        $rows = match ($groupBy) {
            'stage' => $this->stageRows($stages, $stage),
            'company' => $this->companyRows($opportunities),
            default => abort(422, "Invalid group_by value: {$groupBy}. Must be 'stage' or 'company'."),
        };

        return [
            'group_by' => $groupBy,
            'rows' => array_slice($rows, 0, self::MAX_GROUPS),
            ...$this->totals($stages, $stage, $amount instanceof CustomAttribute),
            'truncated' => count($rows) > self::MAX_GROUPS,
        ];
    }

    private function opportunities(Builder $matching, ?CustomAttribute $amount, ?string $dateFrom, ?string $dateTo): Builder
    {
        return $matching
            ->leftJoin('custom_attribute_values as amount', function (JoinClause $join) use ($amount): void {
                $join->on('amount.entity_id', '=', 'opportunities.id')
                    ->where('amount.entity_type', CrmEntity::Opportunity->value)
                    ->where('amount.custom_attribute_id', $amount?->getKey());
            })
            ->when($dateFrom !== null, fn (Builder $query): Builder => $query->where('opportunities.created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn (Builder $query): Builder => $query->where('opportunities.created_at', '<=', "{$dateTo} 23:59:59"))
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount.float_value), 0) as total_amount')
            ->orderByDesc('count');
    }

    /** @return Collection<int, stdClass> */
    private function byStage(Builder $opportunities, ?CustomAttribute $stage): Collection
    {
        return $opportunities
            ->leftJoin('custom_attribute_values as stage', function (JoinClause $join) use ($stage): void {
                $join->on('stage.entity_id', '=', 'opportunities.id')
                    ->where('stage.entity_type', CrmEntity::Opportunity->value)
                    ->where('stage.custom_attribute_id', $stage?->getKey());
            })
            ->addSelect('stage.string_value as stage_option_id')
            ->groupBy('stage.string_value')
            ->get();
    }

    /**
     * @param  Collection<int, stdClass>  $stages
     * @return list<OpportunityGroup>
     */
    private function stageRows(Collection $stages, ?CustomAttribute $stage): array
    {
        $names = $stage?->options->pluck('name', 'id') ?? collect();

        // An opportunity with no stage and one pointing at a deleted option are
        // different facts, so they must not share a label: callers key on it.
        return array_values($stages->map(fn (stdClass $row): array => $this->row(
            $row,
            $row->stage_option_id === null
                ? 'Unspecified'
                : (string) $names->get($row->stage_option_id, "Unknown stage ({$row->stage_option_id})"),
        ))->all());
    }

    /** @return list<OpportunityGroup> */
    private function companyRows(Builder $opportunities): array
    {
        return array_values($opportunities
            ->leftJoin('companies', function (JoinClause $join): void {
                $join->on('companies.id', '=', 'opportunities.company_id')
                    ->on('companies.workspace_id', '=', 'opportunities.workspace_id')
                    ->whereNull('companies.deleted_at');
            })
            ->addSelect('companies.name')
            ->groupBy('companies.id', 'companies.name')
            ->limit(self::MAX_GROUPS + 1)
            ->get()
            ->map(fn (stdClass $row): array => $this->row($row, $row->name ?? 'No Company'))
            ->all());
    }

    /** @return OpportunityGroup */
    private function row(stdClass $row, string $label): array
    {
        return [
            'label' => $label,
            'count' => (int) $row->count,
            'total_amount' => (float) $row->total_amount,
        ];
    }

    /**
     * @param  Collection<int, stdClass>  $stages
     * @return OpportunityTotals
     */
    private function totals(Collection $stages, ?CustomAttribute $stage, bool $hasAmount): array
    {
        // A deal with no stage, or one whose option was deleted, is not closed, so it counts as open.
        $closedIds = $stage?->terminalOptionIds() ?? [];
        $open = $closedIds === [] ? null : $stages->whereNotInStrict('stage_option_id', $closedIds);

        return [
            'total_count' => (int) $stages->sum('count'),
            'total_amount' => (float) $stages->sum('total_amount'),
            'open_count' => $open instanceof Collection ? (int) $open->sum('count') : null,
            'open_amount' => $open instanceof Collection && $hasAmount ? (float) $open->sum('total_amount') : null,
            'won_amount' => $hasAmount ? $this->amountIn($stages, $stage, OptionCategory::Completed) : null,
            'lost_amount' => $hasAmount ? $this->amountIn($stages, $stage, OptionCategory::Cancelled) : null,
        ];
    }

    // A stage list with no option in the category cannot say, so the amount is null rather than zero.
    /** @param  Collection<int, stdClass>  $stages */
    private function amountIn(Collection $stages, ?CustomAttribute $stage, OptionCategory $category): ?float
    {
        $optionIds = $stage?->optionIdsIn($category) ?? [];

        return $optionIds === [] ? null : (float) $stages->whereInStrict('stage_option_id', $optionIds)->sum('total_amount');
    }
}
