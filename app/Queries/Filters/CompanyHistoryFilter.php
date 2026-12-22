<?php

declare(strict_types=1);

namespace App\Queries\Filters;

use App\Enums\CrmEntity;
use App\Models\Task;
use App\Models\User;
use App\Queries\EntityFilters;
use App\Queries\FilterDefinition;
use App\Queries\FilterErrors;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\Filters\Filter;

/** @implements Filter<Model> */
final readonly class CompanyHistoryFilter implements Filter
{
    public const string OPERAND = '$in with company IDs to match direct links to those companies, their people or their opportunities';

    public const array EXAMPLE = ['$in' => [FilterDefinition::SAMPLE_ID]];

    public function __construct(private User $user) {}

    /** @param Builder<Model> $query */
    public function __invoke(Builder $query, mixed $value, string $property): void
    {
        if (! is_array($value) || array_keys($value) !== ['$in']) {
            throw FilterErrors::at('', __('validation.filter.operator_object', ['name' => $property, 'operator' => '$in']));
        }

        RelationFilter::ids($property, '$in', $value['$in']);

        $entity = $query->getModel() instanceof Task ? CrmEntity::Task : CrmEntity::Note;
        $logic = new LogicFilter($entity, new EntityFilters($this->user), $this->user);
        $logic($query, [
            ['companies' => $value],
            ['people' => ['company' => $value]],
            ['opportunities' => ['company' => $value]],
        ], '$or');
    }
}
