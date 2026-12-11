<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\CustomAttribute;

use App\Actions\CustomAttributes\UpdateCustomAttribute;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\CustomAttributeSettingsSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\ReportsValidationFailures;
use Relaticle\Chat\Tools\Concerns\RequiresWorkspaceCapability;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;
use Relaticle\Chat\Tools\CustomAttribute\Concerns\ResolvesOwnedCustomAttribute;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;

final class UpdateCustomAttributeTool implements Tool
{
    use LimitsPlanSteps;
    use ReportsValidationFailures;
    use RequiresWorkspaceCapability;
    use ResolvesOwnedCustomAttribute;
    use WithConversationContext;

    public function name(): string
    {
        return 'UpdateCustomAttributeTool';
    }

    public function description(): string
    {
        return 'Propose renaming a custom attribute, toggling its active status, changing its settings (decimal places, currency, currency display, option colors, multiple values, uniqueness), or changing how many records a record or relationship field holds. Owners and admins only. System-defined fields keep their name and cannot be deactivated, but their settings can change and an inactive one can be reactivated. Call ListCustomAttributesTool first: it returns each field\'s current settings and which ones it accepts. Returns a proposal for user approval.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'records' => $schema->array()
                ->items($schema->object([
                    'entity_type' => $schema->string()
                        ->description('The CRM entity the field belongs to: company, people, opportunity, task, or note.')
                        ->required(),
                    'code' => $schema->string()
                        ->description('The machine code of the custom attribute to update, as shown in the custom_attributes field list for that entity (e.g. "industry").')
                        ->required(),
                    'name' => $schema->string()
                        ->description('The new display name for the field.'),
                    'active' => $schema->boolean()
                        ->description('Set to false to deactivate the field, or true to reactivate it.'),
                    'settings' => $schema->object()
                        ->description('Settings to change, keyed by the names ListCustomAttributesTool returns under `settings` for this field, for example {"decimal_places": 0} to drop cents from a currency field. Only the keys that field accepts are allowed. No setting hides a field: each member shows or hides list columns in their own view, under View settings.'),
                    'relationship' => $schema->object([
                        'cardinality' => $schema->string()
                            ->enum(array_column(RelationshipCardinality::cases(), 'value'))
                            ->description('Record and relationship fields only. How many records each side holds, read from this field\'s record type: many_to_one, one_to_many, one_to_one or many_to_many.'),
                        'allow_multiple' => $schema->boolean()
                            ->description('Record and relationship fields only: true lets each record of this type link to several records, false to one.'),
                        'keep_first' => $schema->boolean()
                            ->description('Required as true when the change lets a side hold fewer records: every record keeps only its first link and the rest are unlinked. Ask the user before passing it.'),
                    ])
                        ->description('Change how many records a record or relationship field holds.'),
                ]))
                ->required()
                ->description(
                    'The field definitions to update. Pass ONE item for a single field, or up to '
                    .config('chat.max_batch_size').' items to update them all in ONE proposal (never loop one call per field).',
                ),
        ];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();

        $capabilityError = $this->capabilityError($user, WorkspaceCapability::FieldsManage);

        if ($capabilityError !== null) {
            return $capabilityError;
        }

        $planLimitError = $this->planStepLimitError();

        if ($planLimitError !== null) {
            return (string) json_encode(['error' => $planLimitError], JSON_UNESCAPED_SLASHES);
        }

        $records = $request['records'] ?? null;

        if (! is_array($records) || $records === []) {
            return (string) json_encode(['error' => 'Provide `records`: a non-empty array of fields to update, each with entity_type and code.'], JSON_UNESCAPED_SLASHES);
        }

        $maxBatchSize = (int) config('chat.max_batch_size');

        if (count($records) > $maxBatchSize) {
            return (string) json_encode(['error' => "Too many records: at most {$maxBatchSize} per proposal."], JSON_UNESCAPED_SLASHES);
        }

        $workspaceId = $user->currentWorkspace->getKey();
        $actionRecords = [];
        $items = [];

        foreach (array_values($records) as $index => $record) {
            if (! is_array($record)) {
                return (string) json_encode(['error' => "records[{$index}] must be an object."], JSON_UNESCAPED_SLASHES);
            }

            $entityType = (string) ($record['entity_type'] ?? '');
            $code = (string) ($record['code'] ?? '');

            if ($entityType === '' || $code === '') {
                return (string) json_encode(['error' => "records[{$index}]: Both entity_type and code are required to identify the field."], JSON_UNESCAPED_SLASHES);
            }

            $field = $this->resolveOwnedCustomAttribute($workspaceId, $entityType, $code);

            if (! $field instanceof CustomAttribute) {
                return (string) json_encode(['error' => "records[{$index}]: No custom attribute with code \"{$code}\" found on {$entityType}."], JSON_UNESCAPED_SLASHES);
            }

            try {
                $validated = CustomAttributeDefinitionValidator::forUpdate($user, $field, array_filter([
                    'name' => $record['name'] ?? null,
                    'active' => $record['active'] ?? null,
                    'settings' => $record['settings'] ?? null,
                    'relationship' => $record['relationship'] ?? null,
                ], fn (mixed $value): bool => $value !== null));
            } catch (ValidationException $exception) {
                return $this->validationError($exception);
            }

            $changes = $this->changes($field, $validated);

            if (is_string($changes)) {
                return (string) json_encode(['error' => "records[{$index}]: {$changes}"], JSON_UNESCAPED_SLASHES);
            }

            if ($changes['fields'] === []) {
                return (string) json_encode(['error' => "records[{$index}]: Nothing to update. The field already has every value you passed."], JSON_UNESCAPED_SLASHES);
            }

            $actionRecords[] = ['_record_id' => $field->getKey(), '_model_class' => CustomAttribute::class, ...$changes['data']];
            $items[] = $this->displayItem($field, ProposalEntity::from($entityType), $changes['data']['name'] ?? null, $changes['fields']);
        }

