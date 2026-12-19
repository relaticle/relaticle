<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Enums\CrmEntity;
use App\Exceptions\StaleRecordException;
use App\Filament\Actions\CopyToClipboardAction;
use App\Filament\Actions\CreateTaskAction;
use App\Filament\Actions\EditTaskAction;
use App\Filament\Actions\FavoriteMenuActions;
use App\Filament\Actions\ToggleFavoriteAction;
use App\Filament\Components\Infolists\EditableField;
use App\Filament\Components\Infolists\RecordChipEntry;
use App\Filament\Components\Infolists\RecordDetails;
use App\Filament\Components\Infolists\RecordOverview;
use App\Filament\Components\RecordChip;
use App\Filament\Resources\NoteResource\Forms\NoteForm;
use App\Filament\Resources\TaskResource\Forms\TaskForm;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\EmailIntegration\Filament\Actions\ComposeEmailAction;
use Relaticle\EmailIntegration\Filament\Infolists\CommunicationIntelligenceInfolist;

/**
 * @mixin ViewRecord
 */
trait HasRecordPageLayout
{
    /**
     * @return array<int, Entry>
     */
    abstract public static function nativeDetailEntries(): array;

    /**
     * @return array<int, string>
     */
    abstract public static function highlightNames(): array;

    #[Locked]
    public bool $isEmbedded = false;

    #[Locked]
    public ?string $editLoadedAt = null;

    #[Locked]
    public ?string $editingField = null;

    #[Locked]
    public ?string $editingRow = null;

    /** @var array<string, mixed>|null */
    public ?array $inlineEditData = [];

    public function mount(int|string $record, bool $isEmbedded = false): void
    {
        $this->isEmbedded = $isEmbedded;

        parent::mount($record);

        if ($isEmbedded) {
            $this->activeRelationManager = null;
        }
    }

