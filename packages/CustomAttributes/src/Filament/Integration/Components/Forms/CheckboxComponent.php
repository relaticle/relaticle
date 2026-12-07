<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\Checkbox;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class CheckboxComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): Checkbox
    {
        return Checkbox::make($customField->getFieldName())->inline(false);
    }
}
