<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Management\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Override;
use Relaticle\CustomAttributes\CustomAttributes as CustomAttributesModel;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Enums\CustomAttributesFeature;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\FeatureSystem\FeatureManager;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\Utils;

class CustomAttributesManagementPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'lucide-file-text';

    protected string $view = 'custom-attributes::filament.pages.custom-attributes-management';

    protected static ?int $navigationSort = 10;

    #[Url(history: true, keep: true)]
    public ?string $currentEntityType = null;

    public bool $searchingFields = false;

    public function mount(): void
    {
        $this->setCurrentEntityType($this->currentEntityType);
    }

    #[Computed]
    public function currentEntityLabel(): string
    {
        if (in_array($this->currentEntityType, [null, '', '0'], true)) {
            return '';
        }

        $entity = Entities::getEntity($this->currentEntityType);

        return $entity?->getLabelPlural() ?? $this->currentEntityType;
    }

    #[Computed]
    public function entityTypes(): Collection
    {
        return Entities::globallyManaged()
            ->sortedByPriority()
            ->mapWithKeys(fn (EntityConfigurationData $entity): array => [
                $entity->getAlias() => $entity->getLabelPlural(),
            ]);
    }

    /**
     * Get field counts per entity type for display in tabs
     *
     * @return array<string, int>
     */
    #[Computed]
    public function entityFieldCounts(): array
    {
        $multiTenant = FeatureManager::isEnabled(CustomAttributesFeature::SYSTEM_MULTI_TENANCY);
        $tenantId = TenantContextService::getCurrentTenantId();

        if ($multiTenant && $tenantId === null) {
            return [];
        }

        return CustomAttributesModel::newCustomAttributeModel()->newQueryWithoutScopes()
            ->when($multiTenant, fn (Builder $q): Builder => $q->where(config('custom-attributes.database.column_names.tenant_foreign_key'), $tenantId))
            ->selectRaw('entity_type, COUNT(*) as count')
            ->groupBy('entity_type')
            ->pluck('count', 'entity_type')
            ->toArray();
    }

    public function setCurrentEntityType(?string $entityType): void
    {
        $this->currentEntityType = $entityType !== null && $this->entityTypes->has($entityType)
            ? $entityType
            : $this->entityTypes->keys()->first();
        $this->searchingFields = false;
    }

    #[On('fields-search-updated')]
    public function markFieldsSearched(bool $searching): void
    {
        $this->searchingFields = $searching;
    }

    #[On('fields-changed')]
    public function refreshEntityFieldCounts(): void
    {
        unset($this->entityFieldCounts);
    }

    public function updatedCurrentEntityType(?string $entityType): void
    {
        $this->setCurrentEntityType($entityType);
    }

    #[Override]
    public static function getCluster(): ?string
    {
        return Utils::getResourceCluster() ?? static::$cluster;
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    #[Override]
    public static function getNavigationGroup(): ?string
    {
        return Utils::isResourceNavigationGroupEnabled()
            ? __('custom-attributes::custom-attributes.nav.group')
            : '';
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('custom-attributes::custom-attributes.nav.label');
    }

    #[Override]
    public static function getNavigationIcon(): string
    {
        return __('custom-attributes::custom-attributes.nav.icon');
    }

    #[Override]
    public function getHeading(): string
    {
        return __('custom-attributes::custom-attributes.heading.title');
    }

    #[Override]
    public function getSubheading(): ?string
    {
        return __('custom-attributes::custom-attributes.heading.description');
    }

    #[Override]
    public static function getNavigationSort(): ?int
    {
        return Utils::getResourceNavigationSort();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return Utils::getResourceSlug();
    }

    public static function canAccess(): bool
    {
        return CustomAttributesPlugin::get()->isAuthorized();
    }
}
