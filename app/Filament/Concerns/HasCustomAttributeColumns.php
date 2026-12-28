<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Filament\Components\Tables\ColumnHeaderLabel;
use App\Filament\Pages\Workspace\CustomAttributes as CustomAttributesPage;
use App\Filament\Tables\Concerns\CreatesTableAttribute;
use App\Filament\Tables\Concerns\HasColumnMenu;
use App\Filament\Tables\Concerns\HasFilterBar;
use App\Filament\Tables\Concerns\HasResizableColumns;
use App\Filament\Tables\Concerns\HasSavedViews;
use App\Filament\Tables\Concerns\PersistsTableState;
use App\Filament\Tables\FilterBar\ConditionsFilter;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Tables\Columns\Column;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\CustomAttributes\CustomAttributes as CustomAttributeHooks;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Facades\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\CustomAttributes\Services\RecordValues;

trait HasCustomAttributeColumns
{
    use CreatesTableAttribute;
    use HasColumnMenu;
    use HasFilterBar;
    use HasResizableColumns;
    use HasSavedViews;
    use PersistsTableState;

    /** @var array<string, Htmlable> */
    private array $columnHeaderLabels = [];

    /** @var array<string, list<string>> */
    #[Locked]
    public array $pendingValues = [];

    /** @param list<string> $records */
    #[On('value-action-started')]
    public function markValuesPending(string $attribute, array $records): void
    {
        $field = $this->entityAttribute($attribute);
        $keys = array_slice(array_values(array_unique(array_filter($records, is_string(...)))), 0, RecordValues::MAX_RECORDS);
        $waiting = $field instanceof CustomAttribute ? CustomAttributeHooks::pendingValues($field, $keys) : [];

        if ($waiting !== []) {
            $this->pendingValues[$attribute] = array_slice(array_values(array_unique([...$this->pendingValues[$attribute] ?? [], ...$waiting])), 0, RecordValues::MAX_RECORDS);
        }
    }

    public function isValuePending(string $attribute, string $record): bool
    {
        return in_array($record, $this->pendingValues[$attribute] ?? [], true);
    }

    // Each poll drops the values that landed, so their cells render them and the poll stops once none wait.
    public function hydrateHasCustomAttributeColumns(): void
    {
        foreach ($this->pendingValues as $attribute => $records) {
            $field = $this->entityAttribute($attribute);
            $waiting = $field instanceof CustomAttribute ? CustomAttributeHooks::pendingValues($field, $records) : [];

            if ($waiting === []) {
                unset($this->pendingValues[$attribute]);
            } else {
                $this->pendingValues[$attribute] = $waiting;
            }
        }
    }

    private function entityAttribute(string $attributeId): ?CustomAttribute
    {
        $workspace = Filament::getTenant();
        if (! $workspace instanceof Workspace) {
            return null;
        }

        $field = resolve(WorkspaceCustomAttributes::class)
            ->forEntity($workspace, $this->tableEntity()->value)
            ->firstWhere('id', $attributeId);

        return $field instanceof CustomAttribute ? $field : null;
    }

    public function table(Table $table): Table
    {
        $builder = CustomAttributes::table()->forModel($this->getModel());

        $fields = $builder->getFields()->keyBy(fn (CustomAttribute $field): string => $field->getFieldName());

        $columns = $builder->columns()
            ->map(fn (Column $column): Column => $this->attributeColumn($column, $fields->get($column->getName())))
            ->all();

        $titleColumn = $this->getTableTitleColumn();

        foreach ($table->getColumns() as $column) {
            $label = $column->getLabel();

            if ($label instanceof Htmlable) {
                continue;
            }

            $this->originalTableColumnLabels[$column->getName()] = (string) $label;

            $icon = $column->getName() === $titleColumn ? null : FilterFieldCatalog::columnIcon($column->getName());

            $column->label(fn (): Htmlable => $this->columnHeaderLabel($column->getName(), $label, $icon));
        }

        return $this->stampResizableColumns(
            $table
                ->modifyQueryUsing(function (Builder $query) use ($fields): void {
                    $query->with('customAttributeValues.customAttribute')
                        ->when($fields->contains(fn (CustomAttribute $field): bool => $field->requiresRelationship()), fn (Builder $query): Builder => $query->with(['outgoingLinks', 'incomingLinks']));
                })
                ->poll(fn (): ?string => $this->pendingValues === [] ? null : '2s')
                ->searchable(false)
                ->deferFilters(false)
                ->filtersLayout(FiltersLayout::Hidden)
                ->columnManager(false)
                ->groupingSettingsHidden()
                ->recordActionsColumnLabel(fn (): ?Htmlable => $this->addColumnHeader())
                ->emptyStateIcon($this->tableEntity()->icon())
                ->pushColumns($columns)
                ->filters([ConditionsFilter::make($this->healedFilterRules(...)), TrashedFilter::make()->indicateUsing(fn (): array => [])]),
        );
    }

