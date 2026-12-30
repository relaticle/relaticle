<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Data\TableStateData;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Data\RowGroup;
use App\Domain\Records\Data\TableColumn;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Enums\FilterCondition;
use App\Enums\PeriodUnit;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\SavedView;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Services\FilterBar\FilterField;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Services\FilterBar\FilterRuleDisplay;
use App\Services\FilterBar\FilterRules;
use App\Support\ColumnWidth;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\IconPath;
use App\Support\PageLinks;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\ValueAction;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Enrichment\AutofillRuns;
use RuntimeException;

final readonly class RecordTableProps
{
    public function __construct(
        private RecordTable $table,
        private RecordTableQuery $query,
        private RecordCells $cells,
        private AutofillRuns $autofill,
        private TaskTicks $ticks,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function table(CrmEntity $entity, User $user, Workspace $workspace, OpenedTable $opened): array
    {
        $state = $opened->state;
        $rules = $state->filters['conditions']['rules'];
        $described = FilterRuleDisplay::describe($rules, $this->table->catalog($entity, $user, $workspace, $state->labels), $user);

        return [
            'columns' => array_map(fn (array $item): array => $this->column($item['column'], $item['shown'], $state->labels), $opened->columns),
            'sort' => $state->sort,
            'rules' => array_map(static fn (array $rule, array $described): array => [...$rule, ...$described], $rules, $described),
            'deleted' => FilterRules::deletedMode($state->filters['trashed']['value']),
            'grouping' => $state->grouping,
            'perPage' => $state->perPage,
            'widths' => (object) $state->widths,
            'labels' => (object) $state->labels,
            'pinned' => $state->pinned,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rows(CrmEntity $entity, User $user, Workspace $workspace, OpenedTable $opened, int $page): array
    {
        $shown = array_values($opened->shownColumns());
        $asked = $this->table->rows($entity, $user, $workspace, $opened, $page);
        $found = $this->query->paginate($entity, $user, $workspace, $asked);
        $records = $found->getCollection()->whereInstanceOf([Company::class, People::class, Opportunity::class, Task::class])->values();

        return [
            'data' => $this->cells->rows($entity, $workspace, $records, $shown, $user->effectiveTimezone()),
            'groups' => $asked->group instanceof RowGroup ? $records->map(fn (Company|People|Opportunity|Task $record): string => $this->cells->group($record, $asked->group->column))->all() : null,
            'ticks' => $entity === CrmEntity::Task ? $this->ticks->of($workspace, $records) : null,
            'palettes' => (object) $this->cells->palettes($shown),
            ...PageLinks::of($found),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fields(CrmEntity $entity, User $user, Workspace $workspace, OpenedTable $opened): array
    {
        return array_values(array_map(fn (FilterField $field): array => [
            'key' => $field->key,
            'label' => $field->label,
            'icon' => $this->iconPath($field->icon),
            'kind' => $field->kind->value,
            'options' => $field->offeredOptions($user),
            'conditions' => array_map(static fn (FilterCondition $condition): array => [
                'value' => $condition->value,
                'label' => $condition->label(),
                'takesValue' => $condition->takesValue(),
                'shape' => $condition->valueShape($field->kind),
            ], $field->conditions()),
        ], $this->table->catalog($entity, $user, $workspace, $opened->state->labels)));
    }

    /**
     * @return list<array{key: string, label: string, icon: string}>
     */
    public function groups(CrmEntity $entity, Workspace $workspace): array
    {
        $groups = $this->table->groups($entity, $workspace);

        return array_map(fn (string $key, TableColumn $column): array => ['key' => $key, 'label' => $column->label, 'icon' => $this->iconPath($column->icon)], array_keys($groups), $groups);
    }

    /**
     * @return array{width: array{min: int, max: int}, label: int, perPage: list<int>, attributeName: int, attributeOptions: int}
     */
    public function limits(): array
    {
        return [
            'width' => ['min' => ColumnWidth::MIN, 'max' => ColumnWidth::MAX],
            'label' => TableStateData::LABEL_MAX_LENGTH,
            'perPage' => RecordTable::PAGE_SIZES,
            'attributeName' => CustomAttributeDefinitionValidator::NAME_MAX_LENGTH,
            'attributeOptions' => CustomAttributeDefinitionValidator::maxOptions(),
        ];
    }

    /**
     * @return list<array{value: string, label: string, singular: string, thisPeriod: string, max: int}>
     */
    public function periodUnits(): array
    {
        return array_map(static fn (PeriodUnit $unit): array => [
            'value' => $unit->value,
            'label' => __("filament/panel.tables.filters.units.{$unit->value}"),
            'singular' => __("filament/panel.tables.filters.this_unit.{$unit->value}"),
            'thisPeriod' => __("filament/panel.tables.filters.this_period.{$unit->value}"),
            'max' => $unit->maxAmount(),
        ], PeriodUnit::cases());
    }

    /**
     * @return list<array{name: string, label: string, question?: array{title: string, submit: string}}>
     */
    public function bulkActions(RecordPage $records, User $user, Workspace $workspace): array
    {
        $entity = $records->entity();
        $canAutofill = $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::RecordsUpdate)
            && $this->autofill->attributes($workspace, $entity->value)->isNotEmpty();

        return array_values(array_filter([
            $records->takesMassSend() && Feature::active(EmailIntegration::class) && ConnectedAccount::hasSendableFor($user, $workspace) ? ['name' => 'massSend', 'label' => __('filament/actions/mass-send.label')] : null,
            $canAutofill ? ['name' => 'autofillSelected', 'label' => __('enrichment::enrichment.autofill.run')] : null,
            $user->can('exportAny', $entity->model()) ? ['name' => 'export', 'label' => __('filament-actions::export.label', ['label' => __("{$entity->words()}.plural_label")])] : null,
            $user->can('restoreAny', $entity->model()) ? $this->change($entity, 'restore', 'restore') : null,
            $user->can('deleteAny', $entity->model()) ? $this->change($entity, 'delete', 'delete') : null,
            $user->can('forceDeleteAny', $entity->model()) ? $this->change($entity, 'force-delete', 'delete') : null,
        ]));
    }

    /**
     * @return array{name: string, label: string, question: array{title: string, submit: string}}
     */
    private function change(CrmEntity $entity, string $name, string $submit): array
    {
        return [
            'name' => $name,
            'label' => __("filament-actions::{$name}.multiple.label"),
            'question' => [
                'title' => __("filament-actions::{$name}.multiple.modal.heading", ['label' => __("{$entity->words()}.navigation_label")]),
                'submit' => __("filament-actions::{$name}.multiple.modal.actions.{$submit}.label"),
            ],
        ];
    }

    /**
     * @return list<array{type: string, label: string, icon: ?string, hasOptions: bool, isLink: bool}>
     */
    public function attributeTypes(User $user, Workspace $workspace): array
    {
        if (! $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::FieldsManage)) {
            return [];
        }

        return array_map(fn (string $type): array => [
            'type' => $type,
            'label' => CustomAttributesType::getFieldType($type)->label,
            'icon' => $this->iconPath(CustomAttributeType::from($type)->icon()),
            'hasOptions' => in_array($type, CreateCustomAttribute::CHOICE_TYPES, true),
            'isLink' => CustomAttributesType::getFieldType($type)->requiresRelationship,
        ], CustomAttributeDefinitionValidator::creatableTypes());
    }

    /**
     * @return array<string, string>
     */
    public function interfaceStrings(CrmEntity $entity): array
    {
        return array_map(static fn (string $key): string => __($key, ['label' => __("{$entity->words()}.label"), 'records' => Str::lower(__("{$entity->words()}.plural_label"))]), [
            'create' => 'filament-actions::create.single.label',
            'select_page' => 'filament-tables::table.fields.bulk_select_page.label',
            'select_group' => 'filament-tables::table.fields.bulk_select_group.label',
            'select_record' => 'filament-tables::table.fields.bulk_select_record.label',
            'select' => 'filament/panel.phone.select',
            'preview' => 'filament/record-page.actions.open_preview',
            'close' => 'filament::components/modal.actions.close.label',
            'cancel' => 'filament-actions::modal.actions.cancel.label',
            'save' => 'filament-actions::edit.single.modal.actions.save.label',
            'delete' => 'filament-actions::delete.single.modal.actions.delete.label',
            'are_you_sure' => 'filament-actions::modal.confirmation',
            'pagination' => 'filament::components/pagination.label',
            'per_page' => 'filament::components/pagination.fields.records_per_page.label',
            'go_to_page' => 'filament::components/pagination.actions.go_to_page.label',
            'previous' => 'filament::components/pagination.actions.previous.label',
            'next' => 'filament::components/pagination.actions.next.label',
            'empty' => 'filament-tables::table.empty.heading',
            'delete_option' => 'filament-forms::components.repeater.actions.delete.label',
            'move_option' => 'filament-forms::components.repeater.actions.reorder.label',
            'copy' => 'custom-attributes::custom-attributes.values.copy',
            'copied' => 'custom-attributes::custom-attributes.values.copied',
            'more_hidden' => 'custom-attributes::custom-attributes.values.more_hidden',
            'show_all_records' => 'filament/components/linked-records.show_all',
            'yes' => 'filament-infolists::components.entries.icon.true',
            'no' => 'filament-infolists::components.entries.icon.false',
            'ai_badge' => 'custom-attributes::custom-attributes.marker.ai_badge',
            'all_records' => 'custom-attributes::custom-attributes.values.all_records',
            'complete_task' => 'filament/pages/dashboard.tasks.complete',
            'task_completed' => 'filament/pages/dashboard.tasks.completed',
            'undo' => 'filament/pages/boards.view_settings.undo',
        ]);
    }

    /**
     * @return array{active: ?string, entries: list<array{key: string, label: string, created: ?string}>}
     */
    public function views(CrmEntity $entity, OpenedTable $opened, string $zone): array
    {
        return [
            'active' => $opened->activeView instanceof SavedView ? (string) $opened->activeView->getKey() : null,
            'entries' => array_map(static function (string $key) use ($opened, $entity, $zone): array {
                $view = $opened->views->find($key);

                return [
                    'key' => $key,
                    'label' => $view instanceof SavedView ? $view->name : trans()->string('filament/panel.tables.views.standard', ['records' => __("{$entity->words()}.plural_label")]),
                    'created' => $view instanceof SavedView
                        ? trans()->string('filament/panel.tables.views.created_on', ['date' => $view->created_at?->setTimezone($zone)->isoFormat('ll')])
                        : null,
                ];
            }, $opened->viewOrder),
        ];
    }

    /**
     * @param  array<string, string>  $labels
     * @return array<string, mixed>
     */
    private function column(TableColumn $column, bool $isShown, array $labels): array
    {
        $attribute = $column->attribute;
        $action = $attribute instanceof CustomAttribute ? CustomAttributes::valueActionFor($attribute) : null;

        return [
            'name' => $column->name,
            'label' => $labels[$column->name] ?? $column->label,
            'original' => $column->label,
            'icon' => $this->iconPath($column->icon),
            'kind' => $column->kind->value,
            'sortable' => $column->isSortable,
            'hideable' => $column->isHideable,
            'shown' => $isShown,
            'width' => $column->width,
            'attribute' => $attribute?->getKey(),
            'enriched' => $attribute instanceof CustomAttribute ? CustomAttributes::sourceTooltip($attribute, WriteSource::Enrichment) : null,
            'autofill' => $attribute instanceof CustomAttribute ? CustomAttributes::sourceTooltip($attribute, WriteSource::Ai) : null,
            'settings' => $action instanceof ValueAction && ($action->configurable)() ? ($action->settingsLabel)() : null,
            'run' => $action instanceof ValueAction && ($action->authorized)() ? ($action->hoverLabel)() : null,
        ];
    }

    private function iconPath(string $icon): string
    {
        try {
            return IconPath::for($icon);
        } catch (RuntimeException) {
            return IconPath::for(FilterFieldCatalog::columnIcon('name'));
        }
    }
}
