<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Management\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Override;
use Relaticle\CustomAttributes\CustomFields as CustomFieldsModel;
use Relaticle\CustomAttributes\CustomFieldsPlugin;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\CustomAttributes\Support\Utils;

class CustomFieldsManagementPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-m-document-text';

    protected string $view = 'custom-fields::filament.pages.custom-fields-management';

    protected static ?int $navigationSort = 10;

    #[Url(history: true, keep: true)]
    public ?string $currentEntityType = null;

    public function mount(): void
    {
        if (blank($this->currentEntityType)) {
            $firstEntity = Entities::globallyManaged()->sortedByPriority()->first();
            $this->setCurrentEntityType($firstEntity?->getAlias() ?? '');
        }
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
    public function currentEntityIcon(): string
    {
        if (in_array($this->currentEntityType, [null, '', '0'], true)) {
            return 'heroicon-o-document';
        }

        $entity = Entities::getEntity($this->currentEntityType);

        return $entity?->getIcon() ?? 'heroicon-o-document';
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
        $model = CustomFieldsModel::newCustomFieldModel();
        $tenantColumn = config('custom-fields.database.column_names.tenant_foreign_key');
        $tenantId = TenantContextService::getCurrentTenantId();

        return $model->newQueryWithoutScopes()
            ->when($tenantId, fn (Builder $q): Builder => $q->where($tenantColumn, $tenantId))
            ->selectRaw('entity_type, COUNT(*) as count')
            ->groupBy('entity_type')
            ->pluck('count', 'entity_type')
            ->toArray();
    }

    public function setCurrentEntityType(?string $entityType): void
    {
        $this->currentEntityType = $entityType;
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
            ? __('custom-fields::custom-fields.nav.group')
            : '';
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('custom-fields::custom-fields.nav.label');
    }

    #[Override]
    public static function getNavigationIcon(): string
    {
        return __('custom-fields::custom-fields.nav.icon');
    }

    #[Override]
    public function getHeading(): string
    {
        return __('custom-fields::custom-fields.heading.title');
    }

    #[Override]
    public function getSubheading(): ?string
    {
        return __('custom-fields::custom-fields.heading.description');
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
        return CustomFieldsPlugin::get()->isAuthorized();
    }
}
