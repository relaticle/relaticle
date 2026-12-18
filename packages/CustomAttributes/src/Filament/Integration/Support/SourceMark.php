<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Support;

use Carbon\CarbonInterface;
use Filament\Support\Enums\IconSize;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

use function Filament\Support\generate_icon_html;

final readonly class SourceMark
{
    public const string ICON = 'lucide-sparkles';

    /** @return array<string, string> */
    public static function cellAttributes(mixed $record, CustomAttribute $attribute): array
    {
        $mark = self::mark($record, $attribute);

        return $mark === null ? [] : ['data-enriched' => $mark[0]->value, 'title' => self::label(...$mark)];
    }

    public static function header(): HtmlString
    {
        $icon = generate_icon_html(self::ICON, size: IconSize::Small)?->toHtml();
        $tooltip = Js::from(__('custom-attributes::custom-attributes.marker.sourced'))->toHtml();

        return new HtmlString("<span data-sourced x-tooltip=\"{ content: {$tooltip}, theme: \$store.theme }\" class=\"inline-flex shrink-0\">{$icon}</span>");
    }

    public static function label(WriteSource $source, CarbonInterface $at): string
    {
        $local = $at->clone()->setTimezone(FilamentTimezone::get());
        $date = $local->isoFormat($local->isCurrentYear() ? __('custom-attributes::custom-attributes.marker.date') : 'll');

        return match ($source) {
            WriteSource::Ai => __('custom-attributes::custom-attributes.marker.ai_inferred', ['date' => $date]),
            default => __('custom-attributes::custom-attributes.marker.enrichment', ['date' => $date]),
        };
    }

    /** @return array{WriteSource, CarbonInterface}|null */
    private static function mark(mixed $record, CustomAttribute $attribute): ?array
    {
        if (! $record instanceof Model || ! $record instanceof HasCustomAttributes || $attribute->requiresRelationship()) {
            return null;
        }

        $values = $record->getRelationValue('customAttributeValues');
        $value = $values instanceof Collection ? $values->firstWhere('custom_attribute_id', $attribute->getKey()) : null;

        if (! $value instanceof CustomAttributeValue || ! $value->updated_at instanceof CarbonInterface || blank($value->getValue())) {
            return null;
        }

        return match ($value->source) {
            WriteSource::Enrichment, WriteSource::Ai => [$value->source, $value->updated_at],
            default => null,
        };
    }
}
