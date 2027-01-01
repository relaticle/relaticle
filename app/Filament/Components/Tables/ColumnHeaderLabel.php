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
        return self::wrap($label, generate_icon_html($icon, size: IconSize::Small)?->toHtml(), $after, $before);
    }

    // A cell draws its column's icon from the sprite, so a page carries each icon once instead of once per row.
    public static function cell(string $label, ?string $spriteId): HtmlString
    {
        $icon = $spriteId === null ? null : '<svg class="lucide fi-icon fi-size-sm" aria-hidden="true"><use href="#'.e($spriteId).'"></use></svg>';

        return self::wrap($label, $icon);
    }

    public static function symbol(string $spriteId, string|BackedEnum $icon): ?HtmlString
    {
        $svg = generate_icon_html($icon)?->toHtml();

        if ($svg === null || ! str_starts_with($svg, '<svg')) {
            return null;
        }

        $symbol = preg_replace('/\s(class|stroke-width)="[^"]*"/', '', substr($svg, strlen('<svg')));

        return new HtmlString('<symbol id="'.e($spriteId).'"'.str_replace('</svg>', '</symbol>', (string) $symbol));
    }

    private static function wrap(string $label, ?string $icon, ?Htmlable $after = null, ?Htmlable $before = null): HtmlString
    {
        $label = e($label);

        return new HtmlString(
            "<span class=\"fi-ta-header-cell-field inline-flex min-w-0 max-w-full items-center gap-1.5 align-middle\">{$icon}{$before?->toHtml()}<span class=\"truncate\">{$label}</span>{$after?->toHtml()}</span>"
        );
    }
}
