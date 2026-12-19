<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\DateTimePicker;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class DateTimeComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): DateTimePicker
    {
        $configuredFormat = CustomAttributes::dateTimeDisplayFormat();

        return DateTimePicker::make($customAttribute->getFieldName())
            ->native(false)
            ->format('Y-m-d H:i:s')
            ->displayFormat($configuredFormat ?? 'Y-m-d H:i:s')
            ->placeholder($configuredFormat ? now()->format($configuredFormat) : 'YYYY-MM-DD HH:MM:SS');
    }
}
