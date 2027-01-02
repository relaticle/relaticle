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
use App\Support\CustomAttributes\RestoreConflictMessage;
use App\Support\RecentRecords;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Resources\Resource as FilamentResource;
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
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\EmailIntegration\Filament\Actions\ComposeEmailAction;
use Relaticle\EmailIntegration\Filament\Infolists\CommunicationIntelligenceInfolist;

/**
 * @mixin ViewRecord
 *
 * @phpstan-import-type OverviewTabs from RecordOverview
 */
trait HasRecordPageLayout
{
    use HasPhoneRecord;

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
    public string $editSeen = '';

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

            return;
        }

        $crmRecord = $this->crmRecord();

        resolve(RecentRecords::class)->remember($crmRecord->workspace_id, $crmRecord->getMorphClass(), (string) $crmRecord->getKey());
    }

    public function infolist(Schema $schema): Schema
    {
        if ($this->isEmbedded) {
            return $schema->components([$this->quickActions()]);
        }

        $editable = $this->canEditFields();

        return $schema->columns(1)->components([
            View::make('filament.app.phone-record-header')
                ->viewData(fn (): array => ['chip' => RecordChip::forRecord($this->crmRecord(), size: 'lg'), 'line' => array_filter($this->phoneRecordLine(), filled(...))]),
            $this->phoneDeletedNotice(),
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
            Group::make([
                View::make('filament.app.phone-record-details-bar'),
                RecordDetails::section($this->crmRecord(), static::nativeDetailEntries(), $editable, $editable ? null : EditableField::lockedReason($this->crmRecord())),
                CommunicationIntelligenceInfolist::section()
                    ->contained(false)
                    ->extraAttributes(['class' => 'fi-record-rail-section']),
                RecordDetails::recordInfo(),
                View::make('filament.app.phone-record-details-edit')
                    ->visible(fn (): bool => EditableField::canEdit($this->crmRecord())),
            ])->extraAttributes([
                'class' => 'fi-record-details-sheet',
                'data-sheet' => '',
                'x-data' => 'phoneDetails',
                'x-bind:data-open' => 'isOpen',
                'x-bind:role' => "isOpen && 'dialog'",
                'x-bind:aria-modal' => "isOpen && 'true'",
                'x-bind:aria-label' => 'isOpen && '.Js::from(__('filament/record-page.sections.details')),
                'x-trap.noreturn' => 'isOpen && ! hasValueMenu',
                'x-on:value-menu.window' => 'valueMenuToggled($event.detail)',
                'x-on:phone-details.window' => 'open($event.detail)',
                'x-on:phone-details-close.window' => 'isOpen && close()',
                'x-on:keydown.escape.window' => 'isOpen && ! hasValueMenu && close()',
            ]),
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
            'kind' => $this->phoneRecordKind(),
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
            ->schema(fn (): array => RecordOverview::components(
                $this->crmRecord(),
                static::nativeDetailEntries(),
                static::highlightNames(),
                $this->overviewTabs(),
                static::class,
                $this->canEditFields(),
            ));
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
                $this->refreshRelatedRecordCounts();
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
                $this->refreshRelatedRecordCounts();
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

                $this->editSeen = $field->seen($this->crmRecord());
                $schema?->fill(Arr::undot([$field->statePath() => $field->currentValue($this->crmRecord())]));
                $action->modalWidth(EditableField::modalWidth(collect($schema?->getFlatFields(withHidden: true))->first()));
            })
            ->schema(fn (Schema $schema, array $arguments): array => ($field = $this->editableField($arguments)) instanceof EditableField
                ? [$field->component($schema, $this->crmResource())]
                : [])
            ->action(function (array $data, array $arguments): void {
                $field = $this->editableField($arguments);
                abort_unless($field instanceof EditableField, 404);

                if ($this->saveEditableField($field, Arr::get($data, $field->statePath()))) {
                    Notification::make()->success()->title(__('filament/record-page.inline_edit.saved'))->send();
                }
            });
    }

    public function inlineEditForm(Schema $schema): Schema
    {
        $field = $this->editingField === null ? null : EditableField::resolve($this->crmRecord(), $this->editingField, self::nativeKeys());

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

        $previousRow = $this->editingRow;
        $this->editingField = $field;
        $this->editingRow = $row;
        $this->editSeen = $editable->seen($this->crmRecord());
        unset($this->cachedSchemas['inlineEditForm']);

        $schema = $this->getSchema('inlineEditForm');
        $schema?->fill(Arr::undot([$editable->statePath() => $editable->currentValue($this->crmRecord())]));
        $leaf = collect($schema?->getFlatFields(withHidden: true))->first();

        if (! $leaf instanceof Component || EditableField::surface($leaf) === 'modal') {
            $this->cancelInlineEdit();
            $this->mountAction(EditableField::ACTION, ['field' => $field]);
            $this->renderInlineRows($previousRow);

            return;
        }

        $this->renderInlineRows($previousRow, $row);
    }

    public function saveInlineEdit(): void
    {
        if ($this->refusesDeletedRecord()) {
            return;
        }

        $this->saveOpenEdit();
    }

    private function refusesDeletedRecord(): bool
    {
        if (! $this->crmRecord()->trashed()) {
            return false;
        }

        $this->refreshRelatedRecordCounts();
        $this->notifyRefused('deleted');
        $this->cancelInlineEdit();

        return true;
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

        $value = Arr::get($data, $field->statePath());

        if ($this->editingRow !== null && $field->holds($this->crmRecord(), $value)) {
            $this->dispatch('inline-edit-refused', row: $this->editingRow);
            $this->cancelInlineEdit();

            return true;
        }

        $saved = $this->saveEditableField($field, $value);
        $this->cancelInlineEdit();

        return $saved;
    }

    public function cancelInlineEdit(): void
    {
        $row = $this->editingRow;

        $this->editingField = null;
        $this->editingRow = null;
        $this->inlineEditData = [];

        $this->renderInlineRows($row);
    }

    private function renderInlineRows(?string ...$rows): void
    {
        foreach (array_unique(array_filter($rows)) as $row) {
            $component = $this->getSchemaComponent($row);

            if ($component instanceof Component) {
                $component->partiallyRender();
            }
        }
    }

    public function saveFieldValue(string $field, mixed $value, string $seen): void
    {
        if ($this->refusesDeletedRecord()) {
            return;
        }

        $editable = $this->guardedField($field);
        abort_unless($editable instanceof EditableField, 403);

        if ($editable->holds($this->crmRecord(), $value)) {
            return;
        }

        $previous = [$this->editingField, $this->editingRow, $this->editSeen, $this->inlineEditData];

        $this->editingField = $field;
        $this->editingRow = null;
        $this->editSeen = $seen;
        $this->inlineEditData = Arr::undot([$editable->statePath() => $value]);
        unset($this->cachedSchemas['inlineEditForm']);
        $saved = false;

        try {
            $saved = $this->saveOpenEdit();
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title((string) collect($exception->errors())->flatten()->first())->send();
        } finally {
            if (! $saved) {
                [$this->editingField, $this->editingRow, $this->editSeen, $this->inlineEditData] = $previous;
            }

            unset($this->cachedSchemas['inlineEditForm']);
        }
    }

    private function guardedField(?string $key): ?EditableField
    {
        if ($key === null || $this->isEmbedded || ! EditableField::canEdit($this->crmRecord())) {
            return null;
        }

        return EditableField::resolve($this->crmRecord(), $key, self::nativeKeys());
    }

    private function saveEditableField(EditableField $field, mixed $value): bool
    {
        try {
            $field->save($this->editingUser(), $this->crmRecord(), $value, $this->editSeen);
        } catch (StaleRecordException) {
            $this->reloadRecord();
            $this->notifyRefused('stale');
            $this->dispatch('inline-edit-refused', row: $this->editingRow);

            return false;
        }

        $this->refreshRelatedRecordCounts();
        $this->dispatch('inline-edit-saved', row: $this->editingRow);

        return true;
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function editableField(array $arguments): ?EditableField
    {
        $key = $arguments['field'] ?? null;

        return is_string($key) ? EditableField::resolve($this->crmRecord(), $key, self::nativeKeys()) : null;
    }

    #[On('related-records-changed')]
    #[On('related-record-created')]
    public function refreshRelatedRecordCounts(): void
    {
        $this->forceRender();
        $this->dispatch(RecordOverview::REFRESH_EVENT);
    }

    #[On('favorites-updated')]
    public function refreshFavoriteActions(): void
    {
        $this->forceRender();
    }

    private function quickActions(): Actions
    {
        return Actions::make([
            ...($this->isEmbedded ? [] : $this->phoneQuickActions()),
            ComposeEmailAction::make()->size(Size::Small)->extraAttributes(['data-phone-label' => __('filament/record-page.phone.email')]),
            $this->quickCreateAction(CreateAction::make('createNote'), __('filament/record-page.actions.new_note'))
                ->extraAttributes(['data-phone-label' => __('filament/record-page.phone.note')])
                ->model(Note::class)
                ->icon(CrmEntity::Note->icon())
                ->authorize(fn (): bool => Gate::allows('create', Note::class))
                ->relationship(fn (): MorphToMany => $this->crmRecord()->notes())
                ->schema(fn (Schema $schema): Schema => NoteForm::get($schema, [$this->crmRecord()->getTable()])),
            $this->quickCreateAction(CreateTaskAction::make('createTask'), __('filament/record-page.actions.new_task'))
                ->extraAttributes(['data-phone-label' => __('filament/record-page.phone.task')])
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
     * @return OverviewTabs
     */
    private function overviewTabs(): array
    {
        $tabs = ['activity' => 'ActivityLogRelationManager', 'notes' => 'NotesRelationManager', 'tasks' => 'TasksRelationManager', 'emails' => 'EmailsRelationManager'];

        return array_map(function (string $basename): ?array {
            foreach ($this->getCachedRelationManagers() as $key => $manager) {
                if (is_string($manager) && is_subclass_of($manager, RelationManager::class) && class_basename($manager) === $basename) {
                    return ['key' => (string) $key, 'manager' => $manager];
                }
            }

            return null;
        }, $tabs);
    }

    /**
     * @param  'stale'|'deleted'  $reason
     */
    private function notifyRefused(string $reason): void
    {
        Notification::make()
            ->warning()
            ->title(__("filament/record-page.inline_edit.{$reason}"))
            ->send();
    }

    /** @return class-string<FilamentResource> */
    private function crmResource(): string
    {
        $resource = static::getResource();
        abort_unless(is_subclass_of($resource, FilamentResource::class), 404);

        return $resource;
    }

    private function editingUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return array<int, string>
     */
    private static function nativeKeys(): array
    {
        return array_map(fn (Entry $entry): string => $entry->getName(), static::nativeDetailEntries());
    }

    protected function reloadRecord(): void
    {
        $this->getRecord()->refresh()->load('customAttributeValues.customAttribute.options');

        $this->refreshRelatedRecordCounts();
    }

    private function crmRecord(): Company|People|Opportunity
    {
        /** @var Company|People|Opportunity */
        return $this->getRecord();
    }

    private function restoreRecordAction(): Action
    {
        return RestoreAction::make()
            ->authorize('restore')
            ->failureNotificationTitle(fn (RestoreAction $action): ?string => resolve(RestoreConflictMessage::class)->for($this->crmRecord(), $action->getRecordTitle(...)))
            ->after(function (): void {
                $this->reloadRecord();
                unset($this->cachedSchemas['infolist'], $this->cachedSchemas['content']);
            });
    }

    private function recordActions(): Actions
    {
        return Actions::make([
            ToggleFavoriteAction::make()->record($this->crmRecord()),
            EditAction::make()
                ->icon('lucide-square-pen')
                ->color('gray')
                ->size(Size::Small)
                ->hidden(fn (): bool => $this->crmRecord()->trashed())
                ->using(fn (array $data): Model => EditableField::update($this->editingUser(), $this->crmRecord(), $data))
                ->after(fn () => $this->refreshRelatedRecordCounts()),
            ActionGroup::make([
                ActionGroup::make([
                    Action::make('editOnPhone')
                        ->label(__('filament/record-page.phone.edit'))
                        ->icon('lucide-square-pen')
                        ->extraAttributes(['class' => 'fi-phone-only'])
                        ->authorize('update')
                        ->hidden(fn (): bool => $this->crmRecord()->trashed())
                        ->alpineClickHandler("close(); \$wire.mountAction('edit', {}, ".Js::from(['recordKey' => $this->crmRecord()->getKey(), 'schemaComponent' => 'infolist.recordActions']).')'),
                    Action::make('askOnPhone')
                        ->label(__('filament/record-page.phone.ask', ['name' => (string) config('chat.assistant_name')]))
                        ->icon('lucide-messages-square')
                        ->extraAttributes(['class' => 'fi-phone-only'])
                        ->alpineClickHandler("close(); window.Livewire.dispatch('chat:open-panel')"),
                ])->dropdown(false),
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
                $this->restoreRecordAction(),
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
