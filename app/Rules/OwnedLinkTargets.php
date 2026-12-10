<?php

declare(strict_types=1);

namespace App\Rules;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeRelationship;
use App\Models\Scopes\WorkspaceScope;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Translation\PotentiallyTranslatedString;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;

// The package only checks that a target exists, so this stops one workspace linking another's records by id.
final readonly class OwnedLinkTargets implements ValidationRule
{
    public const int MAX_IDS = 1_000;

    private const int NAMED_IDS = 5;

    public function __construct(
        private CustomAttribute $field,
        private string $tenantId,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $definition = $this->field->relationshipDefinition();

        if (! $definition instanceof CustomAttributeRelationship) {
            return;
        }

        $entityType = $definition->farEnd($this->field)->entityType;
        $modelClass = Relation::getMorphedModel($entityType);

        if (! CrmEntity::tryFrom($entityType) instanceof CrmEntity
            || $modelClass === null
            || ! is_subclass_of($modelClass, Model::class)) {
            $fail(__('validation.custom_attribute.unsupported_lookup', [
                'field' => $this->field->name,
                'type' => $entityType,
            ]));

            return;
        }

        $payloadError = $this->payloadError($value);

        if ($payloadError !== null) {
            $fail($payloadError);

            return;
        }

        $ids = array_values(array_unique(array_map(strval(...), RecordLinkPayload::fromValue($value)->ids)));

        if ($ids === []) {
            return;
        }

        $query = $modelClass::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->whereIn((new $modelClass)->getKeyName(), $ids)
            ->where('workspace_id', $this->tenantId);

        $owned = $query->pluck((new $modelClass)->getKeyName())->map(strval(...))->all();
        $missing = array_values(array_diff($ids, $owned));

        if ($missing === []) {
            return;
        }

        $fail(__('validation.custom_attribute.foreign_records', [
            'field' => $this->field->name,
            'ids' => $this->namedIds($missing),
        ]));
    }

    // RecordLinkPayload drops anything that is not an id, so a nested array would
    // pass as an empty list. The raw payload is checked before it is normalised.
    private function payloadError(mixed $value): ?string
    {
        $rawItems = $this->rawItems($value);

        if (count($rawItems) > self::MAX_IDS) {
            return __('validation.custom_attribute.too_many_records', ['field' => $this->field->name, 'max' => self::MAX_IDS]);
        }

        foreach ($rawItems as $item) {
            if (! is_string($item) && ! is_int($item)) {
                return __('validation.custom_attribute.record_ids', ['field' => $this->field->name]);
            }
        }

        return null;
    }

    /** @param  list<string>  $ids */
    private function namedIds(array $ids): string
    {
        $named = implode(', ', array_slice($ids, 0, self::NAMED_IDS));

        if (count($ids) <= self::NAMED_IDS) {
            return $named;
        }

        return __('validation.custom_attribute.more_records', ['ids' => $named, 'count' => count($ids) - self::NAMED_IDS]);
    }

    /** @return array<array-key, mixed> */
    private function rawItems(mixed $value): array
    {
        if (is_array($value) && array_key_exists('ids', $value)) {
            $value = $value['ids'];
        }

        if ($value === null) {
            return [];
        }

        return is_array($value) ? $value : [$value];
    }
}
