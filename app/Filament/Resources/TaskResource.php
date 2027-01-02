<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Actions\Task\DeleteTask;
use App\Enums\CrmEntity;
use App\Enums\FilterCondition;
use App\Filament\Actions\CopyToClipboardAction;
use App\Filament\Actions\CreateTaskAction;
use App\Filament\Actions\EditTaskAction;
use App\Filament\Actions\ImportExportActionGroup;
use App\Filament\Components\Tables\EmptyListDescription;
use App\Filament\Components\Tables\FilteredEmptyState;
use App\Filament\Components\Tables\LinkedRecordsColumn;
use App\Filament\Components\Tables\RecordChipColumn;
use App\Filament\Exports\TaskExporter;
use App\Filament\Resources\TaskResource\Forms\TaskForm;
use App\Filament\Resources\TaskResource\Pages\ManageTasks;
use App\Filament\Resources\TaskResource\Pages\TasksBoard;
use App\Filament\Tables\BulkBar;
use App\Filament\Tables\FilterBar\ConditionsFilter;
use App\Filament\Tables\FilterBar\FilterRuleCompiler;
use App\Filament\Tables\RowActions;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ExportAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\ImportWizard\Filament\Pages\ImportTasks;
use Relaticle\Sequences\Filament\Actions\EnrollRecordsAction;

