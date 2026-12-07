<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\DateTimePicker;
use Relaticle\CustomAttributes\CustomFields;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class DateTimeComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): DateTimePicker
    {
        $configuredFormat = CustomFields::dateTimeDisplayFormat();

        return DateTimePicker::make($customField->getFieldName())
            ->native(false)
            ->format('Y-m-d H:i:s')
            ->displayFormat($configuredFormat ?? 'Y-m-d H:i:s')
            ->placeholder($configuredFormat ? now()->format($configuredFormat) : 'YYYY-MM-DD HH:MM:SS');
    }
}
