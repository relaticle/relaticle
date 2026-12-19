<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\TextInput;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class TextInputComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): TextInput
    {
        return TextInput::make($customAttribute->getFieldName())
            ->maxLength(255)
            ->placeholder(null);
    }
}
