<?php

declare(strict_types=1);

namespace Relaticle\Chat\Tools\SavedView;

use App\Models\SavedView;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Actions\UpdateSavedViewFromRules;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\Tools\SavedViewRules;
use Relaticle\Chat\Support\PendingActionEnvelope;
use Relaticle\Chat\Support\ProposalPayload;
use Relaticle\Chat\Support\RecordChipRenderer;
use Relaticle\Chat\Tools\Concerns\LimitsPlanSteps;
use Relaticle\Chat\Tools\Concerns\WithConversationContext;

final class UpdateSavedViewTool implements Tool
{
    use LimitsPlanSteps;
    use WithConversationContext;

    public function name(): string
    {
        return 'UpdateSavedViewTool';
    }

    public function description(): string
    {
        return 'Propose renaming one or more of the current user\'s saved views, or replacing their filter rules. '
            .'Call ListSavedViewsTool with the entity_type first: it returns each view\'s id and current `filters`. '
            .'`filters` replaces every rule the view has, so resend the rules to keep along with the new ones, and pass [] to remove them all. '
            .'Columns, sorting and grouping are changed on the view itself. Returns a proposal for user approval.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'records' => $schema->array()
                ->items($schema->object([
                    'id' => $schema->string()->description('The view id from ListSavedViewsTool.')->required(),
                    'name' => $schema->string()->description('The new name. Omit to keep the name.'),
                    'filters' => CreateSavedViewTool::filtersSchema($schema)
                        ->description('Every rule the view ends with, all of which must match. Omit to keep its rules.'),
                ]))
                ->required()
                ->description('The views to change. Pass every view in ONE call, up to '.config('chat.max_batch_size').'.'),
        ];
    }

    public function handle(Request $request): string
    {
        /** @var User $user */
        $user = auth()->user();

        $records = $request['records'] ?? null;
        $requestError = $this->requestError($records);

        if ($requestError !== null || ! is_array($records)) {
            return $this->error($requestError ?? '');
        }

        $actionRecords = [];
        $items = [];

        foreach (array_values($records) as $index => $record) {
            $change = is_array($record) ? $this->change($user, $record, $actionRecords) : 'must be an object.';

            if (is_string($change)) {
                return $this->error("records[{$index}]: {$change}");
            }

            $actionRecords[] = $change['data'];
            $items[] = $change['display'];
        }

        $isBatch = count($actionRecords) > 1;

        $pending = resolve(PendingActionService::class)->createProposal(
            user: $user,
            conversationId: $this->resolveConversationId(),
            actionClass: UpdateSavedViewFromRules::class,
            operation: PendingActionOperation::Update,
            entityType: ProposalEntity::SavedView,
            actionData: $isBatch ? ['_batch' => true, 'records' => $actionRecords] : $actionRecords[0],
            displayData: $isBatch
                ? [
                    'title' => ProposalEntity::SavedView->batchTitle(PendingActionOperation::Update, count($items)),
                    'summary' => ProposalEntity::SavedView->batchSummary(PendingActionOperation::Update, count($items)),
                    'record_type' => count(array_unique(array_column($items, 'record_type'))) === 1 ? $items[0]['record_type'] : ProposalEntity::SavedView->value,
                    'items' => $items,
                ]
                : $items[0],
            turnId: $this->resolveTurnId(),
        );

        $publicRecords = array_map(ProposalPayload::withoutMarkers(...), $actionRecords);

        return (string) json_encode(
            PendingActionEnvelope::for($pending, 'UpdateSavedView', $isBatch ? ['_batch' => true, 'records' => $publicRecords] : $publicRecords[0]),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @param  list<array<string, mixed>>  $proposed
     * @return array{data: array<string, mixed>, display: array<string, mixed>}|string
     */
    private function change(User $user, array $record, array $proposed): array|string
    {
        $id = is_string($record['id'] ?? null) ? $record['id'] : '';
        $view = Str::isUlid($id) ? SavedView::query()
            ->whereBelongsTo($user)
            ->where('workspace_id', $user->currentWorkspace->getKey())
            ->find($id) : null;

        if (! $view instanceof SavedView) {
            return "No saved view of yours has the id \"{$id}\". Call ListSavedViewsTool for the ids.";
        }

        if (in_array($view->getKey(), array_column($proposed, '_record_id'), true)) {
            return 'This view is already in the proposal. Put every change to it in one record.';
        }

        $data = ['_record_id' => $view->getKey(), '_model_class' => SavedView::class];
        $rows = [];

        foreach ([$this->renamed($user, $view, $record), $this->refiltered($user, $view, $record)] as $step) {
            if (is_string($step)) {
                return $step;
            }

            if ($step !== null) {
                $data = [...$data, ...$step['data']];
                $rows[] = $step['row'];
            }
        }

        if ($rows === []) {
            return 'Nothing to update. The view already has every value you passed.';
        }

        return [
            'data' => $data,
            'display' => [
                'title' => __('Update Saved View'),
                'name' => $data['name'] ?? $view->name,
                'summary' => __('Update saved view ":name"', ['name' => $view->name]),
                'record_type' => RecordChipRenderer::savedViewType($view->type),
                'fields' => [ProposalEntity::from($view->entity->value)->recordTypeRow(), ...$rows],
            ],
        ];
    }

    private function requestError(mixed $records): ?string
    {
        $maxBatchSize = (int) config('chat.max_batch_size');

        return match (true) {
            $this->planStepLimitError() !== null => $this->planStepLimitError(),
            ! is_array($records) || $records === [] => 'Provide `records`: a non-empty array of views, each with its id.',
            count($records) > $maxBatchSize => "Too many records: at most {$maxBatchSize} per proposal.",
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @return array{data: array<string, mixed>, row: array<string, string>}|string|null
     */
    private function renamed(User $user, SavedView $view, array $record): array|string|null
    {
        if (! array_key_exists('name', $record) || $record['name'] === null) {
            return null;
        }

        $name = is_string($record['name']) ? trim($record['name']) : '';
        $taken = $name !== '' && mb_strtolower($name) !== mb_strtolower($view->name)
            && SavedView::query()->named($user, $view->workspace_id, $view->entity, $name)->exists();

        if ($taken) {
            return "The user already has a view named \"{$name}\" on {$view->entity->value}.";
        }

        if ($name === '' || mb_strlen($name) > SavedView::NAME_MAX_LENGTH) {
            return 'A view needs a name of at most '.SavedView::NAME_MAX_LENGTH.' characters.';
        }

        return $name === $view->name ? null : ['data' => ['name' => $name], 'row' => ['label' => __('Name'), 'old' => $view->name, 'new' => $name]];
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @return array{data: array<string, mixed>, row: array<string, string>}|string|null
     */
    private function refiltered(User $user, SavedView $view, array $record): array|string|null
    {
        if (! array_key_exists('filters', $record) || $record['filters'] === null) {
            return null;
        }

        $rules = resolve(SavedViewRules::class);
        $filters = $rules->validate($view->entity, $user, $record['filters']);
        $current = $this->currentRules($view);

        if (is_string($filters) || $filters === $current) {
            return is_string($filters) ? $filters : null;
        }

        return ['data' => ['filters' => $filters], 'row' => [
            'label' => __('Filters'),
            'old' => $this->readable($rules->describe($view->entity, $user, $current)),
            'new' => $this->readable($rules->describe($view->entity, $user, $filters)),
        ]];
    }

    /** @return list<array<string, mixed>> */
    private function currentRules(SavedView $view): array
    {
        $conditions = $view->state->filters['conditions'] ?? null;

        return is_array($conditions) && is_array($conditions['rules'] ?? null) ? array_values(array_filter($conditions['rules'], is_array(...))) : [];
    }

    /** @param  list<string>  $descriptions */
    private function readable(array $descriptions): string
    {
        return $descriptions === [] ? __('None') : implode('; ', $descriptions);
    }

    private function error(string $message): string
    {
        return (string) json_encode(['error' => $message], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
