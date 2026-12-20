<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\User;
use App\Queries\Sorts\CustomAttributeSort;
use App\Support\CustomAttributes\CustomAttributeSchemaCache;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Spatie\QueryBuilder\AllowedSort;

final readonly class CustomAttributeFilterSchema
{
    public const int MAX_LIST_VALUES = 100;

    /** @var list<string> */
    public const array DOMAIN_OPERATORS = ['$in', '$not_in'];

    public const string DOMAIN_MEANING = 'the host of each value';

    public const string EMPTINESS_RULE = '$is_empty takes true or false.';

    public const string PARTIAL_MATCH_RULE = '$contains, $starts_with and $ends_with ignore letter case. On a field that holds several values they match when any value matches, compared as stored.';

    public const string EXACT_TEXT_RULE = 'On a text field, $eq and $in match the whole value, letter case included.';

    public const string EMPTY_MATCH_RULE = '$not_in and $has_none also match records where the field is empty.';

    public const string RECORD_LINK_RULE = 'A record field link to a deleted record counts as no link.';

    /** @var array<string, array<string, list<string>>> */
    public const array DOMAIN_EXAMPLE = ['domain' => ['$in' => ['acme.com']]];

    /** @var array<string, string> */
    public const array COMPARISONS = ['$eq' => '=', '$gt' => '>', '$gte' => '>=', '$lt' => '<', '$lte' => '<='];

    /** @var array<int, string> */
    public const array PARTIAL_OPERATORS = ['$contains', '$starts_with', '$ends_with'];

    private const array STRING_OPERATORS = ['$eq', ...self::PARTIAL_OPERATORS];

    /** @var array<int, string> */
    private const array BOOLEAN_OPERATORS = ['$eq'];

    /**
     * @return array<int, AllowedSort>
     */
    public function allowedSorts(User $user, string $entityType): array
    {
        return $this->sortableFields($user, $entityType)
            ->map(fn (CustomAttribute $field): AllowedSort => AllowedSort::custom($field->code, new CustomAttributeSort($field)))
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function sortableCodes(User $user, string $entityType): array
    {
        return $this->sortableFields($user, $entityType)
            ->keys()
            ->all();
    }

    public static function isFilterable(CustomAttribute $field): bool
    {
        return $field->active
            && ! $field->settings->encrypted
            && self::operatorsForType($field->type) !== [];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function operatorsForType(string $type): array
    {
        $fieldType = CustomAttributeType::tryFrom($type);

        if ($fieldType === null) {
            return [];
        }

        $operators = match ($fieldType) {
            CustomAttributeType::TEXT => [
                ...self::buildOperators(self::STRING_OPERATORS, 'string'),
                ...self::buildOperators(['$in'], 'array'),
            ],
            CustomAttributeType::EMAIL, CustomAttributeType::LINK => [
                ...self::buildOperators(['$has_any', '$has_none'], 'array'),
                ...self::buildOperators(self::PARTIAL_OPERATORS, 'string'),
                'domain' => ['type' => 'object', 'properties' => self::buildOperators(self::DOMAIN_OPERATORS, 'array')],
            ],
            CustomAttributeType::PHONE, CustomAttributeType::DOMAIN => [
                ...self::buildOperators(['$has_any', '$has_none'], 'array'),
                ...self::buildOperators(self::PARTIAL_OPERATORS, 'string'),
            ],
            CustomAttributeType::MULTI_SELECT, CustomAttributeType::CHECKBOX_LIST, CustomAttributeType::TAGS_INPUT => self::buildOperators(['$has_any', '$has_none'], 'array'),
            CustomAttributeType::CURRENCY => self::buildOperators(array_keys(self::COMPARISONS), 'number'),
            CustomAttributeType::NUMBER => self::buildOperators(array_keys(self::COMPARISONS), 'integer'),
            CustomAttributeType::DATE => self::buildOperators(array_keys(self::COMPARISONS), 'string', 'date'),
            CustomAttributeType::DATE_TIME => self::buildOperators(array_keys(self::COMPARISONS), 'string', 'date-time'),
            CustomAttributeType::CHECKBOX, CustomAttributeType::TOGGLE => self::buildOperators(self::BOOLEAN_OPERATORS, 'boolean'),
            CustomAttributeType::SELECT, CustomAttributeType::STATUS, CustomAttributeType::RADIO, CustomAttributeType::TOGGLE_BUTTONS => [
                ...self::buildOperators(['$eq'], 'string'),
                ...self::buildOperators(['$in', '$not_in'], 'array'),
            ],
            CustomAttributeType::RECORD, CustomAttributeType::RELATIONSHIP => [
                ...self::buildOperators(['$has_any', '$has_none'], 'array'),
                ...self::buildOperators(['$contains'], 'string'),
            ],
            default => [],
        };

        return $operators === [] ? [] : [...$operators, '$is_empty' => ['type' => 'boolean']];
    }

    public static function valueRules(): string
    {
        $typesByMatching = [];
        $partialSentences = [];
        $domainTypes = [];

        foreach (CustomAttributeType::cases() as $type) {
            $matching = $type->filterMatching();

            if ($matching !== null) {
                $typesByMatching[$matching][] = $type->value;
            }

            if ($type->partialMatching() !== null) {
                $article = str_starts_with($type->value, 'e') ? 'an' : 'a';
                $partialSentences[] = "On {$article} {$type->value} field, ".Arr::join(self::PARTIAL_OPERATORS, ', ', ' and ')." match against {$type->partialMatching()}.";
            }

            if (isset(self::operatorsForType($type->value)['domain'])) {
                $domainTypes[] = $type->value;
            }
        }

        $sentences = [];

        foreach ($typesByMatching as $matching => $types) {
            $sentences[] = ucfirst(Arr::join($types, ', ', ' and '))." values match {$matching}.";
        }

        array_push($sentences, ...$partialSentences);
        $sentences[] = ucfirst(Arr::join($domainTypes, ', ', ' and ')).' fields also take a domain sub-field with '.implode(' or ', self::DOMAIN_OPERATORS).', such as '.self::json(self::DOMAIN_EXAMPLE).', which matches '.self::DOMAIN_MEANING.'.';
        $sentences[] = self::generalRules();

        return implode(' ', $sentences);
    }

    public static function generalRules(): string
    {
        return self::EMPTY_MATCH_RULE.' '.self::EMPTINESS_RULE.' '.self::RECORD_LINK_RULE.' '.self::PARTIAL_MATCH_RULE.' '.self::EXACT_TEXT_RULE;
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    public static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    public static function operatorKeys(string $type): array
    {
        return array_values(array_filter(
            array_keys(self::operatorsForType($type)),
            static fn (string $key): bool => str_starts_with($key, '$'),
        ));
    }

    /**
     * @return list<string>
     */
    public static function operatorNames(): array
    {
        $names = [];

        foreach (CustomAttributeType::cases() as $type) {
            array_push($names, ...self::operatorKeys($type->value));
        }

        return array_values(array_unique($names));
    }

    public static function operatorSummary(): string
    {
        $typesByOperators = [];

        foreach (CustomAttributeType::cases() as $type) {
            $operators = array_filter(
                self::operatorKeys($type->value),
                static fn (string $operator): bool => $operator !== '$is_empty',
            );

            if ($operators !== []) {
                $typesByOperators[implode(', ', $operators)][] = $type->value;
            }
        }

        return implode(' ', array_map(
            static fn (string $operators, array $types): string => ucfirst(implode(', ', $types)).": {$operators}.",
            array_keys($typesByOperators),
            $typesByOperators,
        ));
    }

    /**
     * @param  array<int, string>  $operators
     * @return array<string, array<string, string>>
     */
    private static function buildOperators(array $operators, string $jsonType, ?string $format = null): array
    {
        return array_fill_keys($operators, array_filter(['type' => $jsonType, 'format' => $format]));
    }

    /**
     * @return Collection<string, CustomAttribute>
     */
    public function sortableFields(User $user, string $entityType): Collection
    {
        // Postgres has no ordering operator for the json column that holds list values.
        return collect(resolve(WorkspaceCustomAttributes::class)->remember(
            $user->currentWorkspace,
            "sortable_fields:{$entityType}",
            fn (): array => $this->resolveFilterableFields($user, $entityType)
                ->reject(fn (CustomAttribute $field): bool => $field->getValueColumn() === 'json_value' && ! $field->relationshipDefinition() instanceof CustomAttributeRelationship)
                ->keyBy('code')
                ->all(),
        ));
    }

    /**
     * @return Collection<int, CustomAttribute>
     */
    private function resolveFilterableFields(User $user, string $entityType): Collection
    {
        $workspace = $user->currentWorkspace;
        $cacheKey = CustomAttributeSchemaCache::filterSchemaKey($workspace->getKey(), $entityType);

        /** @var Collection<int, CustomAttribute> */
        return Cache::remember($cacheKey, CustomAttributeSchemaCache::TTL, fn (): Collection => resolve(WorkspaceCustomAttributes::class)
            ->forEntity($workspace, $entityType)
            ->filter(self::isFilterable(...))
            ->map(fn (CustomAttribute $field): CustomAttribute => $field->withoutRelations()->setRelations(Arr::only($field->getRelations(), ['fromEndDefinition', 'toEndDefinition'])))
            ->values());
    }
}
