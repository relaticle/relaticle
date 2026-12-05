<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\Textarea;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class TextareaFormComponent extends AbstractFormComponent
{
    public function create(CustomField $customField): Textarea
    {
        return Textarea::make($customField->getFieldName())
            ->rows(3)
            ->maxLength(50000)
            ->placeholder(null);
    }
}
