<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Enums\CrmEntity;
use App\Enums\FilterCondition;
use App\Enums\FilterFieldKind;
use App\Enums\PeriodUnit;
use App\Filament\Tables\FilterBar\FilterField;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Filament\Tables\FilterBar\FilterRuleCompiler;
use App\Filament\Tables\FilterBar\FilterRuleDisplay;
use App\Filament\Tables\FilterBar\FilterRules;
use App\Filament\Tables\FilterBar\FilterValueShape;
use App\Models\User;

// A view stores the filter bar's rules, not the list tools' filter tree, so "assigned to me"
// or "in the past 14 days" stays relative for whoever opens it later.
final readonly class SavedViewRules
{
    private const int MAX_LISTED_OPTIONS = 50;

    /**
     * @return list<array{field: string, label: string, conditions: list<string>, options?: list<string>}>
     */
    public function fields(CrmEntity $entity, User $user): array
    {
        return array_values(array_map(function (FilterField $field): array {
            $options = $this->optionLabels($field);

            return [
                'field' => $field->key,
                'label' => $field->label,
                'conditions' => array_map(fn (FilterCondition $condition): string => $condition->value, $field->conditions()),
                ...$options === [] ? [] : ['options' => $options],
            ];
        }, FilterFieldCatalog::for($entity, $user)));
    }

    /**
     * @return list<array<string, mixed>>|string
     */
    public function validate(CrmEntity $entity, User $user, mixed $filters): array|string
    {
        if (! is_array($filters) || ! array_is_list($filters)) {
            return '`filters` must be a list of rules, each {field, condition, value}.';
        }

        $catalog = FilterFieldCatalog::for($entity, $user);
        $rules = [];

        foreach ($filters as $index => $rule) {
            $checked = $this->rule($rule, $catalog, $user, $entity);

            if (is_string($checked)) {
                return "filters[{$index}]: {$checked}";
            }

            $rules[] = $checked;
        }

        $kept = FilterRules::heal(['rules' => $rules], $catalog, $user)['rules'];

        return count($kept) === count($rules) ? $kept : 'Too many filters for one view. Keep the ones that matter most.';
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     * @return list<string>
     */
    public function describe(CrmEntity $entity, User $user, array $rules): array
    {
        $catalog = FilterFieldCatalog::for($entity, $user);
        $rules = array_values(array_filter($rules, fn (array $rule): bool => isset($catalog[$rule['field'] ?? ''])
            && FilterCondition::tryFrom((string) ($rule['condition'] ?? '')) instanceof FilterCondition));
        $displays = FilterRuleDisplay::describe($rules, $catalog, $user);

        return array_map(fn (array $rule, array $display): string => trim(
            $catalog[$rule['field']]->label.' '.FilterCondition::from((string) $rule['condition'])->label().' '.$display['display'],
        ), $rules, $displays);
    }

    /**
     * @param  array<string, FilterField>  $catalog
     * @return array<string, mixed>|string
     */
    private function rule(mixed $rule, array $catalog, User $user, CrmEntity $entity): array|string
    {
        if (! is_array($rule)) {
            return 'Each rule is an object with field, condition and value.';
        }

        $key = is_string($rule['field'] ?? null) ? $rule['field'] : '';
        $field = $catalog[$key] ?? null;

        if (! $field instanceof FilterField) {
            return "\"{$key}\" is not a field a {$entity->value} view can filter on. Call ListSavedViewsTool with entity_type {$entity->value} for the fields.";
        }

        $conditionName = is_string($rule['condition'] ?? null) ? $rule['condition'] : '';
        $condition = FilterCondition::tryFrom($conditionName);
        $allowed = array_map(fn (FilterCondition $case): string => $case->value, $field->conditions());

        if (! $condition instanceof FilterCondition || ! in_array($condition->value, $allowed, true)) {
            return "\"{$conditionName}\" does not apply to {$key}. Use one of: ".implode(', ', $allowed).'.';
        }

        $canonical = ['field' => $key, 'condition' => $condition->value];

        if ($condition->takesValue()) {
            $value = $this->optionIds($field, $condition, $rule['value'] ?? null);

            if (is_string($value) && $condition->valueShape($field->kind) === 'list') {
                return $value;
            }

            $shaped = FilterValueShape::of($condition, $field->kind, $value);

            if ($shaped === null) {
                return "{$key} {$condition->value} needs ".$this->expected($condition, $field).'.';
            }

            $canonical['value'] = $shaped;
        }

        $healed = FilterRules::heal(['rules' => [$canonical]], $catalog, $user)['rules'][0] ?? null;
        $sent = $canonical['value'] ?? null;

        if ($healed === null || (is_array($sent) && array_is_list($sent) && count($healed['value'] ?? []) !== count($sent))) {
            return $field->kind->holdsRecordIds()
                ? "{$key} takes ids of existing ".($field->kind === FilterFieldKind::Member ? 'workspace members or "@me"' : 'records').'. Look them up first.'
                : "{$key} cannot filter on that value.";
        }

        return $healed;
    }

    // A list-shaped value comes back as a list, or as a string naming the item that matched no option.
    private function optionIds(FilterField $field, FilterCondition $condition, mixed $value): mixed
    {
        if ($condition->valueShape($field->kind) !== 'list') {
            return $value;
        }

        $items = is_array($value) ? array_values($value) : [$value];

        if ($field->kind === FilterFieldKind::Member) {
            return array_map(fn (mixed $item): mixed => in_array($item, ['me', '@me'], true) ? FilterRuleCompiler::ME : $item, $items);
        }

        if ($field->options === [] || ! $field->picksFromOptions()) {
            return $items;
        }

        $ids = [];

        foreach ($items as $item) {
            $id = $this->optionId($field, $item);

            if ($id === null) {
                return 'No option "'.(is_scalar($item) ? $item : '').'" on '.$field->key.'. Options: '.implode(', ', $this->optionLabels($field)).'.';
            }

            $ids[] = $id;
        }

        return $ids;
    }

    private function optionId(FilterField $field, mixed $item): ?string
    {
        if (! is_string($item) || trim($item) === '') {
            return null;
        }

        foreach ($field->options as $option) {
            if ($option['id'] === $item || mb_strtolower($option['label']) === mb_strtolower(trim($item))) {
                return $option['id'];
            }
        }

        return null;
    }

    /** @return list<string> */
    private function optionLabels(FilterField $field): array
    {
        return array_slice(array_column($field->options, 'label'), 0, self::MAX_LISTED_OPTIONS);
    }

    private function expected(FilterCondition $condition, FilterField $field): string
    {
        $units = implode('|', array_column(PeriodUnit::cases(), 'value'));

        return match ($condition->valueShape($field->kind)) {
            'list' => 'a non-empty list of values',
            'number' => 'a number',
            'period' => "{\"amount\": <number>, \"unit\": \"{$units}\"}",
            'unit' => "{\"unit\": \"{$units}\"}",
            default => $field->kind === FilterFieldKind::Date ? 'a date as YYYY-MM-DD, or "@today"' : 'a text value',
        };
    }
}
