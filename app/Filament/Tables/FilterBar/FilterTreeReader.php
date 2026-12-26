<?php

declare(strict_types=1);

namespace App\Filament\Tables\FilterBar;

use App\Enums\FilterFieldKind;
use App\Models\User;

final readonly class FilterTreeReader
{
    /**
     * The rules that say exactly what a stored filter says. Null when the filter bar cannot show all of it.
     *
     * @param  array<array-key, mixed>  $filter
     * @param  array<string, FilterField>  $catalog
     * @return list<array<string, mixed>>|null
     */
    public static function read(array $filter, array $catalog, User $user, string $zone): ?array
    {
        $rules = [];

        foreach (self::nodes($filter, $catalog) as $node) {
            $rule = self::rule($node, $catalog, $user, $zone);

            if ($rule === null) {
                return null;
            }

            $rules[] = $rule;
        }

        $kept = FilterRules::heal(['rules' => $rules], $catalog, $user)['rules'];

        return count($kept) === count($rules) ? $kept : null;
    }

    /**
     * @param  array<array-key, mixed>  $filter
     * @param  array<string, FilterField>  $catalog
     * @return list<array<array-key, mixed>>
     */
    private static function nodes(array $filter, array $catalog): array
    {
        $nodes = [];

        foreach ($filter as $name => $value) {
            if ($name === '$and' && is_array($value)) {
                foreach ($value as $branch) {
                    array_push($nodes, ...(is_array($branch) ? self::nodes($branch, $catalog) : [['$and' => $branch]]));
                }

                continue;
            }

            if ($name === 'custom_attributes' && is_array($value)) {
                foreach ($value as $code => $operators) {
                    foreach (self::operators($catalog[FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX.$code] ?? null, $operators) as $single) {
                        $nodes[] = ['custom_attributes' => [$code => $single]];
                    }
                }

                continue;
            }

            foreach (self::operators($catalog[$name] ?? null, $value) as $single) {
                $nodes[] = [$name => $single];
            }
        }

        return $nodes;
    }

    /** @return list<mixed> */
    private static function operators(?FilterField $field, mixed $operators): array
    {
        // Two operators on a field with many values must match the same value, which two rules cannot say.
        if (! is_array($operators) || ! in_array($field?->kind, [FilterFieldKind::Number, FilterFieldKind::Date], true)) {
            return [$operators];
        }

        return array_map(static fn (int|string $operator, mixed $operand): array => [$operator => $operand], array_keys($operators), array_values($operators));
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @param  array<string, FilterField>  $catalog
     * @return array<string, mixed>|null
     */
    private static function rule(array $node, array $catalog, User $user, string $zone): ?array
    {
        $negated = array_key_first($node) === '$not';
        $inner = $negated ? $node['$not'] : $node;
        $name = is_array($inner) && count($inner) === 1 ? (string) array_key_first($inner) : '';
        $operators = $inner[$name] ?? null;
        $code = $name === 'custom_attributes' && is_array($operators) && count($operators) === 1 ? (string) array_key_first($operators) : null;
        $field = $catalog[$code === null ? $name : FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX.$code] ?? null;
        $operators = $code === null ? $operators : $operators[$code];

        if (! $field instanceof FilterField || ! is_array($operators) || count($operators) !== 1) {
            return null;
        }

        [$operator, $operand] = self::canonical($field, (string) array_key_first($operators), array_first($operators));
        $said = $code === null ? [$name => [$operator => $operand]] : [$name => [$code => [$operator => $operand]]];
        $said = ['$and' => [$negated ? ['$not' => $said] : $said]];

        foreach ($field->conditions() as $condition) {
            foreach ([$operand, is_array($operand) ? array_first($operand) : null] as $value) {
                $rule = ['field' => $field->key, 'condition' => $condition->value, ...($condition->takesValue() ? ['value' => $value] : [])];

                if ((new FilterRuleCompiler)->compile([$rule], $catalog, $user, $zone) === $said) {
                    return self::personal($rule, $field, $user);
                }
            }
        }

        return null;
    }

    /** @return array{string, mixed} */
    private static function canonical(FilterField $field, string $operator, mixed $operand): array
    {
        if ($operator === '$eq' && is_string($operand) && in_array($field->kind, [FilterFieldKind::Choice, FilterFieldKind::Member, FilterFieldKind::Relation], true)) {
            [$operator, $operand] = ['$in', [$operand]];
        }

        if (! is_array($operand) || ! $field->picksFromOptions()) {
            return [$operator, $operand];
        }

        $ids = array_column($field->options, 'id');
        $named = array_column($field->options, 'id', 'label');

        return [$operator, array_map(static fn (mixed $value): mixed => is_string($value) && ! in_array($value, $ids, true) ? $named[$value] ?? $value : $value, $operand)];
    }

    // The bar offers the person who reads it as "me".
    /**
     * @param  array<string, mixed>  $rule
     * @return array<string, mixed>
     */
    private static function personal(array $rule, FilterField $field, User $user): array
    {
        if ($field->kind !== FilterFieldKind::Member || ! is_array($rule['value'] ?? null)) {
            return $rule;
        }

        return [...$rule, 'value' => array_map(static fn (string $id): string => $id === $user->id ? FilterRuleCompiler::ME : $id, $rule['value'])];
    }
}
