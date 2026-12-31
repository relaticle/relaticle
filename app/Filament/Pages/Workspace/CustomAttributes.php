<?php

declare(strict_types=1);

namespace App\Filament\Pages\Workspace;

use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Web\Attributes\Controllers\AttributeController;
use Filament\Panel;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\Entities;
use Relaticle\CustomAttributes\Filament\Management\Pages\CustomAttributesManagementPage;

/**
 * The packaged custom attributes screen, rendered as a workspace settings tab.
 *
 * Registered through `CustomAttributesPlugin::managementPage()` so it replaces the
 * packaged page rather than sitting beside it. There is one route to this
 * screen, not two.
 */
final class CustomAttributes extends CustomAttributesManagementPage
{
    use HasWorkspaceSettingsNavigation;

    public const string NAVIGATION_ICON = 'lucide-box';

    protected static string|array $routeMiddleware = 'react.pages:'.AttributeController::class;

    public static function getSlug(?Panel $panel = null): string
    {
        return 'workspace/custom-attributes';
    }

    /** @return Collection<string, string> */
    #[Computed]
    public function entityTypes(): Collection
    {
        return Entities::globallyManaged()
            ->sortedByPriority()
            ->mapWithKeys(fn (EntityConfigurationData $entity): array => [
                $entity->getAlias() => $this->pluralLabel($entity),
            ]);
    }

    #[Computed]
    public function currentEntityLabel(): string
    {
        $entity = Entities::getEntity((string) $this->currentEntityType);

        return $entity instanceof EntityConfigurationData ? $this->pluralLabel($entity) : (string) $this->currentEntityType;
    }

    public function getTitle(): string
    {
        return __('custom-attributes::custom-attributes.heading.title');
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    private function pluralLabel(EntityConfigurationData $entity): string
    {
        $resource = $entity->getResourceClass();

        return $resource !== null ? $resource::getNavigationLabel() : $entity->getLabelPlural();
    }
}
