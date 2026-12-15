<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\CheckboxList;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class CheckboxListComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): CheckboxList
    {
        return CheckboxList::make($customAttribute->getFieldName())
            ->options($this->getCustomAttributeOptions($customAttribute));
    }
}
