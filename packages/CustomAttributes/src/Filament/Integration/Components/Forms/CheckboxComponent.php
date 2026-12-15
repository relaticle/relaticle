<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\Checkbox;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class CheckboxComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): Checkbox
    {
        return Checkbox::make($customAttribute->getFieldName())->inline(false);
    }
}
