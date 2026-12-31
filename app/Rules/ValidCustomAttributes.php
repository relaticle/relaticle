<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Rule;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\CustomAttribute as BaseCustomAttribute;
use Relaticle\CustomAttributes\Services\ValidationService;

final readonly class ValidCustomAttributes implements ValidationRule
{
    public const string RETIRED_KEY = 'custom_fields';

    /**
     * @param  string|int|null  $ignoreEntityId  the record being updated, excluded from
     *                                           unique-value checks so resubmitting its own
     *                                           unchanged value never reads as a collision,
     *                                           and free to keep a link to a deleted record
     * @param  Collection<string, CustomAttribute>|null  $definitions
     */
    public function __construct(
        private string $tenantId,
        private string $entityType,
        private string|int|null $ignoreEntityId = null,
        private ?Collection $definitions = null,
    ) {}

    /**
     * @param  array<string, mixed>|null  $submittedFields
     * @return array<string, array<int, mixed>>
     */
    public function toRules(mixed $submittedFields = null): array
    {
        $submittedFields = is_array($submittedFields) ? $submittedFields : null;
        $submittedCodes = is_array($submittedFields) ? array_keys($submittedFields) : [];

        $customAttributes = $this->resolveCustomAttributes($submittedCodes);

        $rules = ['custom_attributes' => ['sometimes', 'array', $this], self::RETIRED_KEY => ['prohibited']];

        if ($customAttributes->isNotEmpty()) {
            $validationService = resolve(ValidationService::class);

            /** @var CustomAttribute $customAttribute */
            foreach ($customAttributes as $customAttribute) {
                $fieldRules = $validationService->getValidationRules($customAttribute, $this->ignoreEntityId);

                if ($fieldRules !== []) {
                    $rules["custom_attributes.{$customAttribute->code}"] = $fieldRules;
                }

                $itemRules = $validationService->getItemValidationRules($customAttribute);

                if ($itemRules !== []) {
                    $rules["custom_attributes.{$customAttribute->code}.*"] = $itemRules;
                }

                $maxValues = $customAttribute->maxValues();

                if ($maxValues !== null) {
                    $rules["custom_attributes.{$customAttribute->code}"][] = function (string $attribute, mixed $value, Closure $fail) use ($maxValues): void {
                        if (is_array($value) && count($value) > $maxValues) {
                            $fail(__('validation.max.array', ['max' => $maxValues]));
                        }
                    };
                }

                $this->addChoiceFieldOptionRules($customAttribute, $rules);
                $this->addLinkTargetRules($customAttribute, $rules);
            }
        }

        return $rules;
    }

    /**
     * Validates that all submitted keys are known custom attribute codes.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $knownCodes = $this->definitions?->keys()->all() ?? CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->where('entity_type', $this->entityType)
            ->active()
            ->pluck('code')
            ->all();

        $unknownKeys = array_diff(array_keys($value), $knownCodes);

        if ($unknownKeys === []) {
            return;
        }

        $unknownList = implode(', ', $unknownKeys);

        $fail("Unknown custom attribute keys: {$unknownList}.");
    }

    /** @param  array<string, array<int, mixed>>  $rules */
    private function addLinkTargetRules(CustomAttribute $customAttribute, array &$rules): void
    {
        if (! $customAttribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
            return;
        }

        $ruleKey = "custom_attributes.{$customAttribute->code}";

        $rules[$ruleKey] = array_merge($rules[$ruleKey] ?? [], [new OwnedLinkTargets($customAttribute, $this->tenantId, $this->ignoreEntityId)]);
    }

    /**
     * Add Rule::in validation for choice fields to ensure submitted option IDs actually exist.
     *
     * For single-choice fields (select, radio): validates the scalar value.
     * For multi-choice fields (multi_select, checkbox_list): validates each array element.
     * Skips fields that accept arbitrary values (e.g., tags) and record fields, whose
     * payload holds target record ids rather than option ids.
     *
     * @param  array<string, array<int, mixed>>  $rules
     */
    private function addChoiceFieldOptionRules(BaseCustomAttribute $customAttribute, array &$rules): void
    {
        $fieldTypeData = CustomAttributesType::getFieldType($customAttribute->type);

        if ($fieldTypeData === null) {
            return;
        }

        if (! $fieldTypeData->dataType->isChoiceField()) {
            return;
        }

        if ($fieldTypeData->acceptsArbitraryValues) {
            return;
        }

        if ($customAttribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
            return;
        }

        $optionIds = $customAttribute->options->pluck('id')->all();
        $inRule = Rule::in($optionIds);

        $ruleKey = "custom_attributes.{$customAttribute->code}";

        if ($fieldTypeData->dataType->isMultiChoiceField()) {
            $rules["{$ruleKey}.*"] = array_merge($rules["{$ruleKey}.*"] ?? [], [$inRule]);
        } else {
            $rules[$ruleKey] = array_merge($rules[$ruleKey] ?? [], [$inRule]);
        }
    }

    /**
     * @param  array<int, string>  $submittedCodes
     * @return EloquentCollection<int, CustomAttribute>
     */
    private function resolveCustomAttributes(array $submittedCodes): EloquentCollection
    {
        if ($submittedCodes === []) {
            return new EloquentCollection;
        }

        if ($this->definitions instanceof Collection) {
            return $this->loadedCustomAttributes($this->definitions, $submittedCodes);
        }

        return CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->tenantId)
            ->where('entity_type', $this->entityType)
            ->active()
            ->with('options')
            ->withRelationshipDefinition()
            ->whereIn('code', $submittedCodes)
            ->get();
    }

    /**
     * @param  Collection<string, CustomAttribute>  $definitions
     * @param  array<int, string>  $submittedCodes
     * @return EloquentCollection<int, CustomAttribute>
     */
    private function loadedCustomAttributes(Collection $definitions, array $submittedCodes): EloquentCollection
    {
        return new EloquentCollection($definitions
            ->filter(fn (CustomAttribute $field): bool => in_array($field->code, $submittedCodes, true))
            ->values()
            ->all());
    }
}
