<?php

declare(strict_types=1);

namespace App\Filament\Resources\TaskResource\Pages;

use App\Actions\Task\ChangeTask;
use App\Actions\Task\DeleteTask;
use App\Actions\Task\UpdateTask;
use App\Contracts\OrdersBoardStages;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField as TaskCustomAttribute;
use App\Enums\OptionColor;
use App\Filament\Actions\CreateTaskAction;
use App\Filament\Actions\EditTaskAction;
use App\Filament\Actions\MoveCardAction;
use App\Filament\Concerns\HasBoardCards;
use App\Filament\Concerns\HasBoardStageOrder;
use App\Filament\Concerns\HasBoardViews;
use App\Filament\Concerns\HasPhoneBoard;
use App\Filament\Concerns\HasViewSwitcher;
use App\Filament\Concerns\KeepsOpenTaskInUrl;
use App\Filament\Resources\TaskResource;
use App\Filament\Resources\TaskResource\Forms\TaskForm;
use App\Filament\Tables\Concerns\CreatesTableAttribute;
use App\Filament\Tables\FilterBar\ConditionsFilter;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ChecklistHtml;
use App\Support\PlainText;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Tables\Enums\FiltersLayout;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Relaticle\Flowforge\Board;
use Relaticle\Flowforge\Exceptions\CardMoveRejectedException;
use Relaticle\Flowforge\Grouping;
use Relaticle\Flowforge\Lane;
use Relaticle\Flowforge\Modern\BoardResourcePage;
use WeakMap;

final class TasksBoard extends BoardResourcePage implements OrdersBoardStages
{
    use CreatesTableAttribute;
    use HasBoardCards;
    use HasBoardStageOrder;
    use HasBoardViews;
    use HasPhoneBoard;
    use HasViewSwitcher;
    use KeepsOpenTaskInUrl;

    protected static string $resource = TaskResource::class;

    /** @var WeakMap<Task, array{preview: string, progress: array{checked: int, total: int}|null}>|null */
    private ?WeakMap $cardSummaries = null;

    public function getTitle(): string
    {
        return __('filament/pages/boards.tasks.title');
    }

    protected function getHeaderActions(): array
    {
        return $this->prefillingFirstVisibleColumn(TaskResource::collectionActions());
    }

    public function board(Board $board): Board
    {
        $columnField = $this->boardColumnField();
        $card = $this->boardCardComponents();

        return $board
            ->query($this->boardColumnQuery(Task::query()->actionable()->with($this->cardEagerLoads()), $columnField))
            ->recordTitleAttribute('title')
            ->columnIdentifier($this->boardColumnIdentifier())
            ->positionIdentifier('order_column')
            ->columns($this->boardColumns())
            ->collapsedColumns(fn (): array => $this->unloadedBoardColumnIds())
            ->collapseAllColumns(fn (): bool => $this->collapsesEveryColumn())
            ->collapsibleColumns(fn (string $columnId, bool $collapsed) => $this->setBoardColumnCollapsed($columnId, $collapsed))
            ->columnActions($this->boardStageActions())
            ->columnHeaderMenu(fn (array $column): Htmlable => $this->boardStageMenu($column))
            ->addColumnUsing($this->addBoardStageUsing())
            ->addColumnColors(fn (): array => $this->boardStageColors())
            ->addColumnDefaultColor(OptionColor::FOR_NEW_OPTION->value)
            ->addColumnLabel(fn (): string => __('filament/pages/boards.stage_menu.add', ['noun' => $this->boardStageNoun()]))
            ->addColumnPlaceholder(fn (): string => __('filament/pages/boards.stage_menu.add_placeholder', ['noun' => $this->boardStageNoun()]))
            ->cardSchema(fn (Schema $schema): Schema => $schema->gap(false)->components($card))
            ->createCardAction($this->cardCreation())
            ->cardAction('edit')
            ->cardActions($this->cardActions())
            ->groupings([$this->assigneeGrouping()])
            ->filters([ConditionsFilter::make($this->healedFilterRules(...))])
            ->deferFilters(false)
            ->filtersLayout(FiltersLayout::Hidden)
            ->headerToolbar();
    }

    /**
     * @return list<string>
     */
    protected function blockCardAttributes(): array
    {
        return ['description'];
    }

    /**
     * @return list<string>
     */
    protected function stackedCardAttributes(): array
    {
        return ['description'];
    }

