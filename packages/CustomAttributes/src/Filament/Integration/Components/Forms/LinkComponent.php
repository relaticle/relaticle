<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldManager;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\MultiValueInput\MultiValueInputComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class LinkComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): MultiValueInputComponent
    {
        $allowMultiple = $customField->settings->allow_multiple ?? false;
        $maxValues = $allowMultiple
            ? ($customField->settings->max_values ?? 10)
            : 1;

        $fieldType = resolve(FieldManager::class)->getFieldTypeInstance($customField->type);

        return MultiValueInputComponent::make($customField->getFieldName())
            ->url()
            ->allowMultiple($allowMultiple)
            ->maxValues($maxValues)
            ->addLabel(__('custom-fields::custom-fields.link.add_link_placeholder'))
            ->placeholder(__('custom-fields::custom-fields.link.add_link_placeholder'))
            ->nestedRecursiveRules(['max:2048', 'regex:/^(https?:\/\/)?([a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?\.)+[a-zA-Z]{2,}(\/.*)?$/'])
            ->rules(['array', 'max:'.$maxValues])
            ->dehydrateStateUsing(fn (mixed $state): array => collect($state)
                ->map(fn (mixed $v): string => $fieldType instanceof BaseFieldType
                    ? $fieldType->normalize(trim((string) $v), $customField)
                    : trim((string) $v))
                ->filter(fn (string $v): bool => filled($v))
                ->values()
                ->all());
    }
}
