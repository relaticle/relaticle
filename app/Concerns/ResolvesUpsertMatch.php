<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Queries\CustomAttributes\EntitiesByFieldValueQuery;
use App\Support\CustomAttributes\CanonicalValue;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Symfony\Component\HttpFoundation\Response;

trait ResolvesUpsertMatch
{
    // A string match value cannot be compared to boolean, numeric or date columns, and
    // single-choice fields store option keys, never the label a form submits.
    private const array MATCHABLE_DATA_TYPES = [
        FieldDataType::STRING,
        FieldDataType::TEXT,
        FieldDataType::MULTI_CHOICE,
    ];

    // Enough to show a caller which records to merge without hydrating every duplicate.
    private const int REPORTED_MATCH_LIMIT = 25;

    private const int MAX_MATCH_VALUE_LENGTH = 255;

    private bool $storesMatchValue = false;

    abstract protected function entity(): CrmEntity;

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public function whileHoldingMatch(Closure $callback): mixed
    {
        $field = $this->matchField();
        $value = $field instanceof CustomAttribute ? CanonicalValue::spellings($field, $this->string('match.value')->toString())[0] : '';
        $key = implode(':', ['upsert', $this->workspaceId(), $this->entity()->value, $this->input('match.field'), mb_strtolower($value)]);

        try {
            // The callback resolves the match again: a concurrent upsert may have created the record since validation.
            return Cache::lock($key, 10)->block(5, $callback);
        } catch (LockTimeoutException) {
            abort(503, 'Another request is upserting this record. Retry shortly.', ['Retry-After' => '1']);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $codes = $this->matchableFields()->keys()->implode(', ') ?: 'none';

        return ['match.field.in' => "The match.field must be a custom attribute marked unique: {$codes}."];
    }

    /** @return array<string, mixed> */
    public function upsertData(?Model $matched): array
    {
        $data = Arr::except($this->validated(), ['match']);

        // A record a concurrent upsert created since validation keeps its own values for the match field.
        if ($matched instanceof Model && $this->storesMatchValue) {
            Arr::forget($data, "custom_attributes.{$this->string('match.field')}");
        }

        return $data;
    }

    protected function prepareForValidation(): void
    {
        $this->storeMatchValueOnCreate();

        parent::prepareForValidation();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function matchRules(): array
    {
        return [
            'match' => ['required', 'array'],
            'match.field' => ['required', 'string', Rule::in($this->matchableFields()->keys()->all())],
            'match.value' => ['required', 'string', 'max:'.self::MAX_MATCH_VALUE_LENGTH],
        ];
    }

    protected function resolveMatch(): ?Model
    {
        $field = $this->matchField();
        $value = $this->submittedMatchValue();

        // Resolved before validation runs, so input the rules would reject is skipped here.
        if (! $field instanceof CustomAttribute || $value === null) {
            return null;
        }

        $matches = resolve(EntitiesByFieldValueQuery::class)
            ->get($this->entity()->model(), $field, CanonicalValue::spellings($field, $value), self::REPORTED_MATCH_LIMIT);

        // Uniqueness is checked on write only, case-sensitively and from the moment it is switched on,
        // so several records can still share a value.
        if ($matches->count() > 1) {
            throw new HttpResponseException(response()->json([
                'message' => "More than one record holds this {$field->code} value. Merge the duplicates, then retry.",
                'matches' => $matches->modelKeys(),
            ], Response::HTTP_CONFLICT));
        }

        return $matches->first();
    }

    // A required custom attribute the caller omitted is already answered by the matched record,
    // which the update action merges back in, so validation runs as an update.
    protected function existingRecord(): ?Model
    {
        return $this->resolveMatch();
    }

    protected function workspaceId(): string
    {
        /** @var User $user */
        $user = $this->user();

        return (string) $user->currentWorkspace->getKey();
    }

    // A created record carries the value it was matched on, or the same call creates it again.
    private function storeMatchValueOnCreate(): void
    {
        $field = $this->matchField();
        $value = $this->submittedMatchValue();
        $customAttributes = $this->input('custom_attributes') ?? [];

        if (! $field instanceof CustomAttribute || $value === null || blank($value) || ! is_array($customAttributes)) {
            return;
        }

        if (array_key_exists($field->code, $customAttributes) || $this->resolveMatch() instanceof Model) {
            return;
        }

        $this->storesMatchValue = true;

        $this->merge(['custom_attributes' => [
            ...$customAttributes,
            $field->code => $field->typeData->dataType->isMultiChoiceField() ? [trim($value)] : trim($value),
        ]]);
    }

    private function matchField(): ?CustomAttribute
    {
        $code = $this->input('match.field');

        return is_string($code) ? $this->matchableFields()->get($code) : null;
    }

    private function submittedMatchValue(): ?string
    {
        $value = $this->input('match.value');

        return is_string($value) && mb_strlen($value) <= self::MAX_MATCH_VALUE_LENGTH ? $value : null;
    }

    /** @return Collection<string, CustomAttribute> */
    private function matchableFields(): Collection
    {
        return once(fn (): Collection => CustomAttribute::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $this->workspaceId())
            ->where('entity_type', $this->entity()->value)
            ->active()
            ->get()
            ->filter(fn (CustomAttribute $field): bool => $field->settings->unique_per_entity_type && in_array(
                CustomAttributesType::getFieldType($field->type)?->dataType,
                self::MATCHABLE_DATA_TYPES,
                true,
            ))
            ->keyBy(fn (CustomAttribute $field): string => (string) $field->code));
    }
}
