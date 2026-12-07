<?php

declare(strict_types=1);

namespace App\Queries\Sorts;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\CustomAttributeValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\QueryBuilders\RecordLinkQuery;
use Spatie\QueryBuilder\Sorts\Sort;

/**
 * @implements Sort<Model>
 */
final readonly class CustomAttributeSort implements Sort
{
    public function __construct(private CustomAttribute $field) {}

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public function __invoke(Builder $query, bool $descending, string $property): void
    {
        $definition = $this->field->relationshipDefinition();

        if ($definition instanceof CustomAttributeRelationship) {
            // A link field has no value row to order by: the sort reads the name of the
            // first record it points at, and unlinked rows sort last either way.
            resolve(RecordLinkQuery::class)->orderByLinkedAttribute(
                $query,
                $this->field,
                CrmEntity::tryFrom($definition->farEnd($this->field)->entityType)?->titleColumn() ?? 'name',
                $descending ? 'desc' : 'asc',
            );

            return;
        }

        $model = $query->getModel();

        $column = $this->field->getValueColumn();
        $value = CustomAttributeValue::query()
            ->whereColumn('entity_id', $model->getTable().'.id')
            ->where('entity_type', $model->getMorphClass())
            ->where('custom_attribute_id', $this->field->getKey())
            ->limit(1);

        // Postgres sorts null first when descending, so records holding a value are ranked ahead.
        if ($descending) {
            $query->orderBy($value->clone()->selectRaw('1')->whereNotNull($column));
        }

        $query->orderBy($value->select($column), $descending ? 'desc' : 'asc');
    }
}
