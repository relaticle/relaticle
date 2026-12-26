<?php

declare(strict_types=1);

namespace App\Queries\Filters;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\CustomAttributeValue;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\FilterErrors;
use App\Queries\Operand;
use App\Queries\ViewerZone;
use App\Support\CustomAttributes\CanonicalValue;
use App\Support\CustomAttributes\CustomAttributeOptionMap;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\QueryBuilders\RecordLinkQuery;
use Spatie\QueryBuilder\Filters\Filter;

/**
 * @implements Filter<Model>
 */
final readonly class CustomAttributeFilter implements Filter
{
    // The link field type validates each item with max:2048, so a longer operand can never equal a stored value.
    private const int MAX_OPERAND_LENGTH = 2048;

    private const string TRIMMED_LOWERED_OPERANDS = 'array(select lower(btrim(operand)) from unnest(?::text[]) as operand)';

    private const string LOWERED_OPERANDS = 'array(select lower(operand) from unnest(?::text[]) as operand)';

    private const array LIST_STORED_TYPES = [
        CustomAttributeType::EMAIL->value,
        CustomAttributeType::PHONE->value,
        CustomAttributeType::LINK->value,
        CustomAttributeType::DOMAIN->value,
    ];

    private const array DOMAIN_OF = [
        CustomAttributeType::EMAIL->value => "lower(split_part(element, '@', 2))",
        CustomAttributeType::LINK->value => "rtrim(regexp_replace(split_part(regexp_replace(split_part(split_part(split_part(regexp_replace(regexp_replace(lower(element), '[\\s\\u00A0\\u200B\\uFEFF\\u3000]+', '', 'g'), '^[a-z][a-z0-9+.-]*://', ''), '/', 1), '?', 1), '#', 1), '^.*@', ''), ':', 1), '^(www\\.)+', ''), '.')",
    ];

    public function __construct(
        private string $entityType,
        private User $user,
        private ?ViewerZone $viewerZone,
        private CustomAttributeOptionMap $optionMap = new CustomAttributeOptionMap,
    ) {}

    public function __invoke(Builder $query, mixed $value, string $property): void
    {
        if ($value === []) {
            return;
        }

        if (! is_array($value)) {
            throw FilterErrors::at('', __('validation.custom_attribute.filter_not_object'));
        }

        $fieldCodes = array_keys($value);

        if (! array_all($fieldCodes, static fn (mixed $fieldCode): bool => is_string($fieldCode))) {
            throw FilterErrors::at('', __('validation.custom_attribute.filter_code_not_string'));
        }

        $fields = $this->filterableFields();

        $unknownFieldCode = array_first(array_diff($fieldCodes, $fields->keys()->all()));

        if ($unknownFieldCode !== null) {
            throw FilterErrors::at((string) $unknownFieldCode, __('validation.custom_attribute.unknown_filter_field', [
                'field' => $unknownFieldCode,
                'entity' => $this->entityType,
                'available' => $fields->isEmpty() ? 'none' : $fields->keys()->implode(', '),
            ]));
        }

        $options = $this->optionMap->fromFields(
            $fields->filter(fn (CustomAttribute $field): bool => in_array($field->code, $fieldCodes, true) && $this->optionMap->translates($field))->values(),
        );

        foreach ($value as $fieldCode => $operators) {
            $this->applyField($query, $fields[$fieldCode], $operators, $options[$fieldCode] ?? null);
        }
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array{ids: array<string, list<string>>, labels: list<string>}|null  $entry
     */
    private function applyField(Builder $query, CustomAttribute $field, mixed $operators, ?array $entry): void
    {
        $fieldCode = $field->code;
        $valueColumn = $field->getValueColumn();
        $supportedOperators = CustomAttributeFilterSchema::operatorsForType($field->type);

        if (! is_array($operators) || $operators === []) {
            throw FilterErrors::at($fieldCode, __('validation.filter.operator_object', ['name' => $fieldCode, 'operator' => array_key_first($supportedOperators)]));
        }

        $comparisons = [];

        foreach ($operators as $operator => $operand) {
            $this->assertSupported($fieldCode, (string) $operator, $supportedOperators);

            if ($operator === 'domain') {
                $this->applyDomain($query, $field, $operand, $supportedOperators['domain']['properties']);

                continue;
            }

            if ($operator === '$in' && $field->type === CustomAttributeType::TEXT->value) {
                Operand::refuseCommaString($operand, "{$fieldCode}.{$operator}", "{$fieldCode} {$operator}");
            }

            $operand = $this->recordIds($field, $operator, $this->normalizeOperand($fieldCode, $operator, $operand, $supportedOperators[$operator], $entry !== null));
            $operand = $this->resolveOptions($fieldCode, $operator, $entry, $operand);
            $operand = $this->spellings($field, $operator, $operand);

            if (array_key_exists($operator, CustomAttributeFilterSchema::COMPARISONS)) {
                $comparisons[$operator] = $operand;

                continue;
            }

            $this->applyCondition($query, $field, $valueColumn, $operator, $operand);
        }

        if ($comparisons !== []) {
            $this->applyComparisons($query, $field, $valueColumn, $comparisons);
        }
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, mixed>  $comparisons
     */
    private function applyComparisons(Builder $query, CustomAttribute $field, string $valueColumn, array $comparisons): void
    {
        $query->whereHas('customAttributeValues', function (Builder $q) use ($field, $valueColumn, $comparisons): void {
            $q->where('custom_attribute_id', $field->getKey());

            foreach ($comparisons as $operator => $operand) {
                $this->coversTheWholeDay($field, $operand)
                    ? $this->wholeDay($q, $valueColumn, $operator, $operand)
                    : $q->where($valueColumn, CustomAttributeFilterSchema::COMPARISONS[$operator], $operand);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $operatorSchema
     */
    private function normalizeOperand(string $fieldCode, string $operator, mixed $operand, array $operatorSchema, bool $splitsStrings): mixed
    {
        $type = $operatorSchema['type'] ?? null;

        if (($operatorSchema['format'] ?? null) === 'date-time') {
            Operand::assertOffset("{$fieldCode}.{$operator}", "{$fieldCode} {$operator}", $operand, $this->viewerZone);
        }

        $normalized = match ($type) {
            'array' => Operand::stringList($operand, $splitsStrings),
            'boolean' => Operand::boolean($operand),
            'integer' => Operand::integer($operand),
            'number' => Operand::number($operand),
            'string' => $this->formattedString($operand, $operatorSchema['format'] ?? null),
            default => null,
        };

        if (is_array($normalized) && count($normalized) > CustomAttributeFilterSchema::MAX_LIST_VALUES) {
            throw FilterErrors::at("{$fieldCode}.{$operator}", __('validation.filter.too_many_values', [
                'name' => "{$fieldCode} {$operator}",
                'max' => CustomAttributeFilterSchema::MAX_LIST_VALUES,
            ]));
        }

        if ($normalized !== null) {
            return $normalized;
        }

        $expected = match (true) {
            $type === 'array' => __('validation.custom_attribute.expected.string_list'),
            $type === 'integer' => __('validation.custom_attribute.expected.integer'),
            isset($operatorSchema['format']) => __('validation.filter.expected.date'),
            $type === 'string' => __('validation.filter.expected.string'),
            default => __('validation.custom_attribute.expected.type', ['type' => $type]),
        };
        throw FilterErrors::at("{$fieldCode}.{$operator}", __('validation.filter.operand_type', [
            'name' => "{$fieldCode} {$operator}",
            'expected' => $expected,
        ]));
    }

    private function recordIds(CustomAttribute $field, string $operator, mixed $operand): mixed
    {
        if (! $field->relationshipDefinition() instanceof CustomAttributeRelationship || ! is_array($operand)) {
            return $operand;
        }

        $invalid = array_find($operand, static fn (string $id): bool => ! Str::isUlid($id));

        if ($invalid !== null) {
            throw FilterErrors::at("{$field->code}.{$operator}", __('validation.filter.record_id', ['name' => "{$field->code} {$operator}", 'value' => $invalid]));
        }

        return $operand;
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}|null  $entry
     */
    private function resolveOptions(string $fieldCode, string $operator, ?array $entry, mixed $operand): mixed
    {
        if ($entry === null || is_bool($operand)) {
            return $operand;
        }

        if (is_array($operand)) {
            return array_map(fn (string $value): string => $this->optionId($fieldCode, $operator, $entry, $value), $operand);
        }

        return $this->optionId($fieldCode, $operator, $entry, (string) $operand);
    }

    /**
     * @param  array{ids: array<string, list<string>>, labels: list<string>}  $entry
     */
    private function optionId(string $fieldCode, string $operator, array $entry, string $value): string
    {
        $id = $this->optionMap->idFor($entry, $value);

        if ($id !== null) {
            return $id;
        }

        if ($this->optionMap->isAmbiguous($entry, $value)) {
            throw FilterErrors::at("{$fieldCode}.{$operator}", __('validation.custom_attribute.ambiguous_option', ['field' => $fieldCode, 'value' => $value]));
        }

        throw FilterErrors::at("{$fieldCode}.{$operator}", __('validation.custom_attribute.unknown_option', [
            'field' => $fieldCode,
            'value' => $value,
            'labels' => $entry['labels'] === [] ? 'none' : implode(', ', $entry['labels']),
        ]));
    }

    private function formattedString(mixed $operand, ?string $format): ?string
    {
        return match ($format) {
            'date' => Operand::date($operand)?->toDateString(),
            'date-time' => is_string($operand) && Operand::isBareDate($operand) ? Operand::date($operand)?->toDateString() : Operand::date($operand)?->utc()->toDateTimeString(),
            default => Operand::string($operand),
        };
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function applyCondition(
        Builder $query,
        CustomAttribute $field,
        string $valueColumn,
        string $operator,
        mixed $operand,
    ): void {
        $definition = $field->relationshipDefinition();

        if ($definition instanceof CustomAttributeRelationship) {
            $this->applyLinkCondition($query, $field, $definition, $operator, $operand);

            return;
        }

        match ($operator) {
            '$not_in' => $query->whereDoesntHave('customAttributeValues', fn (Builder $q): Builder => $q
                ->where('custom_attribute_id', $field->getKey())
                ->whereIn($valueColumn, $operand)),
            '$has_none' => $query->whereDoesntHave('customAttributeValues', function (Builder $q) use ($field, $operand): void {
                $q->where('custom_attribute_id', $field->getKey());
                $this->containsAny($q, $field, $operand);
            }),
            '$is_empty' => $this->emptiness($query, $field, $operand === true),
            '$contains', '$starts_with', '$ends_with' => in_array($field->type, self::LIST_STORED_TYPES, true)
                ? $this->partialListMatch($query, $field, $operator, (string) $operand)
                : $this->partialTextMatch($query, $field, $valueColumn, $operator, (string) $operand),
            '$in' => $query->whereHas('customAttributeValues', fn (Builder $q): Builder => $q
                ->where('custom_attribute_id', $field->getKey())
                ->whereIn($valueColumn, $operand)),
            '$has_any' => $query->whereHas('customAttributeValues', function (Builder $q) use ($field, $operand): void {
                $q->where('custom_attribute_id', $field->getKey());
                $this->containsAny($q, $field, $operand);
            }),
            default => throw new \LogicException("Unsupported custom attribute filter operator [{$operator}]."),
        };
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function partialTextMatch(Builder $query, CustomAttribute $field, string $valueColumn, string $operator, string $operand): void
    {
        $query->whereHas('customAttributeValues', fn (Builder $q): Builder => $q
            ->where('custom_attribute_id', $field->getKey())
            ->where($valueColumn, 'ILIKE', $this->likePattern($operator, $operand)));
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function partialListMatch(Builder $query, CustomAttribute $field, string $operator, string $operand): void
    {
        $query->whereHas('customAttributeValues', function (Builder $values) use ($field, $operator, $operand): void {
            /** @var Builder<CustomAttributeValue> $values */
            $values->where('custom_attribute_id', $field->getKey())
                ->holdingListElementLike($this->likePattern($operator, $operand), $operand);
        });
    }

    private function likePattern(string $operator, string $operand): string
    {
        $escaped = LikePattern::escape($operand);

        return match ($operator) {
            '$starts_with' => "{$escaped}%",
            '$ends_with' => "%{$escaped}",
            default => "%{$escaped}%",
        };
    }

    // A link to a deleted record counts as no link, so every id operator reads live targets only.
    /** @param  Builder<Model>  $query */
    private function applyLinkCondition(
        Builder $query,
        CustomAttribute $field,
        CustomAttributeRelationship $definition,
        string $operator,
        mixed $operand,
    ): void {
        $links = resolve(RecordLinkQuery::class);
        $target = CrmEntity::tryFrom($definition->farEnd($field)->entityType);

        if (! $target instanceof CrmEntity) {
            $query->whereRaw('false');

            return;
        }

        match ($operator) {
            '$contains' => $links->whereLinkedMatching($query, $field, [$target->titleColumn()], (string) $operand, $this->liveRecords($target, $field)),
            '$has_any' => $links->whereLinkedTo($query, $field, $this->liveRecordIds($target, $field, $operand)),
            '$has_none' => $query->whereNot(fn (Builder $linked): Builder => $links->whereLinkedTo($linked, $field, $this->liveRecordIds($target, $field, $operand))),
            '$is_empty' => $operand === true
                ? $query->whereNot(fn (Builder $linked): Builder => $links->whereLinkedTo($linked, $field, $this->liveRecords($target, $field)))
                : $links->whereLinkedTo($query, $field, $this->liveRecords($target, $field)),
            default => throw new \LogicException("Unsupported record field filter operator [{$operator}]."),
        };
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function wholeDay(Builder $query, string $valueColumn, string $operator, string $date): void
    {
        foreach (Operand::wholeDay($operator, $date, $this->viewerZone->name ?? 'UTC') as [$comparison, $instant]) {
            $query->where($valueColumn, $comparison, $instant);
        }
    }

    private function coversTheWholeDay(CustomAttribute $field, mixed $operand): bool
    {
        return $field->type === CustomAttributeType::DATE_TIME->value && is_string($operand) && Operand::isBareDate($operand);
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function emptiness(Builder $query, CustomAttribute $field, bool $empty): void
    {
        $holdingAValue = function (Builder $values) use ($field): void {
            /** @var Builder<CustomAttributeValue> $values */
            $values->holdingAValue($field);
        };

        $empty
            ? $query->whereDoesntHave('customAttributeValues', $holdingAValue)
            : $query->whereHas('customAttributeValues', $holdingAValue);
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<int, string>  $values
     */
    private function containsAny(Builder $query, CustomAttribute $field, array $values): void
    {
        $matches = match (true) {
            $field->type === CustomAttributeType::TAGS_INPUT->value => 'lower(btrim(element)) = any('.self::TRIMMED_LOWERED_OPERANDS.')',
            in_array($field->type, [CustomAttributeType::EMAIL->value, CustomAttributeType::LINK->value, CustomAttributeType::DOMAIN->value], true) => 'lower(element) = any('.self::LOWERED_OPERANDS.')',
            default => 'element = any(?::text[])',
        };

        $query->whereRaw('exists (select 1 from '.CustomAttributeValue::LIST_ELEMENTS." as element where {$matches})", [$this->textArray($values)]);
    }

    /**
     * @param  array<int, string>  $ids
     * @return array<int, string>
     */
    private function liveRecordIds(CrmEntity $target, CustomAttribute $field, array $ids): array
    {
        return $this->liveRecords($target, $field)
            ->whereKey(array_map(Str::lower(...), $ids))
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();
    }

    /**
     * @return Builder<Model>
     */
    private function liveRecords(CrmEntity $target, CustomAttribute $field): Builder
    {
        $model = $target->model();

        return $model::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $field->tenant_id)
            ->select((new $model)->getKeyName());
    }

    /**
     * @param  Builder<Model>  $query
     * @param  array<string, array<string, mixed>>  $domainOperators
     */
    private function applyDomain(Builder $query, CustomAttribute $field, mixed $operators, array $domainOperators): void
    {
        $path = "{$field->code}.domain";

        if (! is_array($operators) || $operators === [] || array_is_list($operators)) {
            throw FilterErrors::at($path, __('validation.filter.operator_object', ['name' => 'domain', 'operator' => '$in']));
        }

        $expression = self::DOMAIN_OF[$field->type] ?? throw new \LogicException("Field type [{$field->type}] has no domain.");

        foreach ($operators as $operator => $operand) {
            $operator = (string) $operator;

            $this->assertSupported($path, $operator, $domainOperators);

            $domains = array_map(
                trim(...),
                $this->normalizeOperand($path, $operator, $operand, $domainOperators[$operator], true),
            );

            $this->assertWithinLength("{$path}.{$operator}", $domains);

            if ($field->type === CustomAttributeType::LINK->value) {
                $domains = array_map(static fn (string $domain): string => rtrim((string) preg_replace('/^(www\.)+/i', '', $domain), '.'), $domains);
            }

            if (array_any($domains, static fn (string $domain): bool => preg_match('/^[^\s\p{Cc}\/@:?#]+$/u', $domain) !== 1)) {
                throw FilterErrors::at("{$path}.{$operator}", __('validation.filter.operand_type', [
                    'name' => "{$path} {$operator}",
                    'expected' => __('validation.custom_attribute.expected.domains'),
                ]));
            }

            $matching = fn (Builder $values): Builder => $values
                ->where('custom_attribute_id', $field->getKey())
                ->whereRaw('exists (select 1 from '.CustomAttributeValue::LIST_ELEMENTS." as element where {$expression} = any(".self::LOWERED_OPERANDS.'))', [$this->textArray($domains)]);

            match ($operator) {
                '$in' => $query->whereHas('customAttributeValues', $matching),
                '$not_in' => $query->whereDoesntHave('customAttributeValues', $matching),
                default => throw new \LogicException("Unsupported domain operator [{$operator}]."),
            };
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $supported
     */
    private function assertSupported(string $path, string $operator, array $supported): void
    {
        if (isset($supported['$'.$operator])) {
            throw FilterErrors::sigil("{$path}.{$operator}", $operator);
        }

        if (! isset($supported[$operator])) {
            throw FilterErrors::at("{$path}.{$operator}", __('validation.filter.unsupported_operator', [
                'name' => $path,
                'operator' => $operator,
                'supported' => implode(', ', array_keys($supported)),
            ]));
        }
    }

    private function spellings(CustomAttribute $field, string $operator, mixed $operand): mixed
    {
        if (! is_array($operand) || ! in_array($operator, ['$has_any', '$has_none'], true) || ! in_array($field->type, [CustomAttributeType::EMAIL->value, CustomAttributeType::LINK->value, CustomAttributeType::DOMAIN->value, CustomAttributeType::PHONE->value], true)) {
            return $operand;
        }

        $this->assertWithinLength("{$field->code}.{$operator}", $operand);

        $spellings = [];

        foreach ($operand as $index => $value) {
            if ($field->type === CustomAttributeType::PHONE->value) {
                $this->assertPhone($field, "{$field->code}.{$operator}.{$index}", $value);
            }

            array_push($spellings, ...CanonicalValue::spellings($field, $value));
        }

        return array_values(array_unique($spellings));
    }

    private function assertPhone(CustomAttribute $field, string $path, string $value): void
    {
        $canonical = CanonicalValue::of($field, $value);

        if (! str_starts_with($canonical, '+')) {
            throw FilterErrors::at($path, __('validation.filter.phone_country_code', ['name' => $field->code]));
        }

        if (! CanonicalValue::isPhone($field, $value)) {
            throw FilterErrors::at($path, __('validation.filter.phone_invalid', ['name' => $field->code, 'value' => $value]));
        }
    }

    /**
     * @param  array<int, string>  $values
     */
    private function assertWithinLength(string $path, array $values): void
    {
        $index = array_find_key($values, static fn (string $value): bool => mb_strlen($value) > self::MAX_OPERAND_LENGTH);

        if ($index !== null) {
            throw FilterErrors::at("{$path}.{$index}", __('validation.custom_attribute.operand_too_long', ['field' => $path, 'max' => self::MAX_OPERAND_LENGTH]));
        }
    }

    /**
     * @param  array<int, string>  $values
     */
    private function textArray(array $values): string
    {
        return '{'.implode(',', array_map(static fn (string $value): string => '"'.addcslashes($value, '"\\').'"', $values)).'}';
    }

    /**
     * @return Collection<string, CustomAttribute>
     */
    private function filterableFields(): Collection
    {
        $workspace = $this->user->currentWorkspace;
        $customAttributes = resolve(WorkspaceCustomAttributes::class);

        return collect($customAttributes->remember(
            $workspace,
            "filterable_fields:{$this->entityType}",
            fn (): array => $customAttributes->forEntity($workspace, $this->entityType)
                ->filter(CustomAttributeFilterSchema::isFilterable(...))
                ->keyBy('code')
                ->all(),
        ));
    }
}
