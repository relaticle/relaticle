<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\ToggleButtons;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class ToggleButtonsComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): ToggleButtons
    {
        // ToggleButtons only use field options, no lookup support
        return ToggleButtons::make($customAttribute->getFieldName())
            ->inline(false)
            ->options($customAttribute->options->pluck('name', 'id')->all());
    }
}
