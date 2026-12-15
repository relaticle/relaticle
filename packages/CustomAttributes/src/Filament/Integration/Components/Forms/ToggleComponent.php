<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\Toggle;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class ToggleComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): Toggle
    {
        return Toggle::make($customAttribute->getFieldName())
            ->inline(false);
    }
}
