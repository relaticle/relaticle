<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Enums\CrmEntity;
use App\Filament\Actions\CopyToClipboardAction;
use App\Filament\Actions\CreateTaskAction;
use App\Filament\Actions\EditTaskAction;
use App\Filament\Actions\FavoriteMenuActions;
use App\Filament\Actions\ToggleFavoriteAction;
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
use App\Support\RecentRecords;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Infolists\Components\Entry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\TextSize;
use Filament\Support\Enums\Width;
use Filament\Support\Livewire\Partials\PartialsComponentHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\EmailIntegration\Filament\Actions\ComposeEmailAction;
use Relaticle\EmailIntegration\Filament\Infolists\CommunicationIntelligenceInfolist;
use Relaticle\Sequences\Filament\Actions\EnrollRecordsAction;
use Relaticle\Sequences\Queries\RunProgressQuery;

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

        $user = Filament::auth()->user();
        $ids = $user instanceof User ? resolve(RunProgressQuery::class)->forRecord($user, $this->crmRecord()) : [];
        $hidden = $user instanceof User ? resolve(RunProgressQuery::class)->hiddenOn($user, $this->crmRecord()) : [];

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
            View::make('sequences::components.record-runs')->visible($ids !== [] || $hidden !== [])->viewData(['ids' => $ids, 'hidden' => $hidden, 'recordId' => $this->crmRecord()->getKey()]),
            Group::make([
                View::make('filament.app.phone-record-details-bar'),
                RecordDetails::section($this->crmRecord(), static::nativeDetailEntries()),
                CommunicationIntelligenceInfolist::section()
                    ->contained(false)
                    ->extraAttributes(['class' => 'fi-record-rail-section']),
                RecordDetails::recordInfo(),
                View::make('filament.app.phone-record-details-edit')
                    ->visible(fn (): bool => ! $this->crmRecord()->trashed() && Gate::allows('update', $this->crmRecord())),
            ])->extraAttributes([
                'class' => 'fi-record-details-sheet',
                'data-sheet' => 'details',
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
                Gate::allows('update', $this->crmRecord()),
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

    #[On('related-records-changed')]
    #[On('related-record-created')]
    public function refreshRelatedRecordCounts(): void
    {
        $this->forceRender();
        $this->dispatch(RecordOverview::REFRESH_EVENT);
    }

    // A full render would drop the run panel, with its message and focus, as soon as its run or reminder ends.
    #[On('step-updated')]
    public function refreshOverviewAfterStep(): void
    {
        $highlights = $this->getSchema('content')?->getComponent(static fn (mixed $component): bool => $component instanceof Section
            && str_ends_with((string) $component->getKey(), RecordOverview::HIGHLIGHTS_KEY));

        if ($highlights instanceof Section) {
            $highlights->partiallyRender();
        } else {
            resolve(PartialsComponentHook::class)->skipPartialRender($this);
        }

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
            EnrollRecordsAction::make()->button()->hiddenLabel()->tooltip(__('sequences::enroll.heading'))->size(Size::Small)
                ->extraAttributes(['data-phone-label' => __('sequences::progress.submit')], merge: true),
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

    private function recordActions(): Actions
    {
        return Actions::make([
            ToggleFavoriteAction::make()->record($this->crmRecord()),
            EditAction::make()
                ->icon('lucide-square-pen')
                ->color('gray')
                ->size(Size::Small)
                ->after(function (): void {
                    $this->reloadRecord();
                }),
            ActionGroup::make([
                ActionGroup::make([
                    Action::make('editOnPhone')
                        ->label(__('filament/record-page.phone.edit'))
                        ->icon('lucide-square-pen')
                        ->extraAttributes(['class' => 'fi-phone-only'])
                        ->authorize('update')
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
