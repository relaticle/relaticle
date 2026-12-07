<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\CustomField;
use App\Models\CustomFieldRelationship;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Translation\PotentiallyTranslatedString;
use Illuminate\Validation\Rule;
use Relaticle\CustomAttributes\Facades\CustomFieldsType;
use Relaticle\CustomAttributes\Models\CustomField as BaseCustomField;
use Relaticle\CustomAttributes\Services\ValidationService;

final readonly class ValidCustomFields implements ValidationRule
{
    /**
     * @param  string|int|null  $ignoreEntityId  the record being updated, excluded from
     *                                           unique-value checks so resubmitting its own
     *                                           unchanged value never reads as a collision
     * @param  Collection<string, CustomField>|null  $definitions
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

        $customFields = $this->resolveCustomFields($submittedCodes);

        $rules = ['custom_fields' => ['sometimes', 'array', $this]];

        if ($customFields->isNotEmpty()) {
            $validationService = resolve(ValidationService::class);

            /** @var CustomField $customField */
            foreach ($customFields as $customField) {
                $fieldRules = $validationService->getValidationRules($customField, $this->ignoreEntityId);

                if ($fieldRules !== []) {
                    $rules["custom_fields.{$customField->code}"] = $fieldRules;
                }

                $itemRules = $validationService->getItemValidationRules($customField);

                if ($itemRules !== []) {
                    $rules["custom_fields.{$customField->code}.*"] = $itemRules;
                }

                $maxValues = $customField->maxValues();

                if ($maxValues !== null) {
                    $rules["custom_fields.{$customField->code}"][] = function (string $attribute, mixed $value, Closure $fail) use ($maxValues): void {
                        if (is_array($value) && count($value) > $maxValues) {
                            $fail(__('validation.max.array', ['max' => $maxValues]));
                        }
                    };
                }

                $this->addChoiceFieldOptionRules($customField, $rules);
                $this->addLinkTargetRules($customField, $rules);
            }
        }

        return $rules;
    }

    /**
     * Validates that all submitted keys are known custom field codes.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $knownCodes = $this->definitions?->keys()->all() ?? CustomField::query()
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

        $fail("Unknown custom attribute (custom field) keys: {$unknownList}.");
    }

    /** @param  array<string, array<int, mixed>>  $rules */
    private function addLinkTargetRules(CustomField $customField, array &$rules): void
    {
        if (! $customField->relationshipDefinition() instanceof CustomFieldRelationship) {
            return;
        }

        $ruleKey = "custom_fields.{$customField->code}";

        $rules[$ruleKey] = array_merge($rules[$ruleKey] ?? [], [new OwnedLinkTargets($customField, $this->tenantId)]);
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
    private function addChoiceFieldOptionRules(BaseCustomField $customField, array &$rules): void
    {
        $fieldTypeData = CustomFieldsType::getFieldType($customField->type);

        if ($fieldTypeData === null) {
            return;
        }

        if (! $fieldTypeData->dataType->isChoiceField()) {
            return;
        }

        if ($fieldTypeData->acceptsArbitraryValues) {
            return;
        }

        if ($customField->relationshipDefinition() instanceof CustomFieldRelationship) {
            return;
        }

        $optionIds = $customField->options->pluck('id')->all();
        $inRule = Rule::in($optionIds);

        $ruleKey = "custom_fields.{$customField->code}";

        if ($fieldTypeData->dataType->isMultiChoiceField()) {
            $rules["{$ruleKey}.*"] = array_merge($rules["{$ruleKey}.*"] ?? [], [$inRule]);
        } else {
            $rules[$ruleKey] = array_merge($rules[$ruleKey] ?? [], [$inRule]);
        }
    }

    /**
     * @param  array<int, string>  $submittedCodes
     * @return EloquentCollection<int, CustomField>
     */
    private function resolveCustomFields(array $submittedCodes): EloquentCollection
    {
        if ($submittedCodes === []) {
            return new EloquentCollection;
        }

        if ($this->definitions instanceof Collection) {
            return $this->loadedCustomFields($this->definitions, $submittedCodes);
        }

        return CustomField::query()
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
     * @param  Collection<string, CustomField>  $definitions
     * @param  array<int, string>  $submittedCodes
     * @return EloquentCollection<int, CustomField>
     */
    private function loadedCustomFields(Collection $definitions, array $submittedCodes): EloquentCollection
    {
        return new EloquentCollection($definitions
            ->filter(fn (CustomField $field): bool => in_array($field->code, $submittedCodes, true))
            ->values()
            ->all());
    }
}
