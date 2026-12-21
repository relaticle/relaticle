<?php

declare(strict_types=1);

namespace App\Filament\Components\Tables;

use BackedEnum;
use Filament\Support\Enums\IconSize;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

use function Filament\Support\generate_icon_html;

final readonly class ColumnHeaderLabel
{
    public static function text(string|Htmlable|null $label): string
    {
        $text = $label instanceof Htmlable ? html_entity_decode(strip_tags($label->toHtml()), ENT_QUOTES) : (string) $label;

        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    public static function make(string $label, string|BackedEnum|null $icon, ?Htmlable $after = null, ?Htmlable $before = null): HtmlString
    {
        $icon = generate_icon_html($icon, size: IconSize::Small)?->toHtml();
        $label = e($label);

        return new HtmlString(
            "<span class=\"fi-ta-header-cell-field inline-flex min-w-0 max-w-full items-center gap-1.5 align-middle\">{$icon}{$before?->toHtml()}<span class=\"truncate\">{$label}</span>{$after?->toHtml()}</span>"
        );
    }
}
