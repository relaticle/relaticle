<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldManager;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\MultiValueInput\MultiValueInputComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class LinkComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): MultiValueInputComponent
    {
        $allowMultiple = $customAttribute->settings->allow_multiple ?? false;
        $maxValues = $allowMultiple
            ? ($customAttribute->settings->max_values ?? 10)
            : 1;

        $fieldType = resolve(FieldManager::class)->getFieldTypeInstance($customAttribute->type);

        return MultiValueInputComponent::make($customAttribute->getFieldName())
            ->url()
            ->allowMultiple($allowMultiple)
            ->maxValues($maxValues)
            ->addLabel(__('custom-attributes::custom-attributes.link.add_link_placeholder'))
            ->placeholder(__('custom-attributes::custom-attributes.link.add_link_placeholder'))
            ->nestedRecursiveRules(['max:2048', 'regex:/^(https?:\/\/)?([a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?\.)+[a-zA-Z]{2,}(\/.*)?$/'])
            ->rules(['array', 'max:'.$maxValues])
            ->dehydrateStateUsing(fn (mixed $state): array => collect($state)
                ->map(fn (mixed $v): string => $fieldType instanceof BaseFieldType
                    ? $fieldType->normalize(trim((string) $v), $customAttribute)
                    : trim((string) $v))
                ->filter(fn (string $v): bool => filled($v))
                ->values()
                ->all());
    }
}
