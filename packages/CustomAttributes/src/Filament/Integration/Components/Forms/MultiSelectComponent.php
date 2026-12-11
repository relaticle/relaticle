<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\Select;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\ConfiguresColorOptions;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class MultiSelectComponent extends AbstractFormComponent
{
    use ConfiguresColorOptions;

    public function create(CustomAttribute $customAttribute): Select
    {
        $options = $this->getCustomAttributeOptions($customAttribute);

        $field = Select::make($customAttribute->getFieldName())
            ->multiple()
            ->searchable($this->shouldBeSearchable($options))
            ->placeholder(__('custom-attributes::custom-attributes.option.placeholder'))
            ->searchPrompt(__('custom-attributes::custom-attributes.option.search_placeholder'))
            ->options($options);

        if ($this->hasColorOptionsEnabled($customAttribute)) {
            $coloredOptions = $this->getSelectColoredOptions($customAttribute);

            $field
                ->native(false)
                ->allowHtml()
                ->options($coloredOptions);
        }

        return $field;
    }
}
