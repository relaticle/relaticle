<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\CheckboxList;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class CheckboxListComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): CheckboxList
    {
        return CheckboxList::make($customField->getFieldName())
            ->options($this->getCustomFieldOptions($customField));
    }
}