final class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $navigationLabel = null;

    protected static string|\BackedEnum|null $navigationIcon = null;

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('filament/resources/task.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('filament/resources/task.plural_label');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament/resources/task.navigation_label');
    }

    public static function getNavigationIcon(): string
    {
        return CrmEntity::Task->icon();
    }

    public static function assignedToMeUrl(?Workspace $tenant = null): string
    {
        return self::getUrl('index', [
            'filters' => [ConditionsFilter::NAME => [
                'match' => 'all',
                'rules' => [['field' => 'assignees', 'condition' => FilterCondition::IsAnyOf->value, 'value' => [FilterRuleCompiler::ME]]],
            ]],
        ], panel: 'app', tenant: $tenant);
    }

    public static function form(Schema $schema): Schema
    {
        return TaskForm::get($schema);
    }

    /**
     * @return list<Action|ActionGroup>
     */
    public static function collectionActions(): array
    {
        return [
            ImportExportActionGroup::make([
                Action::make('import')
                    ->label(__('filament/resources/task.pages.list.actions.import.label'))
                    ->icon('lucide-upload')
                    ->url(ImportTasks::getUrl())
                    ->visible(ImportTasks::canAccess(...)),
                ExportAction::make()
                    ->label(__('filament/resources/task.pages.list.actions.export.label'))
                    ->modalHeading(__('filament/resources/task.pages.list.actions.export.heading'))
                    ->exporter(TaskExporter::class)
                    ->authorize('exportAny', Task::class),
            ])->label(__('filament/resources/task.pages.list.actions.import_export.label')),
            CreateTaskAction::make()
                ->icon('lucide-plus')
                ->authorize(self::canCreate(...))
                ->size(Size::Small)
                ->slideOver()
                ->model(Task::class)
                ->schema(fn (Schema $schema): Schema => self::form($schema->columns(2))),
        ];
    }

    public static function table(Table $table): Table
    {
        /** @var Collection<string, CustomAttribute> $customAttributes */
        $customAttributes = CustomAttribute::query()->with('options')->whereIn('code', ['status', 'priority'])->get()->keyBy('code');
        /** @var ValueResolvers $valueResolver */
        $valueResolver = resolve(ValueResolvers::class);

        return $table
            ->emptyStateDescription(EmptyListDescription::unlessFiltered(__('filament/resources/task.empty_state.description')))
            ->emptyStateHeading(FilteredEmptyState::heading())
            ->emptyStateActions([FilteredEmptyState::clearAction()])
            ->columns(self::columns())
            ->defaultSort('created_at', 'desc')
            ->groups(array_filter([
                ...collect(['status', 'priority'])->map(fn (string $fieldCode): ?\Filament\Tables\Grouping\Group => $customAttributes->has($fieldCode) ? self::makeCustomAttributeGroup($fieldCode, $customAttributes, $valueResolver) : null
                )->filter()->toArray(),
            ]))
            ->recordActions([
                RowActions::withoutMenu([
                    EditTaskAction::make()->extraModalFooterActions([EnrollRecordsAction::make()]),
                    ViewAction::make()
                        ->visible(fn (Task $record): bool => Gate::denies('update', $record)),
                ]),
            ])
            ->toolbarActions([
                BulkBar::make([
                    EnrollRecordsAction::forSelection(),
                    RestoreBulkAction::make(),
                ], more: [
                    self::deleteBulkAction(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()->using(static function (Task $record, DeleteTask $delete): bool {
            $user = Filament::auth()->user();
            abort_unless($user instanceof User, 403);
            $delete->execute($user, $record);

            return true;
        });
    }

    public static function deleteBulkAction(): DeleteBulkAction
    {
        return DeleteBulkAction::make()->using(static function (DeleteBulkAction $action, iterable $records, DeleteTask $delete): void {
            $user = Filament::auth()->user();
            abort_unless($user instanceof User, 403);
            foreach ($records as $record) {
                if (! $record->trashed()) {
                    rescue(static fn () => $delete->execute($user, $record), static fn () => $action->reportBulkProcessingFailure());
                }
            }
        });
    }

    /**
     * @return array<int, Column>
     */
    private static function columns(): array
    {
        return [
            TextColumn::make('title')
                ->label(__('filament/resources/task.fields.title.label'))
                ->limit(50)
                ->weight('medium'),
            LinkedRecordsColumn::make('relations')
                ->toggleable(),
            RecordChipColumn::make('assignees.name')
                ->label(__('filament/resources/task.fields.assignees.label'))
                ->collapsed()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('creator.name')
                ->label(__('filament/resources/task.fields.creator.label'))
                ->sortable()
                ->toggleable()
                ->visibleFrom('sm')
                ->getStateUsing(fn (Task $record): string => $record->createdBy),
            TextColumn::make('created_at')
                ->label(__('filament/resources/task.fields.created_at.label'))
                ->dateTime()
                ->sortable()
                ->visibleFrom('sm')
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('updated_at')
                ->label(__('filament/resources/task.fields.updated_at.label'))
                ->dateTime()
                ->sortable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('deleted_at')
                ->label(__('filament/resources/task.fields.deleted_at.label'))
                ->dateTime()
                ->sortable()
                ->toggleable()
                ->toggledHiddenByDefault(),
        ];
    }

    public static function copyActions(): ActionGroup
    {
        return ActionGroup::make([
            CopyToClipboardAction::make('copyTaskUrl')
                ->label(__('filament/resources/task.actions.copy_url'))
                ->copies(
                    fn (Task $record): string => resolve(CanonicalRecordUrl::class)->buildOrFail(CrmEntity::Task, $record->getKey(), self::currentWorkspace()),
                    __('filament/record-page.notifications.url_copied'),
                ),
            CopyToClipboardAction::make('copyTaskId')
                ->label(__('filament/resources/task.actions.copy_id'))
                ->copies(fn (Task $record): string => $record->getKey(), __('filament/record-page.notifications.id_copied')),
        ])->dropdown(false);
    }

    private static function currentWorkspace(): Workspace
    {
        /** @var Workspace */
        return Filament::getTenant();
    }

    /**
     * @return array<string>
     */
    public static function getNavigationItemActiveRoutePattern(): array
    {
        return [self::getRouteBaseName().'.*', ImportTasks::getRouteName()];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTasks::route('/'),
            'board' => TasksBoard::route('/board'),
        ];
    }

    /**
     * @param  Collection<string, CustomAttribute>  $customAttributes
     */
    private static function makeCustomAttributeGroup(string $fieldCode, Collection $customAttributes, ValueResolvers $valueResolver): Group
    {
        $field = $customAttributes[$fieldCode];
        $label = ucfirst($fieldCode);

        return Group::make("{$fieldCode}_group")
            ->label($label)
            ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy(
                $field->values()
                    ->select($field->getValueColumn())
                    ->whereColumn('custom_attribute_values.entity_id', 'tasks.id')
                    ->limit(1)
                    ->getQuery(),
                strtolower($direction) === 'desc' ? 'desc' : 'asc',
            ))
            ->getTitleFromRecordUsing(function (Task $record) use ($valueResolver, $field, $label): string {
                $value = $valueResolver->resolve($record, $field);

                return blank($value) ? "No {$label}" : $value;
            })
            ->getKeyFromRecordUsing(function (Task $record) use ($field): string {
                $fieldValue = $record->customAttributeValues->firstWhere('custom_attribute_id', $field->id);
                $rawValue = $fieldValue?->getValue();

                return $rawValue ? (string) $rawValue : '0';
            })
            ->scopeQueryByKeyUsing(function (Builder $query, string $key) use ($field): Builder {
                if ($key === '0') {
                    return $query->whereDoesntHave('customAttributeValues', function (Builder $query) use ($field): void {
                        $query->where('custom_attribute_id', $field->id);
                    });
                }

                return $query->whereHas('customAttributeValues', function (Builder $query) use ($field, $key): void {
                    $query->where('custom_attribute_id', $field->id)
                        ->where($field->getValueColumn(), $key);
                });
            });
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['assignees', 'companies.media', 'companies.domainValue', 'people.media', 'opportunities', 'customAttributeValues.customAttribute.options'])
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
