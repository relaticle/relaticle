<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\ToggleButtons;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class ToggleButtonsComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): ToggleButtons
    {
        // ToggleButtons only use field options, no lookup support
        return ToggleButtons::make($customField->getFieldName())
            ->inline(false)
            ->options($customField->options->pluck('name', 'id')->all());
    }
}
