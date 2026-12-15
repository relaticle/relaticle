<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\ColorPicker;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class ColorPickerComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): ColorPicker
    {
        return ColorPicker::make($customAttribute->getFieldName());
    }
}