        $isBatch = count($actionRecords) > 1;

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: UpdateCustomAttribute::class,
            operation: PendingActionOperation::Update,
            entityType: ProposalEntity::CustomAttribute,
            actionData: $isBatch ? ['_batch' => true, 'records' => $actionRecords] : $actionRecords[0],
            displayData: $isBatch
                ? [
                    'title' => __('Update Custom Attributes'),
                    'summary' => __('Update :count custom attributes', ['count' => count($items)]),
                    'items' => $items,
                ]
                : $items[0],
            turnId: $this->resolveTurnId(),
        );

        $publicRecords = array_map(ProposalPayload::withoutMarkers(...), $actionRecords);

        return (string) json_encode(
            PendingActionEnvelope::for($pending, 'UpdateCustomAttribute', $isBatch ? ['_batch' => true, 'records' => $publicRecords] : $publicRecords[0]),
            JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * @param  list<array<string, string>>  $displayFields
     * @return array{title: string, name: string, summary: string, fields: list<array<string, string>>}
     */
    private function displayItem(CustomAttribute $field, ProposalEntity $entity, ?string $newName, array $displayFields): array
    {
        return [
            'title' => __('Update Custom Attribute'),
            'name' => $newName ?? (string) $field->name,
            'summary' => __('Update custom attribute ":name"', ['name' => $field->name]),
            'fields' => [$entity->recordTypeRow(), ...$displayFields],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{data: array{name?: string, active?: bool, settings?: array<string, mixed>, relationship?: array<string, mixed>}, fields: list<array{label: string, old: string, new: string}>}|string
     */
    private function changes(CustomAttribute $field, array $validated): array|string
    {
        $data = [];
        $fields = [];

        if (isset($validated['name'])) {
            $data['name'] = (string) $validated['name'];
            $fields[] = ['label' => __('Name'), 'old' => $field->name, 'new' => $data['name']];
        }

        if (isset($validated['active']) && (bool) $validated['active'] !== (bool) $field->active) {
            $data['active'] = (bool) $validated['active'];
            $fields[] = [
                'label' => __('Active'),
                'old' => $field->active ? __('Yes') : __('No'),
                'new' => $data['active'] ? __('Yes') : __('No'),
            ];
        }

        $currentSettings = CustomAttributeSettingsSchema::values($field);

        foreach (is_array($validated['settings'] ?? null) ? $validated['settings'] : [] as $key => $value) {
            if (($currentSettings[$key] ?? null) === $value) {
                continue;
            }

            $data['settings'][$key] = $value;
            $fields[] = [
                'label' => CustomAttributeSettingsSchema::label($key),
                'old' => CustomAttributeSettingsSchema::displayValue($key, $currentSettings[$key] ?? null),
                'new' => CustomAttributeSettingsSchema::displayValue($key, $value),
            ];
        }

        $resize = $this->resize($field, is_array($validated['relationship'] ?? null) ? $validated['relationship'] : []);

        if (is_array($resize)) {
            $data['relationship'] = $resize['relationship'];
            array_push($fields, ...$resize['fields']);
        }

        return is_string($resize) ? $resize : ['data' => $data, 'fields' => $fields];
    }

    /**
     * @param  array{cardinality?: ?string, allow_multiple?: ?bool, keep_first?: ?bool}  $relationship
     * @return array{relationship: array<string, mixed>, fields: list<array{label: string, old: string, new: string}>}|string|null
     */
    private function resize(CustomAttribute $field, array $relationship): array|string|null
    {
        $definition = $field->relationshipDefinition();

        if ($relationship === [] || ! $definition instanceof CustomAttributeRelationship) {
            return null;
        }

        $current = $definition->orientCardinality($field, $definition->cardinality);
        $target = match (true) {
            filled($relationship['cardinality'] ?? null) => RelationshipCardinality::from((string) $relationship['cardinality']),
            isset($relationship['allow_multiple']) => $current->fromSideHolds($relationship['allow_multiple']),
            default => $current,
        };

        if ($target === $current) {
            return null;
        }

        $keepFirst = ($relationship['keep_first'] ?? false) === true;

        if ($current->narrows($target) && ! $keepFirst) {
            return "Changing \"{$field->name}\" from {$current->value} to {$target->value} unlinks every record but the first on the side that holds fewer. Tell the user, and pass relationship.keep_first as true only once they agree.";
        }

        $fields = [[
            'label' => __('custom-attributes::custom-attributes.field.form.record.cardinality'),
            'old' => $current->getLabel(),
            'new' => $target->getLabel(),
        ]];

        if ($keepFirst) {
            $fields[] = ['label' => __('custom-attributes::custom-attributes.field.form.record.keep_first'), 'old' => __('No'), 'new' => __('Yes')];
        }

        return [
            'relationship' => ['cardinality' => $target->value, ...$keepFirst ? ['keep_first' => true] : []],
            'fields' => $fields,
        ];
    }
}
