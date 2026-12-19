<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\MultiValueInput\MultiValueInputComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class EmailComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): MultiValueInputComponent
    {
        $allowMultiple = $customAttribute->settings->allow_multiple ?? false;
        $maxValues = $allowMultiple
            ? ($customAttribute->settings->max_values ?? 10)
            : 1;

        return MultiValueInputComponent::make($customAttribute->getFieldName())
            ->email()
            ->allowMultiple($allowMultiple)
            ->maxValues($maxValues)
            ->addLabel(__('custom-attributes::custom-attributes.email.add_email_placeholder'))
            ->placeholder(__('custom-attributes::custom-attributes.email.add_email_placeholder'))
            ->nestedRecursiveRules(['email', 'max:254', 'distinct'])
            ->rules(['array', 'max:'.$maxValues]);
    }
}
