<?php

declare(strict_types=1);

namespace App\Queries\Filters;

use App\Enums\CrmEntity;
use App\Models\Opportunity;
use App\Models\User;
use App\Queries\FilterErrors;
use App\Queries\Operand;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\Filters\Filter;

/** @implements Filter<Model> */
final readonly class IsOpenFilter implements Filter
{
    public const string OPERAND = '$eq with true for open records or false for completed or cancelled records. Missing values count as open. Opportunities need a stage marked won';

    public const array EXAMPLE = ['$eq' => true];

    public function __construct(private User $user) {}

    /** @param Builder<Model> $query */
    public function __invoke(Builder $query, mixed $value, string $property): void
    {
        if (! is_array($value) || array_keys($value) !== ['$eq']) {
            throw FilterErrors::at('', __('validation.filter.operator_object', ['name' => $property, 'operator' => '$eq']));
        }

        $open = Operand::boolean($value['$eq']) ?? throw FilterErrors::operand($property, '$eq', __('validation.filter.expected.boolean'));

        $entity = $query->getModel() instanceof Opportunity ? CrmEntity::Opportunity : CrmEntity::Task;
        $field = resolve(WorkspaceCustomAttributes::class)->forEntity($this->user->currentWorkspace, $entity->value)
            ->where('active', true)->firstWhere('code', $entity->boardFieldCode());
        $terminal = $field?->terminalOptionIds() ?? [];

        if ($entity === CrmEntity::Opportunity && $terminal === []) {
            throw FilterErrors::at('', __('validation.filter.no_won_stage'));
        }

        $closed = static fn (Builder $values): Builder => $values
            ->where('custom_attribute_id', $field?->getKey())
            ->whereIn('string_value', $terminal);

        $open ? $query->whereDoesntHave('customAttributeValues', $closed) : $query->whereHas('customAttributeValues', $closed);
    }
}
