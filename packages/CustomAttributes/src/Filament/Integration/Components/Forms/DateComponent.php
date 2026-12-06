<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\DatePicker;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class DateComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): DatePicker
    {
        $configuredFormat = CustomFields::dateDisplayFormat();

        return DatePicker::make($customField->getFieldName())
            ->native(false)
            ->format('Y-m-d')
            ->displayFormat($configuredFormat ?? 'Y-m-d')
            ->placeholder($configuredFormat ? now()->format($configuredFormat) : 'YYYY-MM-DD');
    }
}
