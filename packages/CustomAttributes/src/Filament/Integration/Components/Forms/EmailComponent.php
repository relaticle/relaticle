<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\MultiValueInput\MultiValueInputComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class EmailComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): MultiValueInputComponent
    {
        $allowMultiple = $customField->settings->allow_multiple ?? false;
        $maxValues = $allowMultiple
            ? ($customField->settings->max_values ?? 10)
            : 1;

        return MultiValueInputComponent::make($customField->getFieldName())
            ->email()
            ->allowMultiple($allowMultiple)
            ->maxValues($maxValues)
            ->addLabel(__('custom-fields::custom-fields.email.add_email_placeholder'))
            ->placeholder(__('custom-fields::custom-fields.email.add_email_placeholder'))
            ->nestedRecursiveRules(['email', 'max:254', 'distinct'])
            ->rules(['array', 'max:'.$maxValues]);
    }
}
