<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;

final readonly class CustomAttributeOptionMap
{
    /**
     * @param  Collection<array-key, CustomAttribute>  $fields
     * @return array<string, array{ids: array<string, list<string>>, labels: list<string>}>
     */
    public function fromFields(Collection $fields): array
    {
        $map = [];

        foreach ($fields as $field) {
            $ids = [];
            $labels = [];

            foreach ($field->options as $option) {
                $label = (string) $option->name;
                $ids[mb_strtolower(trim($label))][] = (string) $option->getKey();
                $labels[] = $label;
            }

            $map[(string) $field->code] = ['ids' => $ids, 'labels' => $labels];
        }

        return $map;
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}  $entry
     */
    public function idFor(array $entry, string $value): ?string
    {
        if (in_array($value, Arr::flatten($entry['ids']), true)) {
            return $value;
        }

        $matches = $entry['ids'][mb_strtolower(trim($value))] ?? [];

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}  $entry
     */
    public function isAmbiguous(array $entry, string $label): bool
    {
        return count($entry['ids'][mb_strtolower(trim($label))] ?? []) > 1;
    }

    public function translates(CustomAttribute $field): bool
    {
        $type = CustomAttributeType::tryFrom($field->type);

        return $type !== null && self::picksFromOptions($type) && ! $field->relationshipDefinition() instanceof CustomAttributeRelationship;
    }

    public static function choiceRule(): string
    {
        $types = array_filter(CustomAttributeType::cases(), self::picksFromOptions(...));

        return ucfirst(Arr::join(array_map(static fn (CustomAttributeType $type): string => $type->value, $types), ', ', ' and ')).' values take an option label or ID.';
    }

    private static function picksFromOptions(CustomAttributeType $type): bool
    {
        return $type->isChoice() && CustomAttributesType::getFieldType($type->value)?->acceptsArbitraryValues === false;
    }
}
