<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services\Tools;

use App\Models\CustomAttribute;
use App\Models\User;
use App\Queries\ViewerZone;
use App\Rules\ValidCustomAttributes;
use App\Support\CustomAttributes\CustomAttributeInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;

final readonly class CustomAttributesRequestValidator
{
    public function __construct(
        private CustomAttributeInput $input,
        private PlanReferenceValidator $planReferences,
    ) {}

    /**
     * @param  string|int|null  $ignoreEntityId  the record being updated, excluded from unique-value checks
     * @param  Collection<string, CustomAttribute>|null  $definitions
     */
    public function validate(User $user, string $entityType, mixed $rawCustomAttributes, string|int|null $ignoreEntityId = null, ?ViewerZone $viewerZone = null, ?Collection $definitions = null, ?string $conversationId = null, ?string $turnId = null): CustomAttributesValidationResult
    {
        $rawCustomAttributes = is_array($rawCustomAttributes) ? $rawCustomAttributes : [];

        if ($rawCustomAttributes === []) {
            return new CustomAttributesValidationResult(cleanFields: [], error: null);
        }

        $workspaceId = $user->currentWorkspace->getKey();

        try {
            $clean = $this->input->normalize($workspaceId, $entityType, $rawCustomAttributes, $viewerZone, $definitions);
        } catch (ValidationException $exception) {
            return new CustomAttributesValidationResult(
                cleanFields: [],
                error: $this->keyedMessages($exception->validator->errors()),
            );
        }

        $codes = array_map(strval(...), array_keys($clean));
        $fields = $definitions instanceof Collection
            ? $definitions->intersectByKeys(array_flip($codes))->values()
            : $this->loadFields($workspaceId, $entityType, $codes);

        $referenceError = $this->planReferenceError($user, $clean, $fields, $conversationId, $turnId);

        if ($referenceError !== null) {
            return new CustomAttributesValidationResult(cleanFields: [], error: $referenceError);
        }

        $rules = new ValidCustomAttributes($workspaceId, $entityType, ignoreEntityId: $ignoreEntityId, definitions: $definitions)
            ->toRules($clean);

        // A reference stands for a record no step has created yet, so the field rules,
        // which ask the database what a value points at, are run without it. It is put
        // back into the stored payload: approval resolves it to the real id.
        $validator = Validator::make(['custom_attributes' => $this->withoutPlanReferences($clean, $fields)], $rules);

        if ($validator->fails()) {
            return new CustomAttributesValidationResult(
                cleanFields: [],
                error: 'custom_attributes validation failed: '.$this->keyedMessages($validator->errors()),
            );
        }

        return new CustomAttributesValidationResult(cleanFields: $clean, error: null);
    }

    // The assistant retries by field code, so the key has to survive into the message.
    private function keyedMessages(MessageBag $errors): string
    {
        return collect($errors->messages())
            ->flatMap(fn (array $messages, string $key): array => array_map(
                fn (string $message): string => "{$key}: {$message}",
                $messages,
            ))
            ->implode('; ');
    }

    /**
     * @param  array<int, string>  $codes
     * @return Collection<int, CustomAttribute>
     */
    private function loadFields(string $workspaceId, string $entityType, array $codes): Collection
    {
        if ($codes === []) {
            return new Collection;
        }

        /** @var Collection<int, CustomAttribute> */
        return CustomAttribute::query()
            ->where('tenant_id', $workspaceId)
            ->where('entity_type', $entityType)
            ->active()
            ->whereIn('code', $codes)
            ->withRelationshipDefinition()
            ->get();
    }

    /**
     * A link field may hold `$ref:<pending_action_id>` where a record proposed earlier in
     * this turn will be. It is checked exactly as a native foreign key is: same turn, a
     * still-pending create, of the entity this field points at.
     *
     * @param  array<string, mixed>  $fieldsPayload
     * @param  Collection<int, CustomAttribute>  $fields
     */
    private function planReferenceError(User $user, array $fieldsPayload, Collection $fields, ?string $conversationId, ?string $turnId): ?string
    {
        $byCode = $fields->keyBy('code');

        foreach ($fieldsPayload as $code => $value) {
            $field = $byCode->get((string) $code);

            if (! $field instanceof CustomAttribute) {
                continue;
            }

            $definition = $field->relationshipDefinition();

            if (! $definition instanceof CustomAttributeRelationship) {
                continue;
            }

            $modelClass = Relation::getMorphedModel($definition->farEnd($field)->entityType);

            if ($modelClass === null || ! is_subclass_of($modelClass, Model::class)) {
                return "custom_attributes.{$code} points at a record type this workspace does not have.";
            }

            foreach ($this->references($value) as $reference) {
                $error = $this->planReferences->error($user, $reference, $modelClass, $conversationId, $turnId);

                if ($error !== null) {
                    return "custom_attributes.{$code}: {$error}";
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $fieldsPayload
     * @param  Collection<int, CustomAttribute>  $fields
     * @return array<string, mixed>
     */
    private function withoutPlanReferences(array $fieldsPayload, Collection $fields): array
    {
        $byCode = $fields->keyBy('code');

        foreach ($fieldsPayload as $code => $value) {
            $field = $byCode->get((string) $code);

            if (! $field instanceof CustomAttribute || ! $field->relationshipDefinition() instanceof CustomAttributeRelationship) {
                continue;
            }

            if ($this->references($value) === []) {
                continue;
            }

            $kept = array_values(array_filter(
                RecordLinkPayload::fromValue($value)->ids,
                static fn (mixed $id): bool => ! PlanReference::is($id),
            ));

            $fieldsPayload[$code] = is_array($value) && array_key_exists('ids', $value)
                ? [...$value, 'ids' => $kept]
                : $kept;
        }

        return $fieldsPayload;
    }

    /**
     * @return list<string>
     */
    private function references(mixed $value): array
    {
        return array_values(array_filter(
            array_map(strval(...), RecordLinkPayload::fromValue($value)->ids),
            PlanReference::is(...),
        ));
    }
}
