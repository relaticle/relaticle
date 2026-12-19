<?php

declare(strict_types=1);

namespace App\Queries\Sorts;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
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

        $query->scopes(['orderByCustomAttribute' => [$this->field, $descending ? 'desc' : 'asc']]);
    }
}
