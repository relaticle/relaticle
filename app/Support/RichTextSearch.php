<?php

declare(strict_types=1);

namespace App\Support;

final readonly class RichTextSearch
{
    public const string ELEMENT_CONDITION = "(cf.type = 'rich-editor' and replace(replace(regexp_replace(cfv.text_value, '<[^>]*>', ' ', 'g'), '&nbsp;', ' '), '&amp;', '&') ilike ?)";

    public static function plainText(string $html): string
    {
        $text = str_replace(['&nbsp;', '&amp;'], [' ', '&'], (string) preg_replace('/<[^>]*>/', ' ', $html));

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