    protected function cardEntry(string $key, ?Entry $customEntry): ?Component
    {
        return match ($key) {
            'description' => $this->descriptionPreview(),
            'checklist' => $this->checklistProgressEntry(),
            'assignees' => $this->assigneeAvatarsEntry(),
            'custom_attributes.'.TaskCustomAttribute::PRIORITY->value => $this->priorityEntry($customEntry),
            'custom_attributes.'.TaskCustomAttribute::DUE_DATE->value => $this->cardDeadline($customEntry, dateOnly: false),
            default => null,
        };
    }

    private function priorityEntry(?Entry $entry): ?TextEntry
    {
        return $entry instanceof TextEntry
            ? $entry
                ->visible(fn (?string $state): bool => filled($state))
                ->grow(false)
                ->badge(false)
                ->size(TextSize::ExtraSmall)
                ->hiddenLabel()
                ->icon('lucide-flag')
            : null;
    }

    protected function derivedCardAttributeIsEmpty(Model $record, string $key): bool
    {
        if (! $record instanceof Task) {
            return false;
        }

        $summary = $this->cardSummary($record);

        return match ($key) {
            'description' => blank($summary['preview']),
            'checklist' => $summary['progress'] === null,
            default => false,
        };
    }

    private function assigneeAvatarsEntry(): ImageEntry
    {
        return ImageEntry::make('assignees.profile_photo_url')
            ->hiddenLabel()
            ->alignLeft()
            ->imageHeight(20)
            ->grow(false)
            ->circular()
            ->visible(fn (mixed $state): bool => filled($state))
            ->stacked();
    }

    private function descriptionPreview(): TextEntry
    {
        return TextEntry::make('description')
            ->hiddenLabel()
            ->columnSpanFull()
            ->extraAttributes(['class' => 'fi-board-description'])
            ->lineClamp(2)
            ->html(false)
            ->state(fn (Task $record): string => $this->cardSummary($record)['preview'])
            ->visible(fn (?string $state): bool => filled($state));
    }

    /** @return array{preview: string, progress: array{checked: int, total: int}|null} */
    private function cardSummary(Task $record): array
    {
        $this->cardSummaries ??= new WeakMap;

        return $this->cardSummaries[$record] ??= $this->summarizeCard($record);
    }

    /** @return array{preview: string, progress: array{checked: int, total: int}|null} */
    private function summarizeCard(Task $record): array
    {
        $field = $this->descriptionCustomAttribute();
        $description = $field instanceof CustomAttribute ? $record->getCustomAttributeValue($field) : null;
        $description = is_string($description) ? $description : '';

        return [
            'preview' => Str::limit(PlainText::fromHtmlWithoutTaskMarkers($description)),
            'progress' => ChecklistHtml::progress($description),
        ];
    }

    private function checklistProgressEntry(): TextEntry
    {
        return TextEntry::make('checklist_progress')
            ->label(__('filament/pages/boards.tasks.checklist_progress'))
            ->hiddenLabel()
            ->size(TextSize::ExtraSmall)
            ->color(fn (Task $record): string => $this->checklistIsDone($record) ? 'success' : 'gray')
            ->icon(fn (Task $record): string => $this->checklistIsDone($record) ? 'lucide-circle-check' : 'lucide-list-checks')
            ->grow(false)
            ->extraAttributes(['data-checklist-progress' => ''])
            ->state(function (Task $record): ?string {
                $progress = $this->cardSummary($record)['progress'];

                return $progress === null ? null : "{$progress['checked']}/{$progress['total']}";
            })
            ->tooltip(function (Task $record): ?string {
                $progress = $this->cardSummary($record)['progress'];

                return $progress === null ? null : trans_choice('filament/pages/boards.tasks.checklist_progress_tooltip', $progress['total'], $progress);
            })
            ->visible(fn (?string $state): bool => filled($state));
    }

    private function checklistIsDone(Task $record): bool
    {
        $progress = $this->cardSummary($record)['progress'];

        return $progress !== null && $progress['checked'] === $progress['total'];
    }