    public function infolist(Schema $schema): Schema
    {
        if ($this->isEmbedded) {
            return $schema->components([$this->quickActions()]);
        }

        return $schema->columns(1)->components([
            Flex::make([
                RecordChipEntry::make('name')
                    ->hiddenLabel()
                    ->chipSize('lg')
                    ->size(TextSize::Large)
                    ->weight(FontWeight::SemiBold)
                    ->extraAttributes(['class' => 'fi-record-title']),
                $this->recordActions()->grow(false),
            ])
                ->verticallyAlignCenter()
                ->extraAttributes(['class' => 'fi-record-header']),
            $this->quickActions(),
            RecordDetails::section($this->crmRecord(), static::nativeDetailEntries(), $this->canEditFields()),
            CommunicationIntelligenceInfolist::section()
                ->contained(false)
                ->extraAttributes(['class' => 'fi-record-rail-section']),
            RecordDetails::recordInfo(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        if ($this->isEmbedded) {
            $title = View::make('filament.app.record-preview-title')
                ->viewData(['chip' => RecordChip::forRecord($this->crmRecord(), size: 'lg')]);
            $actions = $this->extraQuickActions();

            return $schema->components([
                $actions === [] ? $title : Flex::make([
                    $title,
                    Actions::make($actions)->key('previewActions')->grow(false)->extraAttributes(['class' => 'pe-6']),
                ])->verticallyAlignCenter(),
                Group::make([$this->getRelationManagersContentComponent()])
                    ->extraAttributes(['class' => 'fi-record-pane']),
            ]);
        }

        return $schema->components([
            Flex::make([
                Group::make([$this->getInfolistContentComponent()])
                    ->grow(false)
                    ->extraAttributes(['class' => 'fi-record-rail']),
                View::make('filament.app.record-rail-resize-handle')
                    ->grow(false),
                Group::make([$this->getRelationManagersContentComponent()])
                    ->extraAttributes(['class' => 'fi-record-pane']),
            ])
                ->from('xl')
                ->extraAttributes([
                    'class' => 'fi-record-layout',
                    'x-data' => 'recordLayout',
                ]),
            View::make('filament.app.inline-edit-status'),
        ]);
    }

    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [
            ...parent::getPageClasses(),
            $this->isEmbedded ? 'fi-record-embedded-page' : 'fi-record-page',
        ];
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function getHeading(): string|Htmlable
    {
        return $this->isEmbedded ? '' : $this->getRecordTitle();
    }

    public function getHeadingStart(): Htmlable
    {
        $resource = static::getResource();

        return new HtmlString(view('filament.app.record-breadcrumb', [
            'url' => $resource::getUrl('index'),
            'icon' => $resource::getNavigationIcon(),
            'label' => $resource::getTitleCasePluralModelLabel(),
        ])->render());
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    private function canEditFields(): bool
    {
        return ! $this->isEmbedded && EditableField::canEdit($this->crmRecord());
    }

    public function getContentTabComponent(): Tab
    {
        return Tab::make(__('filament/record-page.overview.label'))
            ->icon('lucide-layout-grid')
            ->extraAttributes(['class' => 'fi-record-overview-tab'])
            ->schema(function (): array {
                $tabKeys = $this->overviewTabKeys();

                return RecordOverview::components(
                    $this->crmRecord(),
                    static::nativeDetailEntries(),
                    static::highlightNames(),
                    $tabKeys,
                    $this->overviewCounts($tabKeys),
                    $this->canEditFields(),
                );
            });
    }

    public function editTaskAction(): EditTaskAction
    {
        return EditTaskAction::make(RecordOverview::EDIT_TASK_ACTION)
            ->record(fn (array $arguments): ?Task => once(fn (): ?Task => $this->crmRecord()->tasks()->whereKey($arguments['task'] ?? null)->first()))
            ->recordTitleAttribute('title')
            ->authorize(fn (mixed $record): bool => $record instanceof Task && Gate::allows('update', $record))
            ->slideOver()
            ->schema(fn (Schema $schema): Schema => TaskForm::get($schema, [$this->crmRecord()->getTable()]))
            ->after(function (): void {
                $this->forceRender();
            });
    }

    public function editNoteAction(): EditAction
    {
        return EditAction::make(RecordOverview::EDIT_NOTE_ACTION)
            ->record(fn (array $arguments): ?Note => once(fn (): ?Note => $this->crmRecord()->notes()->whereKey($arguments['note'] ?? null)->first()))
            ->recordTitleAttribute('title')
            ->authorize(fn (mixed $record): bool => $record instanceof Note && Gate::allows('update', $record))
            ->schema(fn (Schema $schema): Schema => NoteForm::get($schema, [$this->crmRecord()->getTable()]))
            ->after(function (): void {
                $this->forceRender();
            });
    }

    public function editFieldAction(): Action
    {
        return Action::make(EditableField::ACTION)
            ->modalWidth(Width::Medium)
            ->modalSubmitActionLabel(__('filament/record-page.inline_edit.save'))
            ->extraModalWindowAttributes(['class' => 'fi-inline-edit-modal'])
            ->visible(fn (): bool => ! $this->isEmbedded && EditableField::canEdit($this->crmRecord()))
            ->modalHeading(fn (array $arguments): Htmlable|string => $this->editableField($arguments)?->label(Schema::make($this), $this->crmResource()) ?? '')
            ->mountUsing(function (Action $action, ?Schema $schema, array $arguments): void {
                $field = $this->editableField($arguments);

                if (! $field instanceof EditableField) {
                    $action->cancel();

                    return;
                }

                $this->editLoadedAt = $this->crmRecord()->updated_at?->toIso8601String();
                $schema?->fill(Arr::undot([$field->statePath() => $field->currentValue($this->crmRecord())]));
                $action->modalWidth(EditableField::modalWidth(collect($schema?->getFlatFields(withHidden: true))->first()));
            })
            ->schema(fn (Schema $schema, array $arguments): array => ($field = $this->editableField($arguments)) instanceof EditableField
                ? [$field->component($schema, $this->crmResource())]
                : [])
            ->action(function (array $data, array $arguments): void {
                $field = $this->editableField($arguments);
                abort_unless($field instanceof EditableField, 404);

                $this->saveEditableField($field, Arr::get($data, $field->statePath()));
            });
    }

    public function inlineEditForm(Schema $schema): Schema
    {
        $field = $this->editingField === null ? null : EditableField::resolve($this->crmRecord(), $this->editingField);

        return $schema
            ->model($this->crmRecord())
            ->statePath('inlineEditData')
            ->components($field instanceof EditableField ? [$field->component($schema, $this->crmResource(), fn (Field $component): Field => EditableField::inPlace($component, $this->saveInlineEdit(...)))] : []);
    }

    public function startInlineEdit(string $field, string $row): void
    {
        $editable = $this->guardedField($field);

        if (! $editable instanceof EditableField) {
            return;
        }

        $this->editingField = $field;
        $this->editingRow = $row;
        $this->editLoadedAt = $this->crmRecord()->updated_at?->toIso8601String();
        unset($this->cachedSchemas['inlineEditForm']);

        $schema = $this->getSchema('inlineEditForm');
        $schema?->fill(Arr::undot([$editable->statePath() => $editable->currentValue($this->crmRecord())]));
        $leaf = collect($schema?->getFlatFields(withHidden: true))->first();

        if (! $leaf instanceof Component || ! EditableField::editsInPlace($leaf)) {
            $this->cancelInlineEdit();
            $this->mountAction(EditableField::ACTION, ['field' => $field]);
        }
    }

    public function saveInlineEdit(): void
    {
        $this->saveOpenEdit();
    }

    private function saveOpenEdit(): bool
    {
        $field = $this->guardedField($this->editingField);
        abort_unless($field instanceof EditableField, 403);

        try {
            $data = $this->getSchema('inlineEditForm')?->getState() ?? [];
        } catch (ValidationException $exception) {
            $this->dispatch('inline-edit-invalid', message: __('filament/record-page.inline_edit.invalid', ['error' => (string) collect($exception->errors())->flatten()->first()]));

            throw $exception;
        }

        $saved = $this->saveEditableField($field, Arr::get($data, $field->statePath()));
        $this->cancelInlineEdit();

        return $saved;
    }

    public function cancelInlineEdit(): void
    {
        $this->editingField = null;
        $this->editingRow = null;
        $this->inlineEditData = [];
    }

    public function saveFieldValue(string $field, mixed $value, string $loadedAt): void
    {
        $editable = $this->guardedField($field);
        abort_unless($editable instanceof EditableField, 403);

        if ((string) $editable->currentValue($this->crmRecord()) === (string) $value) {
            return;
        }

        $previous = [$this->editingField, $this->editingRow, $this->editLoadedAt, $this->inlineEditData];

        $this->editingField = $field;
        $this->editingRow = null;
        $this->editLoadedAt = $loadedAt;
        $this->inlineEditData = Arr::undot([$editable->statePath() => $value]);
        unset($this->cachedSchemas['inlineEditForm']);
        $saved = false;

        try {
            $saved = $this->saveOpenEdit();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title((string) collect($exception->errors())->flatten()->first())->send();
        } finally {
            if (! $saved) {
                [$this->editingField, $this->editingRow, $this->editLoadedAt, $this->inlineEditData] = $previous;
            }

            unset($this->cachedSchemas['inlineEditForm']);
        }
    }

    private function guardedField(?string $key): ?EditableField
    {
        if ($key === null || $this->isEmbedded || ! EditableField::canEdit($this->crmRecord())) {
            return null;
        }

        return EditableField::resolve($this->crmRecord(), $key);
    }

    private function saveEditableField(EditableField $field, mixed $value): bool
    {
        try {
            $expected = $this->editLoadedAt === null ? null : CarbonImmutable::parse($this->editLoadedAt);
            $field->save($this->editingUser(), $this->crmRecord(), $value, $expected);
        } catch (StaleRecordException|InvalidFormatException) {
            $this->refreshRecordPage();
            $this->notifyStale();
            $this->dispatch('inline-edit-refused', row: $this->editingRow);

            return false;
        }

        $this->refreshRecordPage();
        $this->dispatch('inline-edit-saved', row: $this->editingRow);
        Notification::make()->success()->title(__('filament/record-page.inline_edit.saved'))->send();

        return true;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function editableField(array $arguments): ?EditableField
    {
        $key = $arguments['field'] ?? null;

        return is_string($key) ? EditableField::resolve($this->crmRecord(), $key) : null;
    }

    private function refreshRecordPage(): void
    {
        $this->getRecord()->refresh()->load('customAttributeValues.customAttribute.options');

        $this->forceRender();
    }

    #[On('related-records-changed')]
    #[On('related-record-created')]
    public function refreshRelatedRecordCounts(): void
    {
        $this->forceRender();
    }

    #[On('favorites-updated')]
    public function refreshFavoriteActions(): void
    {
        $this->forceRender();
    }

    private function quickActions(): Actions
    {
        return Actions::make([
            ComposeEmailAction::make()->size(Size::Small),
            $this->quickCreateAction(CreateAction::make('createNote'), __('filament/record-page.actions.new_note'))
                ->model(Note::class)
                ->icon(CrmEntity::Note->icon())
                ->authorize(fn (): bool => Gate::allows('create', Note::class))
                ->relationship(fn (): MorphToMany => $this->crmRecord()->notes())
                ->schema(fn (Schema $schema): Schema => NoteForm::get($schema, [$this->crmRecord()->getTable()])),
            $this->quickCreateAction(CreateTaskAction::make('createTask'), __('filament/record-page.actions.new_task'))
                ->model(Task::class)
                ->icon(CrmEntity::Task->icon())
                ->authorize(fn (): bool => Gate::allows('create', Task::class))
                ->relationship(fn (): MorphToMany => $this->crmRecord()->tasks())
                ->schema(fn (Schema $schema): Schema => TaskForm::get($schema, [$this->crmRecord()->getTable()])),
            ...($this->isEmbedded ? [] : $this->extraQuickActions()),
        ])
            ->key('quickActions')
            ->extraAttributes(['class' => 'fi-record-rail-quick-actions']);
    }

    /** @return array<int, Action> */
    protected function extraQuickActions(): array
    {
        return [];
    }

    private function quickCreateAction(CreateAction $action, string $label): CreateAction
    {
        return $action
            ->label($label)
            ->tooltip($label)
            ->button()
            ->hiddenLabel()
            ->color('gray')
            ->size(Size::Small)
            ->slideOver()
            ->after(fn () => $this->dispatch('related-record-created'));
    }

    /**
     * @return array{activity: ?string, notes: ?string, tasks: ?string, emails: ?string}
     */
    private function overviewTabKeys(): array
    {
        return [
            'activity' => $this->relationManagerKey('ActivityLogRelationManager'),
            'notes' => $this->relationManagerKey('NotesRelationManager'),
            'tasks' => $this->relationManagerKey('TasksRelationManager'),
            'emails' => $this->relationManagerKey('EmailsRelationManager'),
        ];
    }

    /**
     * @param  array{activity: ?string, notes: ?string, tasks: ?string, emails: ?string}  $tabKeys
     * @return array{notes: ?string, tasks: ?string, emails: ?string}
     */
    private function overviewCounts(array $tabKeys): array
    {
        return [
            'notes' => $this->relationManagerBadge($tabKeys['notes']),
            'tasks' => $this->relationManagerBadge($tabKeys['tasks']),
            'emails' => $this->relationManagerBadge($tabKeys['emails']),
        ];
    }

    private function relationManagerKey(string $basename): ?string
    {
        foreach ($this->getCachedRelationManagers() as $key => $manager) {
            if (is_string($manager) && class_basename($manager) === $basename) {
                return (string) $key;
            }
        }

        return null;
    }

    private function relationManagerBadge(?string $key): ?string
    {
        $manager = $key === null ? null : $this->getCachedRelationManagers()[$key];

        if (! is_string($manager) || ! is_subclass_of($manager, RelationManager::class)) {
            return null;
        }

        return $manager::getBadge($this->crmRecord(), static::class);
    }

    private function notifyStale(): void
    {
        Notification::make()
            ->warning()
            ->title(__('filament/record-page.inline_edit.stale'))
            ->send();
    }

    /** @return class-string<resource> */
    private function crmResource(): string
    {
        $resource = static::getResource();
        abort_unless(is_subclass_of($resource, Resource::class), 404);

        return $resource;
    }

    private function editingUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function crmRecord(): Company|People|Opportunity
    {
        /** @var Company|People|Opportunity */
        return $this->getRecord();
    }

    private function recordActions(): Actions
    {
        return Actions::make([
            ToggleFavoriteAction::make()->record($this->crmRecord()),
            EditAction::make()
                ->icon('lucide-square-pen')
                ->color('gray')
                ->size(Size::Small)
                ->using(fn (array $data): Model => EditableField::update($this->editingUser(), $this->crmRecord(), $data))
                ->after(fn () => $this->refreshRecordPage()),
            ActionGroup::make([
                FavoriteMenuActions::group($this->crmRecord()),
                ActionGroup::make([
                    CopyToClipboardAction::make('copyPageUrl')
                        ->label(__('filament/record-page.actions.copy_page_url'))
                        ->copies(
                            static::getResource()::getUrl('view', [$this->getRecord()]),
                            __('filament/record-page.notifications.url_copied'),
                        ),
                    CopyToClipboardAction::make('copyRecordId')
                        ->label(__('filament/record-page.actions.copy_record_id'))
                        ->copies((string) $this->getRecord()->getKey(), __('filament/record-page.notifications.id_copied')),
                ])->dropdown(false),
                DeleteAction::make(),
            ])
                ->button()
                ->hiddenLabel()
                ->color('gray')
                ->size(Size::Small)
                ->icon('lucide-ellipsis')
                ->dropdownPlacement('bottom-end'),
        ])
            ->key('recordActions')
            ->extraAttributes(['class' => 'fi-record-rail-actions']);
    }
}
