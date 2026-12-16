<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\SavedView;

use App\Enums\CrmEntity;
use App\Enums\PeriodUnit;
use App\Enums\SavedViewType;
use App\Models\SavedView;
use App\Models\User;
use App\Support\CustomAttributeOptionPlan;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\ArrayType;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Actions\CreateSavedViewFromRules;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\Tools\SavedViewRules;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Support\RecordChipRenderer;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\ReportsSkippedRecords;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;

final class CreateSavedViewTool implements Tool
{
    use LimitsPlanSteps;
    use ReportsSkippedRecords;
    use WithConversationContext;

    public function name(): string
    {
        return 'CreateSavedViewTool';
    }

    public function description(): string
    {
        return 'Propose creating one or more saved views for the current user: a named table or board on one record type, with filter rules. '
            .'Use it when the user asks to build, save or set up a view, such as one view per pipeline. A saved view is personal: only the user who approves it sees it. '
            .'Call ListSavedViewsTool with the entity_type first for the fields, conditions and option labels a view accepts. Use "@me" for "my" or "mine", so the view follows whoever opens it. '
            .'Columns, sorting and grouping are set on the view itself after it exists. Once approved, link the view by its name with the url <resolved_actions> gives it. '
            .'Returns a proposal for user approval.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'records' => $schema->array()
                ->items($schema->object([
                    'entity_type' => $schema->string()
                        ->enum(array_column(CrmEntity::cases(), 'value'))
                        ->description('The record type the view lists: company, people, opportunity, task or note.')
                        ->required(),
                    'name' => $schema->string()
                        ->description('The view name, unique among this user\'s views on that record type.')
                        ->required(),
                    'type' => $schema->string()
                        ->enum(array_column(SavedViewType::cases(), 'value'))
                        ->description('table, or board for a column per stage (opportunities) or status (tasks). Default table.'),
                    'filters' => self::filtersSchema($schema)
                        ->description('Filter rules, all of which must match. Omit for a view with no filters.'),
                ]))
                ->required()
                ->description('The views to create. Pass every view the user asked for in ONE call, up to '.config('chat.max_batch_size').'.'),
        ];
    }

    public static function filtersSchema(JsonSchema $schema): ArrayType
    {
        return $schema->array()->items($schema->object([
            'field' => $schema->string()->description('A `field` from ListSavedViewsTool, such as "custom_attributes.pipeline" or "assignees".')->required(),
            'condition' => $schema->string()->description('One of that field\'s `conditions`, such as "is_any_of" or "in_the_past".')->required(),
            'value' => $schema->anyOf([
                $schema->string(),
                $schema->number(),
                $schema->array()->items($schema->string()),
                $schema->object(['amount' => $schema->integer(), 'unit' => $schema->string()->enum(array_column(PeriodUnit::cases(), 'value'))]),
            ])->description('Omit for is_empty, is_not_empty, is_checked and is_not_checked. A list for is_any_of, is_none_of, has_any_of and has_none_of: option labels, record ids, or "@me" for whoever opens the view. {"amount": 14, "unit": "days"} for in_the_past and in_the_next, {"unit": "months"} for this. A date as YYYY-MM-DD or "@today", a number, or a text otherwise.'),
        ]));
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();

        $planLimitError = $this->planStepLimitError();

        if ($planLimitError !== null) {
            return (string) json_encode(['error' => $planLimitError], JSON_UNESCAPED_SLASHES);
        }

        $records = $request['records'] ?? null;

        if (! is_array($records) || $records === []) {
            return (string) json_encode(['error' => 'Provide `records`: a non-empty array of views, each with entity_type and name.'], JSON_UNESCAPED_SLASHES);
        }

        $maxBatchSize = (int) config('chat.max_batch_size');

        if (count($records) > $maxBatchSize) {
            return (string) json_encode(['error' => "Too many records: at most {$maxBatchSize} per proposal."], JSON_UNESCAPED_SLASHES);
        }

        $checked = $this->checkedRecords($user, array_values($records));

        if (is_string($checked)) {
            return $checked;
        }

        [$actionRecords, $items, $skipped] = $checked;

        if ($actionRecords === []) {
            return $this->everyRecordFailedError($skipped);
        }

        $isBatch = count($actionRecords) > 1;

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: CreateSavedViewFromRules::class,
            operation: PendingActionOperation::Create,
            entityType: ProposalEntity::SavedView,
            actionData: $isBatch ? ['_batch' => true, 'records' => $actionRecords] : $actionRecords[0],
            displayData: $isBatch
                ? [
                    'title' => ProposalEntity::SavedView->batchTitle(PendingActionOperation::Create, count($items)),
                    'summary' => ProposalEntity::SavedView->batchSummary(PendingActionOperation::Create, count($items)),
                    'record_type' => count(array_unique(array_column($items, 'record_type'))) === 1 ? $items[0]['record_type'] : ProposalEntity::SavedView->value,
                    'items' => $items,
                ]
                : $items[0],
            turnId: $this->resolveTurnId(),
        );

        return (string) json_encode(
            $this->withSkippedRecords(PendingActionEnvelope::for($pending, 'CreateSavedView', $pending->action_data), $skipped),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  list<mixed>  $records
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>, list<array{record: string, reason: string}>}|string
     */
    private function checkedRecords(User $user, array $records): array|string
    {
        $actionRecords = [];
        $items = [];
        $skipped = [];
        $proposedNames = [];

        foreach ($records as $index => $record) {
            if (! is_array($record)) {
                return (string) json_encode(['error' => "records[{$index}] must be an object."], JSON_UNESCAPED_SLASHES);
            }

            $checked = $this->checked($user, $record, $proposedNames);

            if (is_string($checked)) {
                $skipped[] = $this->skippedRecord($record, $index, $checked);

                continue;
            }

            $proposedNames[$checked['entity_type'].':'.mb_strtolower($checked['name'])] = true;
            $actionRecords[] = $checked;
            $items[] = $this->display($user, $checked);
        }

        return [$actionRecords, $items, $skipped];
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @param  array<string, true>  $proposedNames
     * @return array{entity_type: string, name: string, type: string, filters: list<array<string, mixed>>}|string
     */
    private function checked(User $user, array $record, array $proposedNames): array|string
    {
        $entity = CrmEntity::tryFrom(is_string($record['entity_type'] ?? null) ? $record['entity_type'] : '');

        if (! $entity instanceof CrmEntity) {
            return 'entity_type must be one of: '.implode(', ', array_column(CrmEntity::cases(), 'value')).'.';
        }

        $name = is_string($record['name'] ?? null) ? trim($record['name']) : '';

        if ($name === '' || mb_strlen($name) > SavedView::NAME_MAX_LENGTH) {
            return 'A view needs a name of at most '.SavedView::NAME_MAX_LENGTH.' characters.';
        }

        $taken = isset($proposedNames[$entity->value.':'.mb_strtolower($name)])
            || SavedView::query()->named($user, (string) $user->currentWorkspace->getKey(), $entity, $name)->exists();

        if ($taken) {
            return "The user already has a {$entity->value} view named \"{$name}\". Pick another name, or change that view with UpdateSavedViewTool.";
        }

        $type = SavedViewType::tryFrom(is_string($record['type'] ?? null) ? $record['type'] : SavedViewType::Table->value);

        if (! $type instanceof SavedViewType) {
            return 'type must be table or board.';
        }

        if ($type === SavedViewType::Board && $entity->boardFieldCode() === null) {
            return "Only opportunities and tasks have a board. Make the {$entity->value} view a table.";
        }

        $filters = resolve(SavedViewRules::class)->validate($entity, $user, $record['filters'] ?? []);

        return is_string($filters)
            ? $filters
            : ['entity_type' => $entity->value, 'name' => $name, 'type' => $type->value, 'filters' => $filters];
    }

    /**
     * @param  array{entity_type: string, name: string, type: string, filters: list<array<string, mixed>>}  $data
     * @return array<string, mixed>
     */
    private function display(User $user, array $data): array
    {
        $entity = CrmEntity::from($data['entity_type']);
        $type = SavedViewType::from($data['type']);
        $filters = resolve(SavedViewRules::class)->describe($entity, $user, $data['filters']);

        return [
            'title' => ProposalEntity::SavedView->createTitle(),
            'name' => $data['name'],
            'summary' => ProposalEntity::SavedView->createSummary($data['name']),
            'record_type' => RecordChipRenderer::savedViewType($type),
            'fields' => [
                ProposalEntity::from($entity->value)->recordTypeRow(),
                ['label' => __('Name'), 'value' => $data['name']],
                ['label' => __('Layout'), 'value' => $type->getLabel()],
                $filters === []
                    ? ['label' => __('Filters'), 'value' => __('None')]
                    : CustomAttributeOptionPlan::listRow(__('Filters'), $filters),
            ],
        ];
    }
}
