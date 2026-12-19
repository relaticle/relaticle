<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\DatePicker;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class DateComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): DatePicker
    {
        $configuredFormat = CustomAttributes::dateDisplayFormat();

        return DatePicker::make($customAttribute->getFieldName())
            ->native(false)
            ->format('Y-m-d')
            ->displayFormat($configuredFormat ?? 'Y-m-d')
            ->placeholder($configuredFormat ? now()->format($configuredFormat) : 'YYYY-MM-DD');
    }
}
