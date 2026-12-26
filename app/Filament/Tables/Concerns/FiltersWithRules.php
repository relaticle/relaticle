<?php

declare(strict_types=1);

namespace App\Filament\Tables\Concerns;

use App\Enums\CrmEntity;
use App\Filament\Tables\FilterBar\ConditionsFilter;
use App\Filament\Tables\FilterBar\FilterBarData;
use App\Filament\Tables\FilterBar\FilterField;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Filament\Tables\FilterBar\FilterRules;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Components\Attributes\Unexposed;
use Livewire\Attributes\Renderless;

trait FiltersWithRules
{
    private mixed $healedInput = null;

    /** @var array{match: string, rules: list<array<string, mixed>>}|null */
    private ?array $healedOutput = null;

    abstract protected function filterBarEntity(): CrmEntity;

    abstract protected function filterBarViewKey(): ?string;

    /**
     * @param  array<string, FilterField>  $catalog
     * @return array{sorts: list<array{column: string, direction: string, label: string}>, sortable: list<array{key: string, label: string, icon: string}>, groups: list<array{id: string, label: string, icon: ?string}>, grouping: ?array{id: string, direction: string, label: string}}
     */
    abstract protected function filterBarOrdering(array $catalog): array;

    /**
     * @return array<string, string>
     */
    protected function filterBarColumnLabels(): array
    {
        return [];
    }

    /**
     * @return array<string, FilterField>
     */
    public function filterFieldCatalog(): array
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            ? FilterFieldCatalog::for($this->filterBarEntity(), $user, $this->filterBarColumnLabels())
            : [];
    }

    /**
     * @return list<array{id: string, label: string, image: ?string, icon: ?string, circular: bool}>
     */
    #[Renderless]
    public function searchFilterOptions(string $field, string $search = ''): array
    {
        $user = Filament::auth()->user();
        $definition = $this->filterFieldCatalog()[$field] ?? null;

        if (! $user instanceof User || ! $definition instanceof FilterField) {
            return [];
        }

        return $definition->searchedOptions($user, $search);
    }

    /**
     * @return array{view: ?string, viewerId: ?string, fields: list<array{key: string, label: string, icon: string, kind: string, limit: ?int, options: list<array{id: string, label: string, color: ?string, image?: ?string, icon?: ?string, circular?: bool}>, conditions: list<array{value: string, label: string, takesValue: bool, shape: string}>}>, rules: list<array<string, mixed>>, deleted: ?string, deletable: bool, sorts: list<array{column: string, direction: string, label: string}>, sortable: list<array{key: string, label: string, icon: string}>, groups: list<array{id: string, label: string, icon: ?string}>, grouping: ?array{id: string, direction: string, label: string}, periodUnits: list<array{value: string, label: string, singular: string, thisPeriod: string, max: int}>}
     */
    #[Unexposed]
    public function getFilterBarData(): array
    {
        $user = Filament::auth()->user();
        $catalog = $this->filterFieldCatalog();

        if (! $user instanceof User || $catalog === []) {
            return ['view' => null, 'viewerId' => null, 'fields' => [], 'rules' => [], 'deleted' => null, 'deletable' => false, ...$this->filterBarOrdering($catalog), 'periodUnits' => []];
        }

        $state = $this->canonicalTableFilters($this->tableFilters);
        $rules = $state['conditions']['rules'];

        return [
            'view' => $this->filterBarViewKey(),
            'viewerId' => (string) $user->getKey(),
            'fields' => FilterBarData::fields($catalog, $user),
            'rules' => FilterBarData::rules($rules, $catalog, $user),
            'deleted' => FilterRules::deletedMode($state['trashed']['value']),
            'deletable' => $this->filtersDeletedRecords(),
            ...$this->filterBarOrdering($catalog),
            'periodUnits' => FilterBarData::periodUnits(),
        ];
    }

    /**
     * @param  array<string, FilterField>  $catalog
     * @param  list<string>  $names
     */
    protected function orderingIcon(array $catalog, array $names): ?string
    {
        foreach ($catalog as $field) {
            if (in_array($field->key, $names, true) || in_array(FilterFieldCatalog::columnFor($field->key), $names, true)) {
                return FilterBarData::iconPath($field->icon);
            }
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    protected function normalizeTableFilterValuesFromQueryString(array &$data): void
    {
        // Filament turns the words true, false and null into values, and a rule's text can be any of them.
    }

    #[Unexposed]
    public function updatedTableFilters(): void
    {
        $this->tableFilters = $this->canonicalTableFilters($this->tableFilters);

        parent::updatedTableFilters();
    }

    public function setFilterRules(mixed $rules = []): void
    {
        $rules = is_array($rules) ? $rules : [];

        $this->tableFilters = [
            ...$this->canonicalTableFilters($this->tableFilters),
            ConditionsFilter::NAME => ['match' => 'all', 'rules' => array_values($rules)],
        ];

        $this->updatedTableFilters();
    }

    public function setDeletedRecordsFilter(mixed $mode = null): void
    {
        if (! $this->filtersDeletedRecords()) {
            return;
        }

        $mode = is_string($mode) ? $mode : null;

        $this->tableFilters = [
            ...$this->canonicalTableFilters($this->tableFilters),
            'trashed' => ['value' => FilterRules::deletedValue($mode)],
        ];

        $this->updatedTableFilters();
    }

    public function clearFilterBar(): void
    {
        $this->tableFilters = null;

        $this->updatedTableFilters();
    }

    #[Unexposed]
    public function hasFilterBarState(): bool
    {
        $state = $this->canonicalTableFilters($this->tableFilters);

        return $state['conditions']['rules'] !== [] || filled($state['trashed']['value']);
    }

    /**
     * @return array{conditions: array{match: string, rules: list<array<string, mixed>>}, trashed: array{value: mixed}}
     */
    protected function canonicalTableFilters(mixed $filters): array
    {
        $legacy = FilterRules::fromLegacy(is_array($filters) ? $filters : [], $this->filterFieldCatalog());

        $state = [...$legacy, ConditionsFilter::NAME => $this->healedFilterRules($legacy['conditions'])];

        return $this->filtersDeletedRecords() ? $state : [...$state, 'trashed' => ['value' => null]];
    }

    /**
     * @return array<string, mixed>
     */
    protected function boardFilters(mixed $filters): array
    {
        return [...$this->canonicalTableFilters($filters), 'trashed' => ['value' => null]];
    }

    private function filtersDeletedRecords(): bool
    {
        // Livewire mounts before the table is built, and the list's mount needs the URL's value kept.
        return ! isset($this->table) || ($this->getTable()->getFilter('trashed')?->isVisible() ?? false);
    }

    /**
     * @return array{match: string, rules: list<array<string, mixed>>}
     */
    protected function healedFilterRules(mixed $conditions): array
    {
        if ($this->healedOutput !== null && ($conditions === $this->healedInput || $conditions === $this->healedOutput)) {
            return $this->healedOutput;
        }

        $user = Filament::auth()->user();
        $healed = $user instanceof User
            ? FilterRules::heal($conditions, $this->filterFieldCatalog(), $user)
            : ['match' => 'all', 'rules' => []];

        $this->healedInput = $conditions;

        return $this->healedOutput = $healed;
    }
}
