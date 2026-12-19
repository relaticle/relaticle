<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Components\Forms;

use Filament\Forms\Components\RichEditor;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractFormComponent;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class RichEditorComponent extends AbstractFormComponent
{
    public function create(CustomAttribute $customAttribute): RichEditor
    {
        return RichEditor::make($customAttribute->getFieldName());
    }
}
