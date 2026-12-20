<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Filament\Support\Enums\IconSize;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\ValueAction;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

use function Filament\Support\generate_icon_html;

final readonly class SourceMark
{
    public const string ENRICHED_ICON = 'lucide-zap';

    public const string AI_ICON = 'lucide-sparkles';

    public const int MAX_REASONING = 500;

    /** @return array<string, string> */
    public static function cellAttributes(mixed $record, CustomAttribute $attribute): array
    {
        $value = self::value($record, $attribute);
        $source = $value?->source;
        if (! $value instanceof CustomAttributeValue || ! in_array($source, [WriteSource::Enrichment, WriteSource::Ai], true)) {
            return [];
        }

        return ['data-enriched' => $source->value, ...self::confidence($value, $attribute)];
    }

    public static function level(float $confidence): string
    {
        return match (true) {
            $confidence >= 0.75 => 'high',
            $confidence >= 0.4 => 'medium',
            default => 'low',
        };
    }

    /** @return array<string, string> */
    private static function confidence(CustomAttributeValue $value, CustomAttribute $attribute): array
    {
        if ($value->confidence === null || ! CustomAttributes::showsConfidence($attribute)) {
            return [];
        }

        $citations = array_values(array_filter($value->citations ?? [], static fn (string $url): bool => preg_match('#^https?://#i', $url) === 1));

        return [
            'data-confidence' => self::level($value->confidence),
            'data-confidence-reasoning' => e(Str::limit((string) $value->reasoning, self::MAX_REASONING)),
            'data-confidence-citations' => e((string) json_encode($citations, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
        ];
    }

    public static function before(CustomAttribute $attribute): ?HtmlString
    {
        if (! CustomAttributes::hasSource($attribute, WriteSource::Ai)) {
            return null;
        }

        $label = e(__('custom-attributes::custom-attributes.marker.ai_badge'));
        $action = CustomAttributes::valueActionFor($attribute);
        $column = $action instanceof ValueAction ? ' data-column-value-action="'.e($action->name).'"' : '';

        // Drawn from an attribute, so the header's plain-text name, which menus and filters read, stays the attribute's name.
        return new HtmlString("<span data-ai-badge{$column} data-label=\"{$label}\" aria-hidden=\"true\" class=\"shrink-0 rounded-sm bg-(--enriched) px-1 text-[10px] leading-4 font-semibold text-primary-700 before:content-[attr(data-label)] dark:text-primary-300\"></span>");
    }

    public static function after(CustomAttribute $attribute): ?HtmlString
    {
        $marks = array_filter([
            self::mark($attribute, WriteSource::Enrichment, self::ENRICHED_ICON),
            self::mark($attribute, WriteSource::Ai, self::AI_ICON),
        ]);

        return $marks === [] ? null : new HtmlString('<span class="fi-ta-source-marks">'.implode('', $marks).'</span>');
    }

    private static function mark(CustomAttribute $attribute, WriteSource $source, string $icon): ?string
    {
        $tooltip = CustomAttributes::sourceTooltip($attribute, $source);
        if ($tooltip === null) {
            return null;
        }

        $svg = generate_icon_html($icon, size: IconSize::Small)?->toHtml();
        $content = Js::from($tooltip)->toHtml();

        return "<span data-source-mark=\"{$source->value}\" x-tooltip=\"{ content: {$content}, theme: \$store.theme }\" class=\"inline-flex shrink-0 text-gray-400 dark:text-gray-500\">{$svg}</span>";
    }

    public static function value(mixed $record, CustomAttribute $attribute): ?CustomAttributeValue
    {
        if (! $record instanceof Model || ! $record instanceof HasCustomAttributes || $attribute->requiresRelationship() || CustomAttributesType::getFieldType($attribute->type) === null) {
            return null;
        }

        $values = $record->getRelationValue('customAttributeValues');
        $value = $values instanceof Collection ? $values->firstWhere('custom_attribute_id', $attribute->getKey()) : null;

        if (! $value instanceof CustomAttributeValue) {
            return null;
        }

        return filled($value->getAttribute(CustomAttributeValue::getValueColumn($attribute->type))) ? $value : null;
    }
}
