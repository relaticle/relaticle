<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire\Concerns;

use App\Enums\CrmEntity;
use App\Filament\Tables\FilterBar\FilterBarData;
use App\Filament\Tables\FilterBar\FilterField;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Filament\Tables\FilterBar\FilterRuleCompiler;
use App\Filament\Tables\FilterBar\FilterRules;
use App\Filament\Tables\FilterBar\FilterTreeReader;
use Filament\Support\Components\Attributes\Unexposed;
use Livewire\Attributes\Renderless;

trait FiltersTrigger
{
    public function setFilterRules(mixed $rules = []): void
    {
        abort_unless($this->settings->trigger !== null, 422);
        $user = $this->user();
        $catalog = $this->triggerFields();
        $kept = FilterRules::heal(['rules' => $rules], $catalog, $user)['rules'];
        $this->settings->trigger = $this->rule([...$this->settings->trigger, 'filter' => (new FilterRuleCompiler)->compile($kept, $catalog, $user, $user->effectiveTimezone())]);
        $this->touch();
    }

    /** @return list<array{id: string, label: string, image: ?string, icon: ?string, circular: bool}> */
    #[Renderless]
    public function searchFilterOptions(string $field, string $search = ''): array
    {
        $definition = $this->triggerFields()[$field] ?? null;

        return $definition instanceof FilterField ? $definition->searchedOptions($this->user(), $search) : [];
    }

    /** @return array<string, mixed> */
    #[Unexposed]
    public function getFilterBarData(): array
    {
        $user = $this->user();
        $catalog = $this->triggerFields();

        return [
            'view' => $this->settings->trigger['entity'] ?? null, 'viewerId' => $user->id, 'fixedDates' => true,
            'fields' => FilterBarData::fields($catalog, $user, fixedDates: true),
            'rules' => FilterBarData::rules($this->triggerRules() ?? [], $catalog, $user),
            'deleted' => null, 'deletable' => false, 'sorts' => [], 'sortable' => [], 'groups' => [], 'grouping' => null, 'periodUnits' => [],
        ];
    }

    /** @return list<array<string, mixed>>|null */
    protected function triggerRules(): ?array
    {
        return FilterTreeReader::read($this->settings->trigger['filter'] ?? [], $this->triggerFields(), $this->user(), $this->user()->effectiveTimezone());
    }

    /** @return array<string, FilterField> */
    private function triggerFields(): array
    {
        $entity = CrmEntity::tryFrom((string) ($this->settings->trigger['entity'] ?? ''));

        return $entity instanceof CrmEntity ? FilterFieldCatalog::for($entity, $this->user()) : [];
    }
}
