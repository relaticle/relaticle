<?php

declare(strict_types=1);

namespace App\Actions\CustomAttributes;

use App\Data\StageOptionSettings;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\WorkspaceCapability;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Task;
use App\Models\User;
use App\Support\ActivityLog\CustomAttributeChangeLog;
use App\Support\CurrentWorkspace;
use App\Support\CustomAttributeOptionPlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\Sequences\Actions\ReconcileTask;
use Relaticle\Sequences\Models\SequenceTask;

final readonly class SetCustomAttributeOptions
{
    private const int CLEAR_CHUNK = 1000;

    public function __construct(private CustomAttributeChangeLog $changeLog) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(User $user, CustomAttribute $field, array $data, bool $capsClears = true, bool $keepsColors = false): CustomAttribute
    {
        abort_unless(
            $user->hasWorkspaceCapability($user->currentWorkspace?->getKey(), WorkspaceCapability::FieldsManage),
            403,
            'Only workspace owners and admins can manage custom attribute definitions.',
        );

        $workspaceId = $user->currentWorkspace->getKey();

        abort_unless((string) $field->tenant_id === (string) $workspaceId, 404);

        resolve(CurrentWorkspace::class)->within($user->currentWorkspace, function () use ($user, $field, $data, $capsClears, $keepsColors): void {
            DB::transaction(function () use ($user, $field, $data, $capsClears, $keepsColors): void {
                $field = CustomAttribute::query()->withoutGlobalScopes()->whereKey($field->getKey())->lock('for no key update')->sole();
                $plan = CustomAttributeOptionPlan::validated($field, $data, $capsClears, $keepsColors);
                $reminders = $this->lockReminders($field, $plan);
                $options = $this->writeOptions($field, $plan);
                $this->enableOptionColors($field, $plan);
                $removed = array_column($plan->removals, 'option');

                // The change log labels moved values from this relation; a reload would read the temporary names.
                $field->setRelation('options', new EloquentCollection([...$options, ...$removed]));

                foreach ($plan->removals as $removal) {
                    if ($removal['replacement'] !== null) {
                        $this->moveValues($field, $removal['option'], $options[$removal['replacement']]);
                    }

                    if ($removal['clears']) {
                        $this->clearValues($field, $removal['option']);
                    }

                    $this->assertUnused($field, $removal['option']);

                    $removal['option']->delete();
                }

                // Sort orders and temporary names bypass option events, which are what clear the schema caches.
                $field->touch();

                foreach ($reminders as $task) {
                    resolve(ReconcileTask::class)->execute($user, $task);
                }
            });
        });

        return $field->refresh()->load('options');
    }

    /** @return array<int, Task> */
    private function lockReminders(CustomAttribute $field, CustomAttributeOptionPlan $plan): array
    {
        if ($field->entity_type !== CrmEntity::Task->value || $field->code !== TaskField::STATUS->value) {
            return [];
        }

        $changed = array_column($plan->removals, 'option');
        foreach ($plan->targets as $target) {
            if ($target['option'] && $target['category'] !== $target['option']->settings->category) {
                $changed[] = $target['option'];
            }
        }
        if ($changed === []) {
            return [];
        }

        // A reminder can enter a changed option until its enrollment is locked, so every open one is locked before reading who holds one.
        $open = Task::query()
            ->whereHas('sequenceTask', static fn (Builder $links): Builder => $links->whereNull('closed_at')->orWhere('cancellation_pending', true))
            ->orderBy('id')
            ->get();
        foreach ($open as $task) {
            SequenceTask::lockForEdit($task);
        }

        $values = CustomAttributeValue::query()->where('custom_attribute_id', $field->getKey())
            ->where('entity_type', $field->entity_type)->whereIn($field->getValueColumn(), array_column($changed, 'id'));

        return Task::query()->whereKey($open->modelKeys())->whereIn('id', $values->select('entity_id'))
            ->orderBy('id')->lockForUpdate()->get()->all();
    }

    private function assertUnused(CustomAttribute $field, CustomAttributeOption $option): void
    {
        if (! CustomAttributeValue::query()->holdingOption($field, (string) $option->getKey())->exists()) {
            return;
        }

        throw ValidationException::withMessages([
            'options' => __('Records still use ":name", so it cannot be removed.', ['name' => $option->name]),
        ]);
    }

    /**
     * @return list<CustomAttributeOption>
     */
    private function writeOptions(CustomAttribute $field, CustomAttributeOptionPlan $plan): array
    {
        $this->freeTargetNames($plan);

        $options = [];

        foreach ($plan->targets as $index => $target) {
            $sortOrder = $index + 1;
            $option = $target['option'];

            if (! $option instanceof CustomAttributeOption) {
                $options[] = CustomAttributeOption::query()->create([
                    (string) config('custom-attributes.database.column_names.tenant_foreign_key') => $field->tenant_id,
                    'custom_attribute_id' => $field->getKey(),
                    'name' => $target['name'],
                    'sort_order' => $sortOrder,
                    'settings' => new StageOptionSettings(color: $target['color'], celebrate: $target['celebrate'], category: $target['category']),
                ]);

                continue;
            }

            $changes = array_filter([
                'name' => $option->name !== $target['name'] ? $target['name'] : null,
                'settings' => $this->mergedSettings($option, $target),
            ]);

            if ($changes !== []) {
                $option->update($changes);
            }

            if ($option->sort_order !== $sortOrder) {
                CustomAttributeOption::query()->withoutGlobalScopes()->whereKey($option->getKey())->update(['sort_order' => $sortOrder]);
            }

            $options[] = $option;
        }

        return $options;
    }

    /**
     * @param  array{color: ?string, celebrate: ?bool, category: ?OptionCategory}  $target
     */
    private function mergedSettings(CustomAttributeOption $option, array $target): ?StageOptionSettings
    {
        $changes = array_filter([
            'color' => $target['color'] !== null && $target['color'] !== $option->settings->color ? $target['color'] : null,
            'celebrate' => $target['celebrate'] !== null && $target['celebrate'] !== $option->celebrates() ? $target['celebrate'] : null,
        ], static fn (mixed $value): bool => $value !== null);

        if ($target['category'] !== $option->settings->category) {
            $changes['category'] = $target['category'];
        }

        return $changes === [] ? null : StageOptionSettings::from([...$option->settings->toArray(), ...$changes]);
    }

    private function enableOptionColors(CustomAttribute $field, CustomAttributeOptionPlan $plan): void
    {
        if (! $plan->enablesColors) {
            return;
        }

        $settings = $field->settings;
        $settings->enable_option_colors = true;
        $field->update(['settings' => $settings]);
    }

    private function freeTargetNames(CustomAttributeOptionPlan $plan): void
    {
        $targetNames = array_column($plan->targets, 'name');
        $holders = array_column($plan->removals, 'option');

        foreach ($plan->targets as $target) {
            if ($target['option'] instanceof CustomAttributeOption && $target['option']->name !== $target['name']) {
                $holders[] = $target['option'];
            }
        }

        foreach ($holders as $option) {
            if (! in_array($option->name, $targetNames, true)) {
                continue;
            }

            // A query update keeps the model's name in memory, so the rename that follows logs the real old name.
            CustomAttributeOption::query()->withoutGlobalScopes()->whereKey($option->getKey())->update(['name' => "renaming-{$option->getKey()}"]);
        }
    }

    private function moveValues(CustomAttribute $field, CustomAttributeOption $from, CustomAttributeOption $to): void
    {
        $fromId = (string) $from->getKey();
        $toId = (string) $to->getKey();
        $column = $field->getValueColumn();

        CustomAttributeValue::query()
            ->holdingOption($field, $fromId)
            ->with(['entity' => function (MorphTo $entity): void {
                $entity->withTrashed();
            }])
            ->eachById(function (CustomAttributeValue $value) use ($field, $column, $fromId, $toId): void {
                $value->setRelation('customAttribute', $field);
                $value->setAttribute($column, $column === 'json_value'
                    ? collect($value->json_value)
                        ->map(fn (mixed $id): string => (string) $id === $fromId ? $toId : (string) $id)
                        ->unique()
                        ->values()
                    : $toId);

                $value->save();
            });
    }

    private function clearValues(CustomAttribute $field, CustomAttributeOption $option): void
    {
        $optionId = (string) $option->getKey();
        $column = $field->getValueColumn();

        CustomAttributeValue::query()
            ->holdingOption($field, $optionId)
            ->with(['entity' => function (MorphTo $entity): void {
                $entity->withTrashed();
            }])
            ->chunkById(self::CLEAR_CHUNK, function (EloquentCollection $values) use ($field, $column, $optionId): void {
                $cleared = $this->clearColumn(array_values($values->modelKeys()), $column, $optionId);

                $this->changeLog->recordMany($field, $values
                    ->filter(fn (CustomAttributeValue $value): bool => in_array((string) $value->getKey(), $cleared, true))
                    ->map(fn (CustomAttributeValue $value): ?array => $this->clearedChange($value, $column, $optionId))
                    ->filter()
                    ->all());
            });
    }

    /**
     * @return ?array{0: Model, 1: mixed, 2: mixed}
     */
    private function clearedChange(CustomAttributeValue $value, string $column, string $optionId): ?array
    {
        $entity = $value->ownRecord();

        if (! $entity instanceof Model) {
            return null;
        }

        return $column === 'json_value'
            ? [$entity, $value->json_value, collect($value->json_value)->reject(fn (mixed $id): bool => (string) $id === $optionId)->values()]
            : [$entity, $value->getAttribute($column), null];
    }

    /**
     * @param  list<mixed>  $valueIds
     * @return list<string>
     */
    private function clearColumn(array $valueIds, string $column, string $optionId): array
    {
        $table = (new CustomAttributeValue)->getTable();
        $marks = implode(',', array_fill(0, count($valueIds), '?'));

        // Deleting an option is a member's clear, so a value it empties is stamped and stays empty.
        $remaining = "case json_typeof(json_value) when 'array' then coalesce((select json_agg(element) from json_array_elements(json_value) as element where element #>> '{}' <> ?), '[]'::json) else '[]'::json end";
        $rows = $column === 'json_value'
            ? DB::select(
                "update {$table} set json_value = {$remaining}, cleared_at = case when ({$remaining})::jsonb = '[]'::jsonb then ?::timestamp else cleared_at end where id in ({$marks}) and json_value::jsonb @> ?::jsonb returning id",
                [$optionId, $optionId, now()->toDateTimeString(), ...$valueIds, json_encode($optionId)],
            )
            : DB::select("update {$table} set {$column} = null, cleared_at = ? where id in ({$marks}) and {$column} = ? returning id", [now()->toDateTimeString(), ...$valueIds, $optionId]);

        return array_values(array_map(fn (object $row): string => (string) data_get($row, 'id'), $rows));
    }
}
