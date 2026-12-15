<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Enums\CrmEntity;
use App\Filament\Tables\Concerns\CreatesTableAttribute;
use App\Filament\Tables\Concerns\HasColumnMenu;
use App\Filament\Tables\Concerns\HasFilterBar;
use App\Filament\Tables\Concerns\HasResizableColumns;
use App\Filament\Tables\Concerns\HasSavedViews;
use App\Filament\Tables\Concerns\PersistsTableState;
use App\Filament\Tables\FilterBar\ConditionsFilter;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Models\CustomAttribute;
use Filament\Tables\Columns\Column;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Relaticle\CustomAttributes\Facades\CustomAttributes;

trait HasCustomAttributeColumns
{
    use CreatesTableAttribute;
    use HasColumnMenu;
    use HasFilterBar;
    use HasResizableColumns;
    use HasSavedViews;
    use PersistsTableState;

    public function table(Table $table): Table
    {
        $builder = CustomAttributes::table()->forModel($this->getModel());

        $fields = $builder->getFields()->keyBy(fn (CustomAttribute $field): string => $field->getFieldName());

        $columns = $builder->columns()
            ->map(function (Column $column) use ($fields): Column {
                $field = $fields->get($column->getName());

                if (! $field instanceof CustomAttribute) {
                    return $column;
                }

                return $this->labelTableColumnWithIcon($column, $field->name, $field->typeIcon());
            })
            ->all();

        $titleColumn = $this->getTableTitleColumn();

        foreach ($table->getColumns() as $column) {
            $label = $column->getLabel();

            if ($label instanceof Htmlable) {
                continue;
            }

            $this->labelTableColumnWithIcon($column, (string) $label, $column->getName() === $titleColumn ? null : FilterFieldCatalog::columnIcon($column->getName()));
        }

        return $this->stampResizableColumns(
            $table
                ->modifyQueryUsing(function (Builder $query) use ($fields): void {
                    $query->with('customAttributeValues.customAttribute')
                        ->when($fields->contains(fn (CustomAttribute $field): bool => $field->requiresRelationship()), fn (Builder $query): Builder => $query->with(['outgoingLinks', 'incomingLinks']));
                })
                ->searchable(false)
                ->deferFilters(false)
                ->filtersLayout(FiltersLayout::Hidden)
                ->columnManager(false)
                ->groupingSettingsHidden()
                ->recordActionsColumnLabel(fn (): ?Htmlable => $this->addColumnHeader())
                ->header(fn (): Htmlable => $this->getTableIconSprite())
                ->emptyStateIcon($this->tableEntity()->icon())
                ->pushColumns($columns)
                ->filters([ConditionsFilter::make($this->healedFilterRules(...)), TrashedFilter::make()->indicateUsing(fn (): array => [])]),
        );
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
