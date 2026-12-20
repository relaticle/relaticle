<?php

declare(strict_types=1);

namespace App\Support;

final readonly class RichTextSearch
{
    public const string ELEMENT_CONDITION = "(cf.type = 'rich-editor' and replace(replace(regexp_replace(cfv.text_value, '<[^>]*>', ' ', 'g'), '&nbsp;', ' '), '&amp;', '&') ilike ?)";

    public static function plainText(string $html): string
    {
        $text = html_entity_decode((string) preg_replace('/<[^>]*>/', ' ', $html), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));
    }
}
