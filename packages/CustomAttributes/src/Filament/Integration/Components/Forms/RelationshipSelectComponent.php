<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipPicker\RelationshipPickerComponent;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\ConfiguresRecordSelects;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class RelationshipSelectComponent extends AbstractFormComponent
{
    use ConfiguresRecordSelects;

    public function create(CustomField $customField): RelationshipPickerComponent
    {
        return $this->configureRecordSelect(
            RelationshipPickerComponent::make($customField->getFieldName()),
            $customField,
        );
    }
}