    private function attributeColumn(Column $column, ?CustomAttribute $field): Column
    {
        if (! $field instanceof CustomAttribute) {
            return $column;
        }

        $this->originalTableColumnLabels[$column->getName()] = $field->name;

        if (CustomAttributeType::tryFrom($field->type)?->isDateOrAmount()) {
            $this->dateAndAmountColumns[$column->getName()] = $field;
        }

        // The column menu reads the attribute from the header to offer Edit attribute.
        $before = new HtmlString('<span hidden data-column-attribute="'.e((string) $field->getKey()).'"></span>'.SourceMark::before($field)?->toHtml());
        $after = SourceMark::after($field);

        return $column->label(fn (): Htmlable => $this->columnHeaderLabel($column->getName(), $field->name, $field->typeIcon(), $after, $before));
    }

    // The actions column takes the width the data columns leave, so its header carries the Add column button.
    private function addColumnHeader(): ?Htmlable
    {
        return $this->addColumnMenu() === null ? null : new HtmlString(view('filament.app.tables.add-column')->render());
    }

    // Rendered beside the table, not in its header, because the table's sideways scroll would clip it.
    public function getAddColumnMenu(): ?Htmlable
    {
        $menu = $this->addColumnMenu();

        return $menu === null ? null : new HtmlString(view('filament.app.tables.add-column-menu', $menu)->render());
    }

    /**
     * @return array{hidden: list<array{name: string, label: Htmlable, text: string, isShown: bool, isPinned: bool, isLocked: bool}>, types: array<string, array{label: string, icon: ?string}>, entityLabel: string}|null
     */
    private function addColumnMenu(): ?array
    {
        $canCreate = $this->canCreateTableAttribute();
        $hidden = array_values(array_filter($this->viewSettingsColumns(), fn (array $column): bool => ! $column['isShown'] && ! $column['isLocked']));

        if ($hidden === [] && ! $canCreate) {
            return null;
        }

        return [
            'hidden' => $hidden,
            'types' => $canCreate ? $this->tableAttributeTypes() : [],
            'entityLabel' => static::getResource()::getModelLabel(),
        ];
    }

    private function columnHeaderLabel(string $columnName, string $original, string|BackedEnum|null $icon, ?Htmlable $after = null, ?Htmlable $before = null): Htmlable
    {
        $label = $this->tableColumnLabel($columnName, $original);

        // Stacked rows print the label in every cell, so each label is built once per request.
        return $this->columnHeaderLabels["{$columnName}\0{$label}"] ??= ColumnHeaderLabel::make($label, $icon, $after, $before);
    }

    public function editAttributeAction(): Action
    {
        return Action::make('editAttribute')
            ->label(__('filament/panel.tables.column_menu.edit_attribute'))
            ->icon('lucide-pencil')
            ->visible(fn (): bool => CustomAttributesPlugin::get()->isAuthorized())
            ->action(fn (array $arguments) => $this->redirect(CustomAttributesPage::getUrl([
                'currentEntityType' => $this->tableEntity()->value,
                'action' => 'editField',
                'actionArguments' => ['fieldId' => (string) ($arguments['attribute'] ?? '')],
                'actionComponent' => 'fields',
            ]), navigate: true));
    }

    protected function attributeEntity(): CrmEntity
    {
        return $this->tableEntity();
    }

    protected function attributeCreated(CustomAttribute $field): void
    {
        $this->showCreatedTableAttribute($field);
    }

    private function showCreatedTableAttribute(CustomAttribute $field): void
    {
        $this->rebuildTableColumns();

        $this->notifyTableAttributeAdded($field);
    }

    // The table is built once per request, before the field exists, so it is built again to carry the new column.
    private function rebuildTableColumns(): void
    {
        $this->table = $this->table($this->makeTable());
        $this->cachedDefaultTableColumnState = null;
        $this->declaredTableColumnNames = null;

        $this->applyTableColumnManager($this->tableColumns, wasReordered: true);
    }
}
