<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\CustomAttribute;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CustomAttributeType;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\CustomAttributeSettingsSchema;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\ReportsSkippedRecords;
use Relaticle\Chat\Tools\Concerns\RequiresWorkspaceCapability;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Facades\Entities;

final class CreateCustomAttributeTool implements Tool
{
    use LimitsPlanSteps;
    use ReportsSkippedRecords;
    use RequiresWorkspaceCapability;
    use WithConversationContext;

    public function name(): string
    {
        return 'CreateCustomAttributeTool';
    }

    public function description(): string
    {
        return 'Propose creating one or more custom attribute definitions on CRM entities, all in one proposal. Field names and codes must be unique per entity, so check ListCustomAttributesTool first. Admin-only: returns an error for members and viewers. Returns a proposal for user approval.';
    }

    public function schema(JsonSchema $schema): array
    {
        $allowedTypes = implode(', ', CustomAttributeDefinitionValidator::creatableTypes());
        $lookupTypes = implode(', ', array_keys(Entities::getLookupOptions()));

        return [
            'records' => $schema->array()
                ->items($schema->object([
                    'entity_type' => $schema->string()
                        ->description('The CRM entity to add the field to: company, people, opportunity, task, or note.')
                        ->required(),
                    'name' => $schema->string()
                        ->description('The display name for the field (e.g. "Industry", "Priority"). Max 50 characters, and must not match an existing field on the same entity.')
                        ->required(),
                    'type' => $schema->string()
                        ->description("The field type. Allowed: {$allowedTypes}. A record field links each record to records of another type and needs lookup_type.")
                        ->required(),
                    'code' => $schema->string()
                        ->description('Optional machine-readable code (snake_case). Auto-generated from name if omitted.'),
                    'options' => $schema->array()
                        ->items($schema->object([
                            'name' => $schema->string()->description('The option label.')->required(),
                            'category' => $schema->string()
                                ->enum(array_column(OptionCategory::cases(), 'value'))
                                ->description('Status fields only: what the option means. A status field needs at least one completed option.'),
                        ]))
                        ->description('Required for choice types (select, multi-select, radio, checkbox-list, toggle-buttons, status). Must not be provided for other types.'),
                    'lookup_type' => $schema->string()
                        ->description("Required for a record field, and only there: the record type it links to. One of: {$lookupTypes}."),
                    'settings' => $schema->object()
                        ->description('Optional settings, with the names UpdateCustomAttributeTool accepts. A currency field takes currency_code (ISO 4217, such as EUR), display_type (symbol or code) and decimal_places (0, 2, 3 or 4), for example {"currency_code": "EUR"}. Omit for the defaults: a currency field starts in USD.'),
                ]))
                ->required()
                ->description(
                    'The field definitions to create. Pass ONE item for a single field, or up to '
                    .config('chat.max_batch_size').' items to create them all in ONE proposal (never loop one call per field).',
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
            return (string) json_encode(['error' => 'Provide `records`: a non-empty array of fields to create, each with entity_type, name and type.'], JSON_UNESCAPED_SLASHES);
        }

        $maxBatchSize = (int) config('chat.max_batch_size');

        if (count($records) > $maxBatchSize) {
            return (string) json_encode(['error' => "Too many records: at most {$maxBatchSize} per proposal."], JSON_UNESCAPED_SLASHES);
        }

        $actionRecords = [];
        $items = [];

        /** @var list<array{record: string, reason: string}> $skipped */
        $skipped = [];

        /** @var array<string, int> $proposedPerEntity */
        $proposedPerEntity = [];

        /** @var array<string, true> $proposedNames */
        $proposedNames = [];

        /** @var array<string, bool> $explicitByCode */
        $explicitByCode = [];

        foreach (array_values($records) as $index => $record) {
            if (! is_array($record)) {
                return (string) json_encode(['error' => "records[{$index}] must be an object."], JSON_UNESCAPED_SLASHES);
            }

            $entityType = is_string($record['entity_type'] ?? null) ? $record['entity_type'] : '';

            try {
                $validated = CustomAttributeDefinitionValidator::forCreate(
                    $user,
                    Arr::only($record, ['entity_type', 'name', 'type', 'code', 'options', 'lookup_type', 'settings']),
                    $proposedPerEntity[$entityType] ?? 0,
                );
            } catch (ValidationException $exception) {
                $skipped[] = $this->skippedRecord($record, $index, implode(' ', Arr::flatten($exception->errors())));

                continue;
            }

            $name = (string) $validated['name'];
            $nameKey = $entityType.':'.mb_strtolower($name);

            if (isset($proposedNames[$nameKey])) {
                $skipped[] = $this->skippedRecord($record, $index, "A field named \"{$name}\" is already in this batch on {$entityType}.");

                continue;
            }

            $explicitCode = (string) ($validated['code'] ?? '');
            $code = $explicitCode !== '' ? $explicitCode : Str::slug($name, '_');
            $codeKey = $entityType.':'.$code;
            if (isset($explicitByCode[$codeKey]) && ($explicitByCode[$codeKey] || $explicitCode !== '')) {
                $skipped[] = $this->skippedRecord($record, $index, "A field with code \"{$code}\" is already in this batch on {$entityType}.");

                continue;
            }

            $proposedNames[$nameKey] = true;
            $explicitByCode[$codeKey] = $explicitCode !== '';

            $proposedPerEntity[$entityType] = ($proposedPerEntity[$entityType] ?? 0) + 1;
            $actionRecords[] = $this->actionData($validated);
            $items[] = $this->display($validated);
        }

        if ($actionRecords === []) {
            return $this->everyRecordFailedError($skipped);
        }

        $isBatch = count($actionRecords) > 1;

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: CreateCustomAttribute::class,
            operation: PendingActionOperation::Create,
            entityType: ProposalEntity::CustomAttribute,
            actionData: $isBatch ? ['_batch' => true, 'records' => $actionRecords] : $actionRecords[0],
            displayData: $isBatch
                ? [
                    'title' => __('Create Custom Attributes'),
                    'summary' => __('Create :count custom attributes', ['count' => count($items)]),
                    'items' => $items,
                ]
                : $items[0],
            turnId: $this->resolveTurnId(),
        );

        return (string) json_encode(
            $this->withSkippedRecords(PendingActionEnvelope::for($pending, 'CreateCustomAttribute', $pending->action_data), $skipped),
            JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function actionData(array $validated): array
    {
        $code = (string) ($validated['code'] ?? '');
        $options = is_array($validated['options'] ?? null) ? $validated['options'] : [];
        $settings = $this->settings($validated);

        return array_filter([
            'entity_type' => (string) $validated['entity_type'],
            'name' => (string) $validated['name'],
            'type' => (string) $validated['type'],
            'code' => $code !== '' ? $code : null,
            'lookup_type' => $validated['lookup_type'] ?? null,
            'options' => $options !== [] ? $options : null,
            'settings' => $settings !== [] ? $settings : null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function display(array $validated): array
    {
        $entityType = (string) $validated['entity_type'];
        $name = (string) $validated['name'];
        $type = (string) $validated['type'];
        $code = (string) ($validated['code'] ?? '');
        $optionNames = array_column(is_array($validated['options'] ?? null) ? $validated['options'] : [], 'name');

        $typeLabel = CustomAttributesType::getFieldType($type)->label ?? $type;

        $fields = [
            ['label' => __('Record type'), 'value' => Str::ucfirst(ProposalEntity::from($entityType)->inlineName()), 'group' => Str::ucfirst(ProposalEntity::from($entityType)->plural(2))],
            ['label' => __('Name'), 'value' => $name],
            ['label' => __('Type'), 'value' => $typeLabel, 'icon' => CustomAttributeType::from($type)->iconPath()],
        ];

        if ($code !== '') {
            $fields[] = ['label' => __('Code'), 'value' => $code];
        }

        if (isset($validated['lookup_type'])) {
            $fields[] = ['label' => __('Links to'), 'value' => Entities::getLookupOptions()[$validated['lookup_type']] ?? $validated['lookup_type']];
        }

        if ($optionNames !== []) {
            $fields[] = ['label' => __('Options'), 'value' => implode(', ', $optionNames)];
        }

        foreach ($this->settings($validated) as $key => $value) {
            $fields[] = ['label' => CustomAttributeSettingsSchema::label($key), 'value' => CustomAttributeSettingsSchema::displayValue($key, $value)];
        }

        $replace = ['name' => $name, 'type' => $typeLabel, 'entity' => ProposalEntity::from($entityType)->plural(2), 'options' => implode(', ', $optionNames)];

        return [
            'title' => ProposalEntity::CustomAttribute->createTitle(),
            'summary' => $optionNames === []
                ? __('Create ":name" (:type) on :entity', $replace)
                : __('Create ":name" (:type) on :entity with options: :options', $replace),
            'fields' => $fields,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function settings(array $validated): array
    {
        return CustomAttributeSettingsSchema::withTypeDefaults(
            (string) $validated['type'],
            is_array($validated['settings'] ?? null) ? $validated['settings'] : [],
        );
    }
}
