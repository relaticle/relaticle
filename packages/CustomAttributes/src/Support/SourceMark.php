<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;

final readonly class SourceMark
{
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
