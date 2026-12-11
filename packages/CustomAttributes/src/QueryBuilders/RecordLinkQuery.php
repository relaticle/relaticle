<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\QueryBuilders;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;
use Relaticle\CustomAttributes\Data\LinkEnd;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;

/**
 * Filter, search, and sort a host table by the edges of one relationship definition.
 * Every clause is an indexed correlated subquery, so none of them read json_value.
 */
final readonly class RecordLinkQuery
{
    /**
     * @internal
     */
    public function __construct(
        private EntitySearchQuery $entitySearch,
    ) {}

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, mixed>|Builder<covariant Model>  $targetIds
     * @return Builder<TModel>
     */
    public function whereLinkedTo(Builder $query, CustomAttribute $field, array|Builder $targetIds): Builder
    {
        $definition = $field->relationshipDefinitionOrFail();
        $host = $query->getModel();

        return $query->where(function (Builder $outer) use ($definition, $field, $host, $targetIds): void {
            foreach ($definition->readEnds($field) as $end) {
                $outer->orWhereExists(function (QueryBuilder $sub) use ($definition, $host, $end, $targetIds): void {
                    $this->edge($sub, $definition, $host, $end)
                        ->whereIn($this->column($end->side->opposite()->idColumn()), $targetIds);
                });
            }
        });
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int, string>  $searchAttributes
     * @return Builder<TModel>
     */
    public function whereLinkedMatching(Builder $query, CustomAttribute $field, array $searchAttributes, string $search): Builder
    {
        $definition = $field->relationshipDefinitionOrFail();
        $target = $this->targetModel($definition->farEnd($field));

        if (! $target instanceof Model || $searchAttributes === []) {
            return $query;
        }

        $host = $query->getModel();

        // The matching-ids subquery is uncorrelated, so it needs no alias even when the
        // host and the target are the same table.
        $matches = $this->entitySearch
            ->apply($target->newQuery(), $search, $searchAttributes, Entities::getEntity($target::class)?->getResourceClass())
            ->select($target->qualifyColumn($target->getKeyName()))
            ->getQuery();

        return $query->where(function (Builder $outer) use ($definition, $field, $host, $matches): void {
            foreach ($definition->readEnds($field) as $end) {
                $outer->orWhereExists(function (QueryBuilder $sub) use ($definition, $host, $end, $matches): void {
                    $this->edge($sub, $definition, $host, $end)
                        ->whereIn($this->column($end->side->opposite()->idColumn()), $matches);
                });
            }
        });
    }

    /**
     * Ordering reads the first linked record's primary attribute through scalar
     * subqueries. The target is aliased because a self relationship would otherwise
     * shadow the host row the inner query correlates against.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function orderByLinkedAttribute(Builder $query, CustomAttribute $field, string $attribute, string $sortDirection): Builder
    {
        $definition = $field->relationshipDefinitionOrFail();
        $target = $this->targetModel($definition->farEnd($field));

        if (! $target instanceof Model) {
            return $query;
        }

        $alias = 'custom_attribute_link_target';
        $linkedId = $this->firstLinkedId($definition, $field, $query->getModel());
        $linked = fn (): QueryBuilder => DB::table($target->getTable().' as '.$alias)
            ->where($alias.'.'.$target->getKeyName(), '=', $linkedId);

        // Unlinked rows sort last in both directions, without a NULLS LAST clause.
        return $query
            ->orderByDesc($linked()->selectRaw('count(*)')->whereNotNull($alias.'.'.$attribute))
            ->orderBy($linked()->select($alias.'.'.$attribute)->limit(1), $this->sortDirection($sortDirection));
    }

    /**
     * Each end the host can sit on is one branch, so a symmetric link yields its other record
     * whichever side stored the host.
     */
    private function firstLinkedId(CustomAttributeRelationship $definition, CustomAttribute $field, Model $host): QueryBuilder
    {
        $edges = array_map(fn (LinkEnd $end): QueryBuilder => DB::table($this->table())
            ->select([$this->column($end->side->opposite()->idColumn()).' as linked_id', $this->column('sort_order')])
            ->where($this->column('relationship_id'), $definition->getKey())
            ->whereNull($this->column('active_until'))
            ->where($this->column($end->typeColumn()), $host->getMorphClass())
            ->whereColumn($this->column($end->idColumn()), $host->qualifyColumn($host->getKeyName())), $definition->readEnds($field));

        $union = array_shift($edges);

        foreach ($edges as $edge) {
            $union->unionAll($edge);
        }

        return DB::query()->fromSub($union, 'linked_edges')->select('linked_id')->orderBy('sort_order')->limit(1);
    }

    /** @return 'asc'|'desc' */
    private function sortDirection(string $direction): string
    {
        return strtolower($direction) === 'desc' ? 'desc' : 'asc';
    }

    private function edge(QueryBuilder $sub, CustomAttributeRelationship $definition, Model $host, LinkEnd $end): QueryBuilder
    {
        return $sub->select(new Expression('1'))
            ->from($this->table())
            ->where($this->column('relationship_id'), $definition->getKey())
            ->whereNull($this->column('active_until'))
            ->where($this->column($end->typeColumn()), $host->getMorphClass())
            ->whereColumn($this->column($end->idColumn()), $host->qualifyColumn($host->getKeyName()));
    }

    private function targetModel(LinkEnd $target): ?Model
    {
        $entityClass = Relation::getMorphedModel($target->entityType) ?? $target->entityType;

        if (! class_exists($entityClass) || ! is_subclass_of($entityClass, Model::class)) {
            return null;
        }

        return new $entityClass;
    }

    private function column(string $column): string
    {
        return $this->table().'.'.$column;
    }

    private function table(): string
    {
        return (string) config('custom-attributes.database.table_names.custom_attribute_links');
    }
}
