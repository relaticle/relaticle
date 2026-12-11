<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\TagsInput;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class TagsInputComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): TagsInput
    {
        $suggestions = $this->getCustomAttributeOptions($customAttribute);

        return TagsInput::make($customAttribute->getFieldName())
            ->suggestions($suggestions);
    }
}
