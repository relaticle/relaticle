<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\TextInput;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class NumberComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): TextInput
    {
        return TextInput::make($customAttribute->getFieldName())
            ->numeric()
            ->placeholder(null);
    }
}
