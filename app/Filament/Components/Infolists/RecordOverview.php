<?php

declare(strict_types=1);

namespace App\Filament\Components\Infolists;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\NoteField;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Filament\Components\PhoneValue;
use App\Filament\Resources\OpportunityResource;
use App\Livewire\App\RecordOverview\ActivityPreview;
use App\Livewire\App\RecordOverview\RelatedPreview;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeValue;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\PlainText;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Pages\Page;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Livewire\Livewire as LivewireManager;
use Relaticle\EmailIntegration\Filament\Infolists\CommunicationIntelligenceInfolist;

/**
 * @phpstan-type OpenTask array{id: string, title: string, due: ?CarbonInterface, assignee: ?User, canUpdate: bool}
 * @phpstan-type OverviewTabs array<'activity'|'notes'|'tasks'|'emails', array{key: string, manager: class-string<RelationManager>}|null>
 */
final readonly class RecordOverview
{
    public const string NEXT_TASK = 'next_task';

    public const string LAST_INTERACTION = 'last_interaction_at';

    public const string STAGE_PROGRESS = 'stage_progress';

    public const string EDIT_TASK_ACTION = 'editTask';

    public const string EDIT_NOTE_ACTION = 'editNote';

    public const string REFRESH_EVENT = 'record-overview-refresh';

    private const int LISTED_ITEMS = 3;

    private const int LISTED_OPPORTUNITIES = 5;

    private const string FROM_CHILD = '$wire.$parent';

    /**
     * @param  array<int, Entry>  $nativeEntries
     * @param  array<int, string>  $highlights
     * @param  OverviewTabs  $tabs
     * @param  class-string<Page>  $pageClass
     * @return array<int, Component>
     */
    public static function components(Company|People|Opportunity $record, array $nativeEntries, array $highlights, array $tabs, string $pageClass, bool $canUpdate): array
    {
        $openTasks = self::openTasks($record)['items'];

        return [
            Group::make([
                self::phoneNextTask($openTasks->first()),
                RecordDetails::highlights(self::highlightEntries($record, $nativeEntries, $highlights, $openTasks, $canUpdate), $canUpdate),
                self::activity($tabs['activity']['key'] ?? null),
                Livewire::make(RelatedPreview::class, [...self::deferOnPageLoad(), 'tabs' => $tabs, 'pageClass' => $pageClass])
                    ->key('relatedPreview'),
            ])
                ->model($record)
                ->extraAttributes(['class' => 'fi-record-overview']),
        ];
    }

    /**
     * @return Collection<int, mixed>
     */
    public static function latestActivity(Company|People|Opportunity $record): Collection
    {
        return $record->timeline()->paginate(self::LISTED_ITEMS)->getCollection();
    }

    /**
     * @param  OverviewTabs  $tabs
     * @param  class-string<Page>  $pageClass
     * @return array<int, array<string, mixed>>
     */
    public static function relatedSections(Company|People|Opportunity $record, array $tabs, string $pageClass): array
    {
        ['count' => $openTaskCount, 'items' => $openTasks] = self::openTasks($record);
        $count = fn (string $tab): ?string => isset($tabs[$tab]) ? $tabs[$tab]['manager']::getBadge($record, $pageClass) : null;

        $sections = [
            self::section('notes', $count('notes'), $tabs['notes']['key'] ?? null, self::noteItems($record), Gate::allows('create', Note::class) ? 'createNote' : null, __('filament/record-page.actions.new_note')),
            self::section('tasks', (string) $openTaskCount, $tabs['tasks']['key'] ?? null, self::taskItems($openTasks), Gate::allows('create', Task::class) ? 'createTask' : null, __('filament/record-page.actions.new_task'), $count('tasks')),
        ];

        if (isset($tabs['emails'])) {
            $sections[] = self::section('emails', $count('emails'), $tabs['emails']['key']);
        }

        // On a phone the tabs above already lead to notes, tasks and emails. Opportunities have no tab.
        return [
            ...array_map(static fn (array $section): array => [...$section, 'class' => 'max-sm:hidden'], $sections),
            ...self::opportunitySections($record),
        ];
    }

    /**
     * @param  OverviewTabs  $tabs
     * @return array<int, array{label: string, loading: true, class: string}>
     */
    public static function loadingSections(array $tabs, bool $listsOpportunities): array
    {
        return array_map(
            fn (string $section): array => [
                'label' => __("filament/record-page.overview.{$section}"),
                'loading' => true,
                'class' => $section === 'opportunities' ? 'sm:hidden' : 'max-sm:hidden',
            ],
            ['notes', 'tasks', ...(isset($tabs['emails']) ? ['emails'] : []), ...($listsOpportunities ? ['opportunities'] : [])],
        );
    }

    /**
     * @return array{lazy: bool}
     */
    private static function deferOnPageLoad(): array
    {
        return ['lazy' => ! LivewireManager::isLivewireRequest()];
    }

    /**
     * @param  array<int, Entry>  $nativeEntries
     * @param  array<int, string>  $names
     * @param  Collection<int, OpenTask>  $openTasks
     * @return array<int, Entry>
     */
    private static function highlightEntries(Company|People|Opportunity $record, array $nativeEntries, array $names, Collection $openTasks, bool $canUpdate): array
    {
        $entries = RecordDetails::entries($record, $nativeEntries);

        return collect($names)
            ->map(fn (string $name): ?Entry => match ($name) {
                self::NEXT_TASK => self::nextTaskEntry($openTasks->first()),
                self::LAST_INTERACTION => self::lastInteractionEntry()->state(CommunicationIntelligenceInfolist::lastInteractionAt($record)),
                self::STAGE_PROGRESS => $record instanceof Opportunity ? self::stageEntry($record, $canUpdate) : null,
                default => self::withRecordState($entries->get($name), $record),
            })
            ->filter()
            ->values()
            ->all();
    }

    private static function withRecordState(?Entry $entry, Company|People|Opportunity $record): ?Entry
    {
        if (! $entry instanceof Entry || str_starts_with($entry->getName(), 'custom_attributes.')) {
            return $entry;
        }

        return $entry->state(data_get($record, $entry->getName()));
    }

    /**
     * @param  OpenTask|null  $task
     */
    private static function nextTaskEntry(?array $task): ViewEntry
    {
        return ViewEntry::make(self::NEXT_TASK)
            ->label(__('filament/record-page.overview.next_task'))
            ->beforeLabel(Icon::make(CrmEntity::Task->icon()))
            ->view('filament.app.record-overview-next-task', [
                'task' => $task,
                'due' => $task === null || $task['due'] === null ? null : self::due($task['due']),
                'open' => $task === null ? null : self::mountRecordAction(self::EDIT_TASK_ACTION, ['task' => $task['id']]),
            ]);
    }

    /**
     * @param  OpenTask|null  $task
     */
    private static function phoneNextTask(?array $task): View
    {
        return View::make('filament.app.phone-record-next-task')
            ->visible($task !== null)
            ->viewData($task === null ? [] : [
                'task' => $task,
                'due' => $task['due'] === null ? null : self::due($task['due']),
                'open' => self::mountRecordAction(self::EDIT_TASK_ACTION, ['task' => $task['id']]),
            ]);
    }

    private static function lastInteractionEntry(): TextEntry
    {
        return TextEntry::make(self::LAST_INTERACTION)
            ->label(__('filament/record-page.overview.last_interaction'))
            ->beforeLabel(Icon::make('lucide-messages-square'))
            ->since()
            ->dateTimeTooltip()
            ->placeholder(__('filament/record-page.overview.no_interaction'));
    }

    private static function stageEntry(Opportunity $record, bool $canUpdate): ?Entry
    {
        $field = CustomAttribute::query()
            ->forEntity(Opportunity::class)
            ->where('code', OpportunityField::STAGE->value)
            ->with('options')
            ->first();

        if (! $field instanceof CustomAttribute) {
            return null;
        }

        $current = (string) $record->getCustomAttributeValue($field);
        $colorsEnabled = $field->settings->enable_option_colors ?? false;
        $key = 'custom_attributes.'.OpportunityField::STAGE->value;
        $canSave = $canUpdate && EditableField::resolve($record, $key, []) instanceof EditableField;

        return ViewEntry::make(self::STAGE_PROGRESS)
            ->label($field->name)
            ->beforeLabel(Icon::make('lucide-chart-no-axes-column'))
            ->view('filament.app.record-overview-stage', [
                'field' => $canSave ? $key : null,
                'loadedAt' => $record->updated_at?->toIso8601String(),
                'stages' => $field->options->map(fn (CustomAttributeOption $option): array => [
                    'id' => (string) $option->getKey(),
                    'name' => (string) $option->getAttribute('name'),
                    'color' => $colorsEnabled ? ($option->settings->color ?? null) : null,
                    'current' => (string) $option->getKey() === $current,
                ])->values()->all(),
            ]);
    }

    private static function activity(?string $tabKey): Section
    {
        return Section::make(__('filament/record-page.overview.activity'))
            ->contained(false)
            ->headerActions(array_filter([
                $tabKey === null ? null : Action::make('viewAllActivity')
                    ->label(__('filament/record-page.overview.view_all'))
                    ->link()
                    ->color('gray')
                    ->alpineClickHandler(self::selectTab($tabKey)),
            ]))
            ->schema([
                Livewire::make(ActivityPreview::class, self::deferOnPageLoad())->key('activityPreview'),
            ])
            ->extraAttributes(['class' => 'fi-record-overview-section']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    private static function section(string $section, ?string $count, ?string $tabKey, array $items = [], ?string $createAction = null, string $createLabel = '', ?string $tabCount = null): array
    {
        return [
            'label' => __("filament/record-page.overview.{$section}"),
            'count' => $count ?? '0',
            'empty' => (int) $count === 0 ? __("filament/record-page.overview.empty_{$section}") : null,
            'emptyIcon' => match ($section) {
                'notes' => CrmEntity::Note->icon(),
                'tasks' => CrmEntity::Task->icon(),
                default => 'lucide-mail',
            },
            'viewAll' => $tabKey === null || (int) ($tabCount ?? $count) === 0 ? null : self::selectTab($tabKey, self::FROM_CHILD),
            'create' => $createAction === null ? null : self::mountQuickAction($createAction),
            'createLabel' => $createLabel,
            'items' => $items,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function opportunitySections(Company|People|Opportunity $record): array
    {
        if ($record instanceof Opportunity || Gate::denies('viewAny', Opportunity::class)) {
            return [];
        }

        $related = Opportunity::query()->where($record instanceof Company ? 'company_id' : 'contact_id', $record->getKey());
        $opportunities = (clone $related)->with('customAttributeValues.customAttribute.options')->latest()->limit(self::LISTED_OPPORTUNITIES)->get();

        if ($opportunities->isEmpty()) {
            return [];
        }

        $fields = resolve(WorkspaceCustomAttributes::class)->forEntity($record->workspace_id, CrmEntity::Opportunity->value)->where('active', true)->keyBy('code');
        $value = static fn (Opportunity $opportunity, OpportunityField $field): ?string => $fields->has($field->value) ? PhoneValue::of($opportunity, $fields[$field->value]) : null;

        return [[
            'label' => __('filament/record-page.overview.opportunities'),
            'count' => (string) $related->count(),
            'class' => 'sm:hidden',
            'items' => $opportunities->map(static fn (Opportunity $opportunity): array => [
                'title' => $opportunity->name,
                'snippet' => $value($opportunity, OpportunityField::STAGE),
                'icon' => CrmEntity::Opportunity->icon(),
                'author' => null,
                'assignee' => null,
                'due' => null,
                'time' => $value($opportunity, OpportunityField::AMOUNT),
                'url' => OpportunityResource::getUrl('view', [$opportunity]),
            ])->all(),
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function noteItems(Company|People|Opportunity $record): array
    {
        $bodyField = CustomAttribute::query()->forEntity(Note::class)->where('code', NoteField::BODY->value)->first();

        return $record->notes()
            ->with(['customAttributeValues.customAttribute', 'creator'])
            ->latest('notes.created_at')
            ->limit(self::LISTED_ITEMS)
            ->get()
            ->map(fn (Note $note): array => [
                'title' => (string) $note->title,
                'snippet' => $bodyField instanceof CustomAttribute ? Str::limit(PlainText::fromHtml((string) $note->getCustomAttributeValue($bodyField)), 120) : null,
                'icon' => CrmEntity::Note->icon(),
                'author' => $note->creator,
                'assignee' => null,
                'due' => null,
                'time' => $note->created_at?->diffForHumans(),
                'open' => self::mountRecordAction(self::EDIT_NOTE_ACTION, ['note' => (string) $note->getKey()], self::FROM_CHILD),
            ])
            ->all();
    }

    /**
     * @param  Collection<int, OpenTask>  $openTasks
     * @return array<int, array<string, mixed>>
     */
    private static function taskItems(Collection $openTasks): array
    {
        return $openTasks
            ->take(self::LISTED_ITEMS)
            ->map(fn (array $task): array => [
                'title' => $task['title'],
                'snippet' => null,
                'icon' => 'lucide-circle',
                'author' => null,
                'assignee' => $task['assignee'],
                'due' => $task['due'] === null ? null : self::due($task['due']),
                'time' => null,
                'open' => self::mountRecordAction(self::EDIT_TASK_ACTION, ['task' => $task['id']], self::FROM_CHILD),
            ])
            ->all();
    }

    /**
     * @return array{label: string, tone: string}
     */
    private static function due(CarbonInterface $due): array
    {
        $local = $due->clone()->setTimezone(FilamentTimezone::get());
        $date = $local->isoFormat($local->isCurrentYear() ? __('formats.iso.date_without_year') : 'll');

        return match (true) {
            $local->isPast() => ['label' => $date, 'tone' => 'overdue'],
            $local->isToday() => ['label' => __('filament/record-page.overview.today'), 'tone' => 'today'],
            $local->isTomorrow() => ['label' => __('filament/record-page.overview.tomorrow'), 'tone' => 'upcoming'],
            default => ['label' => $date, 'tone' => 'upcoming'],
        };
    }

    private static function selectTab(string $tabKey, string $wire = '$wire'): string
    {
        return $wire.'.set(\'activeRelationManager\', '.Js::from($tabKey).')';
    }

    private static function mountQuickAction(string $name): string
    {
        return self::FROM_CHILD.'.mountAction('.Js::from($name).', {}, '.Js::from(['schemaComponent' => 'infolist.quickActions']).')';
    }

    /**
     * @param  array<string, string>  $arguments
     */
    private static function mountRecordAction(string $name, array $arguments, string $wire = '$wire'): string
    {
        return $wire.'.mountAction('.Js::from($name).', '.Js::from($arguments).')';
    }

    /**
     * @return array{count: int, items: Collection<int, OpenTask>}
     */
    private static function openTasks(Company|People|Opportunity $record): array
    {
        $fields = CustomAttribute::query()
            ->forEntity(Task::class)
            ->whereIn('code', [TaskField::DUE_DATE->value, TaskField::STATUS->value])
            ->with('options')
            ->get()
            ->keyBy('code');

        $dueField = $fields->get(TaskField::DUE_DATE->value);
        $statusField = $fields->get(TaskField::STATUS->value);
        $terminalOptionIds = $statusField instanceof CustomAttribute ? $statusField->terminalOptionIds() : [];

        $openTasks = $record->tasks()
            ->when($statusField instanceof CustomAttribute && $terminalOptionIds !== [], fn (Builder $tasks): Builder => $tasks->whereDoesntHave(
                'customAttributeValues',
                fn (Builder $value): Builder => $value->whereBelongsTo($statusField)->whereIn('string_value', $terminalOptionIds),
            ));

        $items = (clone $openTasks)
            ->with(['customAttributeValues.customAttribute', 'assignees'])
            ->when($dueField instanceof CustomAttribute, fn (Builder $tasks): Builder => $tasks->orderBy(
                CustomAttributeValue::query()
                    ->select('datetime_value')
                    ->whereBelongsTo($dueField)
                    ->whereColumn('entity_id', 'tasks.id')
                    ->where('entity_type', (new Task)->getMorphClass()),
            ))
            ->orderBy('tasks.id')
            ->limit(self::LISTED_ITEMS)
            ->get()
            ->map(fn (Task $task): array => [
                'id' => (string) $task->getKey(),
                'title' => (string) $task->title,
                'due' => self::dueDate($task, $dueField),
                'assignee' => $task->assignees->first(),
                'canUpdate' => Gate::allows('update', $task),
            ]);

        return ['count' => $openTasks->count(), 'items' => $items];
    }

    private static function dueDate(Task $task, ?CustomAttribute $dueField): ?CarbonInterface
    {
        if (! $dueField instanceof CustomAttribute) {
            return null;
        }

        $due = $task->getCustomAttributeValue($dueField);

        return $due instanceof CarbonInterface ? $due : null;
    }
}