    /**
     * @return array<int, Action|ActionGroup>
     */
    private function cardActions(): array
    {
        return [
            TaskResource::copyActions(),
            EditTaskAction::make('edit')
                ->authorize('update')
                ->label(__('filament/pages/boards.tasks.actions.edit'))
                ->slideOver()
                ->modalWidth(Width::ThreeExtraLarge)
                ->icon('lucide-square-pen')
                ->schema(fn (Schema $schema): Schema => TaskForm::get($schema)),
            MoveCardAction::make(),
            Action::make('delete')
                ->authorize(fn (?Task $record): bool => $record instanceof Task && Gate::allows('delete', $record))
                ->label(__('filament/pages/boards.tasks.actions.delete'))
                ->icon('lucide-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (Task $record, DeleteTask $delete): void {
                    $delete->execute($this->viewSwitcherUser(), $record);
                }),
        ];
    }

    private function cardCreation(): CreateTaskAction
    {
        return CreateTaskAction::make('addCard')
            ->authorize(fn (): bool => Gate::allows('create', Task::class))
            ->label(__('filament/pages/boards.tasks.actions.add'))
            ->icon('lucide-plus')
            ->iconButton()
            ->modalWidth(Width::TwoExtraLarge)
            ->slideOver(false)
            ->model(Task::class)
            ->schema(fn (Schema $schema): Schema => TaskForm::get($schema, [$this->boardColumnField()->code]))
            ->using($this->createCard(...));
    }

    private function assigneeGrouping(): Grouping
    {
        return Grouping::make('assignee')
            ->label(__('filament/pages/boards.tasks.groupings.assignee'))
            ->lanes(fn (Builder $boardQuery): array => User::query()
                ->select('users.id', 'users.name', 'users.profile_photo_path')
                ->memberOf($this->viewSwitcherUser()->currentWorkspace)
                ->whereIn('users.id', DB::table('task_user')->whereIn('task_id', (clone $boardQuery)->select('tasks.id'))->select('user_id'))
                ->orderBy('name')
                ->get()
                ->map(fn (User $user): Lane => Lane::make($user->getKey())
                    ->label($user->name)
                    ->avatar($user->profile_photo_url)
                    ->query(fn (Builder $query): Builder => $query->whereHas('assignees', fn (Builder $assignees): Builder => $assignees->whereKey($user->getKey()))))
                ->all())
            ->emptyLane(
                __('filament/pages/boards.tasks.groupings.unassigned'),
                fn (Builder $query): Builder => $query->whereDoesntHave('assignees'),
            )
            ->moveUsing($this->moveToAssigneeLane(...));
    }

    /** @param array{Grouping, Lane, Lane}|null $laneMove */
    protected function calculateAndUpdatePosition(Model $card, string $targetColumnId, ?string $afterCardId, ?string $beforeCardId, ?array $laneMove = null): string
    {
        abort_unless($card instanceof Task, 422);
        try {
            return resolve(ChangeTask::class)->execute($this->viewSwitcherUser(), $card,
                fn (Task $locked): string => parent::calculateAndUpdatePosition($locked, $targetColumnId, $afterCardId, $beforeCardId, $laneMove));
        } catch (ValidationException $exception) {
            throw CardMoveRejectedException::because($exception->getMessage());
        }
    }

    private function moveToAssigneeLane(Task $record, Lane $from, Lane $to): void
    {
        $assigneeIds = $record->assignees()->pluck('users.id')
            ->push($to->getName())
            ->reject(fn (string $id): bool => in_array($id, [$from->getName(), Grouping::EMPTY_LANE], true))
            ->unique()
            ->values()
            ->all();

        resolve(UpdateTask::class)->execute($this->viewSwitcherUser(), $record, ['assignee_ids' => $assigneeIds]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function createBoardRecord(Workspace $workspace, array $data): Task
    {
        return $workspace->tasks()->create($data);
    }

    private function descriptionCustomAttribute(): ?CustomAttribute
    {
        return self::cardCustomAttributes()->get(TaskCustomAttribute::DESCRIPTION->value);
    }

    private static function statusCustomAttribute(): ?CustomAttribute
    {
        return self::cardCustomAttributes()->get(CrmEntity::Task->boardFieldCode());
    }

    /** @return Collection<string, CustomAttribute> */
    private static function cardCustomAttributes(): Collection
    {
        /** @var Collection<string, CustomAttribute> */
        return once(fn (): Collection => CustomAttribute::query()
            ->forEntity(Task::class)
            ->whereIn('code', [CrmEntity::Task->boardFieldCode(), TaskCustomAttribute::DESCRIPTION])
            ->with('options')
            ->get()
            ->keyBy('code'));
    }

    protected function defaultBoardColumnField(): ?CustomAttribute
    {
        return self::statusCustomAttribute();
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function canAccess(array $parameters = []): bool
    {
        return self::statusCustomAttribute() instanceof CustomAttribute;
    }
}
