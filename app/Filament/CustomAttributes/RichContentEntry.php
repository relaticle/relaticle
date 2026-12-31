<?php

declare(strict_types=1);

namespace App\Filament\CustomAttributes;

use App\Support\Media\RichContentAttachments;
use Filament\Infolists\Components\TextEntry;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Filament\Integration\Base\AbstractInfolistEntry;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final class RichContentEntry extends AbstractInfolistEntry
{
    public function make(CustomAttribute $customAttribute, ?Model $record = null): TextEntry
    {
        return TextEntry::make($customAttribute->getFieldName())
            ->html()
            ->label($customAttribute->name)
            ->state(fn (HasCustomAttributes&Model $record): ?string => $this->render($record, $customAttribute));
    }

    private function render(HasCustomAttributes&Model $record, CustomAttribute $customAttribute): ?string
    {
        $value = $record->getCustomAttributeValue($customAttribute);

        if (! is_string($value) || $value === '') {
            return null;
        }

        return RichContentAttachments::forWorkspace((string) $record->getAttribute('workspace_id'))->render($value);
    }
}
