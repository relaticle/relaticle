<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput\RecordSelectInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms\ConfiguresRecordSelects;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class RecordSelectComponent extends AbstractFormComponent
{
    use ConfiguresRecordSelects;

    public function create(CustomAttribute $customAttribute): RecordSelectInputComponent
    {
        return $this->configureRecordSelect(
            RecordSelectInputComponent::make($customAttribute->getFieldName()),
            $customAttribute,
        );
    }
}
