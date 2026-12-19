<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Filament\Support\Enums\IconSize;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

use function Filament\Support\generate_icon_html;

final readonly class SourceMark
{
    public const string ENRICHED_ICON = 'lucide-zap';

    public const string AI_ICON = 'lucide-sparkles';

    /** @return array<string, string> */
    public static function cellAttributes(mixed $record, CustomAttribute $attribute): array
    {
        $source = self::source($record, $attribute);

        return $source instanceof WriteSource ? ['data-enriched' => $source->value] : [];
    }

    public static function before(CustomAttribute $attribute): ?HtmlString
    {
        if (! CustomAttributes::hasSource($attribute, WriteSource::Ai)) {
            return null;
        }

        $label = e(__('custom-attributes::custom-attributes.marker.ai_badge'));

        // Drawn from an attribute, so the header's plain-text name, which menus and filters read, stays the attribute's name.
        return new HtmlString("<span data-ai-badge data-label=\"{$label}\" aria-hidden=\"true\" class=\"shrink-0 rounded-sm bg-(--enriched) px-1 text-[10px] leading-4 font-semibold text-primary-700 before:content-[attr(data-label)] dark:text-primary-300\"></span>");
    }

    public static function after(CustomAttribute $attribute): ?HtmlString
    {
        $marks = array_filter([
            CustomAttributes::hasSource($attribute, WriteSource::Enrichment) ? self::mark(WriteSource::Enrichment, self::ENRICHED_ICON, 'marker.enriched') : null,
            CustomAttributes::hasSource($attribute, WriteSource::Ai) ? self::mark(WriteSource::Ai, self::AI_ICON, 'marker.ai_autofill') : null,
        ]);

        return $marks === [] ? null : new HtmlString('<span class="fi-ta-source-marks">'.implode('', $marks).'</span>');
    }

    private static function mark(WriteSource $source, string $icon, string $tooltip): string
    {
        $svg = generate_icon_html($icon, size: IconSize::Small)?->toHtml();
        $content = Js::from(__("custom-attributes::custom-attributes.{$tooltip}"))->toHtml();

        return "<span data-source-mark=\"{$source->value}\" x-tooltip=\"{ content: {$content}, theme: \$store.theme }\" class=\"inline-flex shrink-0 text-gray-400 dark:text-gray-500\">{$svg}</span>";
    }

    private static function source(mixed $record, CustomAttribute $attribute): ?WriteSource
    {
        if (! $record instanceof Model || ! $record instanceof HasCustomAttributes || $attribute->requiresRelationship()) {
            return null;
        }

        $values = $record->getRelationValue('customAttributeValues');
        $value = $values instanceof Collection ? $values->firstWhere('custom_attribute_id', $attribute->getKey()) : null;

        if (! $value instanceof CustomAttributeValue || blank($value->getValue())) {
            return null;
        }

        return in_array($value->source, [WriteSource::Enrichment, WriteSource::Ai], true) ? $value->source : null;
    }
}
