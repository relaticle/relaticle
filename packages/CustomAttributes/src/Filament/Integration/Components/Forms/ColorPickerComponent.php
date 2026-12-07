<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\ColorPicker;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class ColorPickerComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): ColorPicker
    {
        return ColorPicker::make($customField->getFieldName());
    }
}
