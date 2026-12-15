<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\Radio;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class RadioComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): Radio
    {
        return Radio::make($customAttribute->getFieldName())
            ->inline(false)
            ->options($this->getCustomAttributeOptions($customAttribute));
    }
}
