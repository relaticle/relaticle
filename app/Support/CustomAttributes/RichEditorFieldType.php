<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Models\CustomAttribute as AppCustomAttribute;
use App\Support\RichEditor\ChecklistPlugin;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\Definitions\RichEditorFieldType as PackageRichEditorFieldType;
use Relaticle\CustomAttributes\FieldTypeSystem\FieldSchema;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class RichEditorFieldType extends BaseFieldType
{
    public function configure(): FieldSchema
    {
        return (new PackageRichEditorFieldType)->configure();
    }

    public function normalize(string $value, CustomAttribute $customAttribute): string
    {
        return RichContentRenderer::make($value)
            ->plugins($customAttribute instanceof AppCustomAttribute && $customAttribute->holdsChecklists() ? [ChecklistPlugin::make()] : [])
            ->getEditor()
            ->getHTML();
    }
}
