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
use Relaticle\CustomAttributes\Services\Relationships\LinkReader;

// The package only checks that a target exists, so this stops one workspace linking another's records by id.
final readonly class OwnedLinkTargets implements ValidationRule
{
    public const int MAX_IDS = 1_000;

    private const int NAMED_IDS = 5;

    public function __construct(
        private CustomAttribute $field,
        private string $tenantId,
        private string|int|null $recordId = null,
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

        $missing = array_values(array_diff($ids, $this->idsInWorkspace($modelClass, $ids)));

        // A record keeps its link to a record that was deleted since, or its form could not be saved.
        if ($missing !== []) {
            $missing = array_values(array_diff($missing, $this->idsLinkedNow()));
        }

        foreach ($this->missingIdErrors(CrmEntity::from($entityType), $missing) as $error) {
            $fail($error);
        }
    }

    /**
     * @return list<string>
     */
    private function idsLinkedNow(): array
    {
        if ($this->recordId === null) {
            return [];
        }

        $record = CrmEntity::from((string) $this->field->entity_type)->model()::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->where('workspace_id', $this->tenantId)
            ->find($this->recordId);

        return $record instanceof Model ? array_values(array_map(strval(...), resolve(LinkReader::class)->orderedIdsFor($record, $this->field))) : [];
    }

    /**
     * @param  list<string>  $missing
     * @return list<string>
     */
    private function missingIdErrors(CrmEntity $target, array $missing): array
    {
        if ($missing === []) {
            return [];
        }

        $otherTypeIds = $this->idsOfOtherTypes($target, $missing);
        $foreign = array_values(array_diff($missing, $otherTypeIds));
        $errors = [];

        if ($otherTypeIds !== []) {
            $errors[] = __('validation.custom_attribute.wrong_record_type', [
                'field' => $this->field->name,
                'ids' => $this->namedIds($otherTypeIds),
                'type' => $target->label(),
            ]);
        }

        if ($foreign !== []) {
            $errors[] = __('validation.custom_attribute.foreign_records', [
                'field' => $this->field->name,
                'ids' => $this->namedIds($foreign),
            ]);
        }

        return $errors;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function idsInWorkspace(string $modelClass, array $ids): array
    {
        $keyName = (new $modelClass)->getKeyName();

        return array_values($modelClass::query()
            ->withoutGlobalScope(WorkspaceScope::class)
            ->whereIn($keyName, $ids)
            ->where('workspace_id', $this->tenantId)
            ->pluck($keyName)
            ->map(strval(...))
            ->all());
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function idsOfOtherTypes(CrmEntity $target, array $ids): array
    {
        $found = collect(CrmEntity::cases())
            ->reject(fn (CrmEntity $entity): bool => $entity === $target)
            ->flatMap(fn (CrmEntity $entity): array => $this->idsInWorkspace($entity->model(), $ids))
            ->all();

        return array_values(array_intersect($ids, $found));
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
