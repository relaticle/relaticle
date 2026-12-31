<?php

declare(strict_types=1);

namespace App\Web\Attributes\ViewModels;

use App\Attributes\ActiveWorkspace;
use App\Domain\Attributes\Queries\AttributesQuery;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Http\Request;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\EntityConfigurationData;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Facades\Entities;

final readonly class AttributesViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[ActiveWorkspace] private Workspace $workspace,
        private SettingsMenu $menu,
        private AttributesQuery $attributes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $current = $this->current($context->request);

        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'current' => $current->value,
            'recordTypes' => $this->recordTypes(...),
            'attributes' => fn (): array => $this->attributes->for($this->workspace, $current)->map($this->row(...))->all(),
            'opened' => $this->opened($context->request),
            'strings' => $this->words(...),
        ];
    }

    private function current(Request $request): CrmEntity
    {
        $asked = $request->query('currentEntityType');
        $managed = Entities::globallyManaged()->sortedByPriority()->map(static fn (EntityConfigurationData $entity): string => $entity->getAlias())->all();

        return CrmEntity::from(is_string($asked) && in_array($asked, $managed, true) ? $asked : $managed[0]);
    }

    /**
     * The settings item in the menu of a table column leads here with the attribute to edit.
     */
    private function opened(Request $request): ?string
    {
        $id = $request->query('action') === 'editField' ? $request->input('actionArguments.fieldId') : null;

        return is_string($id) ? $id : null;
    }

    /**
     * @return list<array{value: string, label: string, icon: string, count: int}>
     */
    private function recordTypes(): array
    {
        $counts = $this->attributes->counts($this->workspace);

        return array_values(Entities::globallyManaged()->sortedByPriority()->toBase()->map(static fn (EntityConfigurationData $entity): array => [
            'value' => $entity->getAlias(),
            'label' => $entity->getLabelPlural(),
            'icon' => IconPath::for($entity->getIcon()),
            'count' => $counts[$entity->getAlias()] ?? 0,
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function row(CustomAttribute $attribute): array
    {
        $type = CustomAttributesType::getFieldType($attribute->type);

        return [
            'id' => $attribute->id,
            'code' => $attribute->code,
            'name' => $attribute->name,
            'type' => $type?->label,
            'icon' => $type === null ? null : IconPath::for($type->icon),
            'isActive' => $attribute->active,
            'isUnique' => $attribute->settings->unique_per_entity_type,
            'isSystem' => $attribute->isSystemDefined(),
            'isLocked' => CustomAttributes::locked($attribute),
            'badges' => CustomAttributes::badges($attribute),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function words(): array
    {
        $words = Words::of('custom-attributes::custom-attributes');

        return [
            'title' => $words['heading']['title'],
            'common' => $words['common'],
            'actions' => $words['field']['actions'],
            'name' => $words['field']['form']['name'],
            'type' => $words['field']['form']['type'],
            'add' => $words['field']['form']['add_field'],
            'search' => ['label' => $words['field']['form']['search_label'], 'placeholder' => $words['field']['form']['search_placeholder']],
            'empty' => ['none' => $words['empty_states']['fields_no_sections'], 'found' => $words['empty_states']['search_no_results']],
            'copied' => $words['value_menu']['copied'],
            'ui' => [
                'actions' => __('filament-actions::group.trigger.label'),
                'edit' => __('filament-actions::edit.single.label'),
                'delete' => __('filament-actions::delete.single.label'),
            ],
        ];
    }
}
