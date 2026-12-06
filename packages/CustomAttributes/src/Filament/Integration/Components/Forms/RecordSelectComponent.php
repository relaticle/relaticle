<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput\RecordSelectInputComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class RecordSelectComponent extends AbstractFormComponent
{
    private const int MAX_MULTIPLE_RECORDS = 100;

    public function create(CustomField $customField): RecordSelectInputComponent
    {
        $allowMultiple = $customField->settings->allow_multiple ?? false;
        $maxValues = $allowMultiple ? self::MAX_MULTIPLE_RECORDS : 1;

        return RecordSelectInputComponent::make($customField->getFieldName())
            ->lookupType($customField->lookup_type)
            ->allowMultiple($allowMultiple)
            ->maxValues($maxValues)
            ->placeholder(__('custom-fields::custom-fields.record.search_placeholder'))
            ->addLabel(__('custom-fields::custom-fields.record.add_record_placeholder'))
            ->rules(['array', 'max:'.$maxValues]);
    }
}
