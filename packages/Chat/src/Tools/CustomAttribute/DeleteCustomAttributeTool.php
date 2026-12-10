<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\CustomAttribute;

use App\Actions\CustomAttributes\DeleteCustomAttribute;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\User;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\CustomAttributeOptionPlan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\ReportsValidationFailures;
use Relaticle\Chat\Tools\Concerns\RequiresWorkspaceCapability;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;
use Relaticle\Chat\Tools\CustomAttribute\Concerns\ResolvesOwnedCustomAttribute;

final class DeleteCustomAttributeTool implements Tool
{
    use LimitsPlanSteps;
    use ReportsValidationFailures;
    use RequiresWorkspaceCapability;
    use ResolvesOwnedCustomAttribute;
    use WithConversationContext;

    public function name(): string
    {
        return 'DeleteCustomAttributeTool';
    }

    public function description(): string
    {
        return 'Propose permanently deleting custom attribute definitions. Deleting a field also deletes its options and every value records hold for it, and cannot be undone. Owners and admins only. A system-defined field cannot be deleted. An active field that records still hold values for cannot be deleted either: deactivate it first with UpdateCustomAttributeTool, then delete it. Call ListCustomAttributesTool first to get the field\'s code. Returns a proposal for user approval.';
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
                        ->description('The machine code of the custom attribute to delete, as ListCustomAttributesTool returns it (e.g. "industry").')
                        ->required(),
                ]))
                ->required()
                ->description(
                    'The field definitions to delete. Pass ONE item for a single field, or up to '
                    .config('chat.max_batch_size').' items to delete them all in ONE proposal (never loop one call per field).',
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
            return (string) json_encode(['error' => 'Provide `records`: a non-empty array of fields to delete, each with entity_type and code.'], JSON_UNESCAPED_SLASHES);
        }

        $maxBatchSize = (int) config('chat.max_batch_size');

        if (count($records) > $maxBatchSize) {
            return (string) json_encode(['error' => "Too many records: at most {$maxBatchSize} per proposal."], JSON_UNESCAPED_SLASHES);
        }

        $workspaceId = $user->currentWorkspace->getKey();
        $fields = [];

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

            if (isset($fields[$field->getKey()])) {
                return (string) json_encode(['error' => "records[{$index}]: \"{$field->name}\" is already in this proposal."], JSON_UNESCAPED_SLASHES);
            }

            try {
                CustomAttributeDefinitionValidator::forDelete($field);
            } catch (ValidationException $exception) {
                return $this->validationError($exception);
            }

            $fields[$field->getKey()] = $field;
        }

        $fields = array_values($fields);
        $items = array_map($this->displayItem(...), $fields);
        $isBatch = count($fields) > 1;

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: DeleteCustomAttribute::class,
            operation: PendingActionOperation::Delete,
            entityType: ProposalEntity::CustomAttribute,
            actionData: $isBatch
                ? [
                    '_batch' => true,
                    'records' => array_map(fn (CustomAttribute $field): array => [
                        '_record_id' => $field->getKey(),
                        '_model_class' => CustomAttribute::class,
                    ], $fields),
                ]
                : [
                    '_record_ids' => [$fields[0]->getKey()],
                    '_model_class' => CustomAttribute::class,
                ],
            displayData: $isBatch
                ? [
                    'title' => __('Delete Custom Attributes'),
                    'summary' => __('Delete :count custom attributes', ['count' => count($items)]),
                    'items' => $items,
                ]
                : $items[0],
            turnId: $this->resolveTurnId(),
        );

        return (string) json_encode(PendingActionEnvelope::for($pending, 'DeleteCustomAttribute', ['records' => array_map(fn (CustomAttribute $field): array => [
            'entity_type' => $field->entity_type,
            'code' => $field->code,
        ], $fields)]), JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array{title: string, name: string, summary: string, fields: list<array<string, mixed>>}
     */
    private function displayItem(CustomAttribute $field): array
    {
        $holders = CustomAttributeValue::query()->holdingAValue($field)->count();
        $options = $field->options()->get()->each->setRelation('customAttribute', $field)
            ->map(static fn (CustomAttributeOption $option): string => (string) $option->name)->all();

        $rows = [
            ['label' => __('Name'), 'value' => (string) $field->name],
            ProposalEntity::from((string) $field->entity_type)->recordTypeRow(),
            ['label' => __('Values deleted'), 'value' => $holders === 0
                ? __('None. No record holds a value for it.')
                : trans_choice('{1} The value on :count record|[2,*] The values on :count records', $holders, ['count' => Number::format($holders)])],
        ];

        if ($options !== []) {
            $rows[] = CustomAttributeOptionPlan::listRow(__('Options deleted'), $options);
        }

        return [
            'title' => __('Delete Custom Attribute'),
            'name' => (string) $field->name,
            'summary' => __('Delete custom attribute ":name"', ['name' => $field->name]),
            'fields' => $rows,
        ];
    }
}
