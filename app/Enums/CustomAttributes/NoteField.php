<?php

declare(strict_types=1);

namespace App\Enums\CustomAttributes;

use App\Enums\CustomAttributeType;

/**
 * Note custom attribute codes
 */
enum NoteField: string
{
    use CustomAttributeTrait;

    case BODY = 'body';

    public function getFieldType(): string
    {
        return match ($this) {
            self::BODY => CustomAttributeType::RICH_EDITOR->value,
        };
    }

    public function getDisplayName(): string
    {
        return match ($this) {
            self::BODY => __('enums/custom-attributes.note.body.name'),
        };
    }
}
