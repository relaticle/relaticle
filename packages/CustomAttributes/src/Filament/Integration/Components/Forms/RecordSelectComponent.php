<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput\RecordSelectInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\ConfiguresRecordSelects;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class RecordSelectComponent extends AbstractFormComponent
{
    use ConfiguresRecordSelects;

    public function create(CustomField $customField): RecordSelectInputComponent
    {
        return $this->configureRecordSelect(
            RecordSelectInputComponent::make($customField->getFieldName()),
            $customField,
        );
    }
}
