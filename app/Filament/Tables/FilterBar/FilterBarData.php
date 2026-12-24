<?php

declare(strict_types=1);

namespace App\Filament\Tables\FilterBar;

use App\Enums\FilterCondition;
use App\Enums\FilterFieldKind;
use App\Enums\PeriodUnit;
use App\Models\User;
use App\Queries\Filters\StaleDaysFilter;
use App\Support\IconPath;
use RuntimeException;

final readonly class FilterBarData
{
    /**
     * @param  array<string, FilterField>  $catalog
     * @return list<array{key: string, label: string, icon: string, kind: string, limit: ?int, options: list<array{id: string, label: string, color: ?string, image?: ?string, icon?: ?string, circular?: bool}>, conditions: list<array{value: string, label: string, takesValue: bool, shape: string}>}>
     */
    public static function fields(array $catalog, User $user, bool $fixedDates = false): array
    {
        return array_values(array_map(static fn (FilterField $field): array => [
            'key' => $field->key,
            'label' => $field->label,
            'icon' => self::iconPath($field->icon),
            'kind' => $field->kind->value,
            'limit' => $field->kind === FilterFieldKind::Inactivity ? StaleDaysFilter::MAX_DAYS : null,
            'options' => $field->offeredOptions($user),
            'conditions' => array_map(static fn (FilterCondition $condition): array => [
                'value' => $condition->value,
                'label' => $condition->label(),
                'takesValue' => $condition->takesValue(),
                'shape' => $condition->valueShape($field->kind),
            ], array_values(array_filter($field->conditions(), static fn (FilterCondition $condition): bool => ! $fixedDates || ! $condition->isPeriod()))),
        ], $catalog));
    }

    /**
     * @param  list<array<string, mixed>>  $rules
     * @param  array<string, FilterField>  $catalog
     * @return list<array<string, mixed>>
     */
    public static function rules(array $rules, array $catalog, User $user): array
    {
        return array_map(static fn (array $rule, array $described): array => [...$rule, ...$described], $rules, FilterRuleDisplay::describe($rules, $catalog, $user));
    }

    /** @return list<array{value: string, label: string, singular: string, thisPeriod: string, max: int}> */
    public static function periodUnits(): array
    {
        return array_map(static fn (PeriodUnit $unit): array => [
            'value' => $unit->value,
            'label' => __("filament/panel.tables.filters.units.{$unit->value}"),
            'singular' => __("filament/panel.tables.filters.this_unit.{$unit->value}"),
            'thisPeriod' => __("filament/panel.tables.filters.this_period.{$unit->value}"),
            'max' => $unit->maxAmount(),
        ], PeriodUnit::cases());
    }

    public static function iconPath(string $icon): string
    {
        try {
            return IconPath::for($icon);
        } catch (RuntimeException) {
            return IconPath::for(FilterFieldCatalog::columnIcon('name'));
        }
    }
}
