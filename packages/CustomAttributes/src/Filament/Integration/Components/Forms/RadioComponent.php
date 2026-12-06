<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\Radio;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class RadioComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): Radio
    {
        return Radio::make($customField->getFieldName())
            ->inline(false)
            ->options($this->getCustomFieldOptions($customField));
    }
}
