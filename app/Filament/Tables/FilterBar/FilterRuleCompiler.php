<?php

declare(strict_types=1);

namespace App\Filament\Tables\FilterBar;

use App\Enums\CustomAttributeType;
use App\Enums\FilterCondition;
use App\Enums\FilterFieldKind;
use App\Enums\PeriodUnit;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\Filters\StaleDaysFilter;
use App\Queries\Operand;
use App\Support\CustomAttributes\CanonicalValue;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final readonly class FilterRuleCompiler
{
    public const string ME = '@me';

    /**
     * @param  array<array-key, mixed>  $rules
     * @param  array<string, FilterField>  $catalog
     * @return array<string, list<array<string, mixed>>>
     */
    public function compile(array $rules, array $catalog, User $user, string $zone): array
    {
        $nodes = [];

        foreach ($rules as $rule) {
            $node = is_array($rule) ? $this->node($rule, $catalog, $user, $zone) : null;

            if ($node !== null) {
                $nodes[] = $node;
            }
        }

        return $nodes === [] ? [] : ['$and' => $nodes];
    }

    /**
     * @param  array<array-key, mixed>  $rule
     * @param  array<string, FilterField>  $catalog
     * @return array<string, mixed>|null
     */
    private function node(array $rule, array $catalog, User $user, string $zone): ?array
    {
        $key = $rule['field'] ?? null;
        $condition = FilterCondition::tryFrom(is_string($rule['condition'] ?? null) ? $rule['condition'] : '');
        $field = is_string($key) ? ($catalog[$key] ?? null) : null;

        if (! $field instanceof FilterField || ! $condition instanceof FilterCondition || ! in_array($condition, $field->conditions(), true)) {
            return null;
        }

        $operand = $condition->fixedOperand() ?? $this->valued($condition, $field, $rule['value'] ?? null, $user, $zone);

        if ($operand === null) {
            return null;
        }

        $operators = $condition->isPeriod() && is_array($operand)
            ? array_combine($condition->operators($field->kind), $operand)
            : [$condition->operators($field->kind)[0] => $operand];
        $node = str_starts_with($field->key, FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX)
            ? ['custom_attributes' => [substr($field->key, strlen(FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX)) => $operators]]
            : [$field->key => $operators];

        return $condition->isNegated($field->kind) ? ['$not' => $node] : $node;
    }

    /** @return string|int|float|list<string>|null */
    private function valued(FilterCondition $condition, FilterField $field, mixed $value, User $user, string $zone): string|int|float|array|null
    {
        $value = FilterValueShape::of($condition, $field->kind, $value);

        if ($value === null) {
            return null;
        }

        return match ($field->kind) {
            FilterFieldKind::Text => $this->text($value),
            FilterFieldKind::MultiText => $this->multiText($condition, $field, $value),
            FilterFieldKind::Number => $this->number($value, $this->isIntegral($field), null, null),
            FilterFieldKind::Inactivity => $this->number($value, true, 1, StaleDaysFilter::MAX_DAYS),
            FilterFieldKind::Choice, FilterFieldKind::MultiChoice => FilterValueShape::list($value),
            FilterFieldKind::Date => $condition->isPeriod() ? $this->period($condition, $value, $zone) : $this->day($value, $zone),
            FilterFieldKind::Member, FilterFieldKind::Relation, FilterFieldKind::Record => $this->recordIds($field, $value, $user),
            FilterFieldKind::Checkbox => null,
        };
    }

    private function day(mixed $value, string $zone): ?string
    {
        if ($value === '@today') {
            return now($zone)->toDateString();
        }

        $date = is_string($value) && Operand::isBareDate($value) ? Operand::date($value) : null;

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $value : null;
    }

    /** @return list<string>|null */
    private function period(FilterCondition $condition, mixed $value, string $zone): ?array
    {
        $unit = is_array($value) && is_string($value['unit'] ?? null) ? PeriodUnit::tryFrom($value['unit']) : null;
        $amount = is_array($value) ? Operand::integer($value['amount'] ?? null) : null;
        $today = today($zone);

        if (! $unit instanceof PeriodUnit) {
            return null;
        }

        if ($condition === FilterCondition::This) {
            return [$unit->startOf($today)->toDateString(), $unit->endOf($today)->toDateString()];
        }

        if ($amount === null) {
            return null;
        }

        $bounds = $condition === FilterCondition::InThePast
            ? [$unit->minus($today, $amount), $today]
            : [$today, $unit->plus($today, $amount)];

        return array_map(static fn (CarbonImmutable $bound): string => $bound->toDateString(), $bounds);
    }

    /** @return list<string>|null */
    private function recordIds(FilterField $field, mixed $value, User $user): ?array
    {
        $ids = array_map(
            fn (string $id): string => $field->kind === FilterFieldKind::Member && $id === self::ME ? (string) $user->getKey() : $id,
            is_array($value) ? $value : [],
        );
        $ids = array_values(array_unique(array_filter($ids, Str::isUlid(...))));

        return $ids === [] ? null : $ids;
    }

    private function isIntegral(FilterField $field): bool
    {
        return $field->type instanceof CustomAttributeType
            && (CustomAttributeFilterSchema::operatorsForType($field->type->value)['$eq']['type'] ?? null) === 'integer';
    }

    private function text(mixed $value): ?string
    {
        $text = is_string($value) ? trim($value) : '';

        return $text === '' ? null : $text;
    }

    /** @return string|list<string>|null */
    private function multiText(FilterCondition $condition, FilterField $field, mixed $value): string|array|null
    {
        $text = $this->text($value);

        if ($text === null) {
            return null;
        }

        if (! $condition->takesList($field->kind)) {
            return $text;
        }

        return $field->type === CustomAttributeType::PHONE && ! $this->isDialable($field, $text) ? null : [$text];
    }

    private function isDialable(FilterField $field, string $text): bool
    {
        return $field->definition instanceof CustomAttribute && CanonicalValue::isPhone($field->definition, $text);
    }

    private function number(mixed $value, bool $integral, ?int $min, ?int $max): int|float|null
    {
        $number = is_string($value) ? trim($value) : $value;

        if (! is_int($number) && ! is_float($number) && (! is_string($number) || ! is_numeric($number))) {
            return null;
        }

        $number += 0;

        if (is_float($number) && is_finite($number) && floor($number) === $number && abs($number) < PHP_INT_MAX) {
            $number = (int) $number;
        }

        $valid = is_int($number) ? true : (! $integral && is_finite($number));

        return $valid && ($min === null || $number >= $min) && ($max === null || $number <= $max) ? $number : null;
    }
}
