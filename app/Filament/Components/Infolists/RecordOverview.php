<?php

declare(strict_types=1);

namespace App\Filament\Components\Infolists;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Livewire\App\RecordOverview\ActivityPreview;
use App\Livewire\App\RecordOverview\RelatedPreview;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Presenters\RecordSummary;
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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;
use Livewire\Livewire as LivewireManager;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

/**
 * @phpstan-import-type OpenTask from RecordSummary
 *
 * @phpstan-type OverviewTabs array<'activity'|'notes'|'tasks'|'emails', array{key: string, manager: class-string<RelationManager>}|null>
 */
final readonly class RecordOverview
{
    public const string STAGE_PROGRESS = 'stage_progress';

    public const string EDIT_TASK_ACTION = 'editTask';

    public const string EDIT_NOTE_ACTION = 'editNote';

    public const string REFRESH_EVENT = 'record-overview-refresh';

    /**
     * @param  array<int, Entry>  $nativeEntries
     * @param  array<int, string>  $highlights
     * @param  OverviewTabs  $tabs
     * @param  class-string<Page>  $pageClass
     * @return array<int, Component>
     */
    public static function components(Company|People|Opportunity $record, array $nativeEntries, array $highlights, array $tabs, string $pageClass, bool $canUpdate): array
    {
        $openTasks = resolve(RecordSummary::class)->openTasks($record)['items'];

        return [
            Group::make([
                self::phoneNextTask($openTasks->first()),
                RecordDetails::highlights(self::highlightEntries($record, $nativeEntries, $highlights, $openTasks), $canUpdate),
                self::activity($tabs['activity']['key'] ?? null),
                Livewire::make(RelatedPreview::class, [...self::deferOnPageLoad(), 'tabs' => $tabs, 'pageClass' => $pageClass])
                    ->key('relatedPreview'),
            ])
                ->model($record)
                ->extraAttributes(['class' => 'fi-record-overview']),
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
    private static function highlightEntries(Company|People|Opportunity $record, array $nativeEntries, array $names, Collection $openTasks): array
    {
        $entries = RecordDetails::entries($record, $nativeEntries);
        /** @var User $viewer */
        $viewer = Auth::user();

        return collect($names)
            ->map(fn (string $name): ?Entry => match ($name) {
                RecordSummary::NEXT_TASK => self::nextTaskEntry($openTasks->first()),
                RecordSummary::LAST_INTERACTION => self::lastInteractionEntry()->state(resolve(EmailVisibilityService::class)->lastInteractionAt($record, $viewer)),
                self::STAGE_PROGRESS => $record instanceof Opportunity ? self::stageEntry($record) : null,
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
        return ViewEntry::make(RecordSummary::NEXT_TASK)
            ->label(__('filament/record-page.overview.next_task'))
            ->beforeLabel(Icon::make(CrmEntity::Task->icon()))
            ->view('filament.app.record-overview-next-task', [
                'task' => $task,
                'due' => $task === null || $task['due'] === null ? null : resolve(RecordSummary::class)->due($task['due'], FilamentTimezone::get()),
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
                'due' => $task['due'] === null ? null : resolve(RecordSummary::class)->due($task['due'], FilamentTimezone::get()),
                'open' => self::mountRecordAction(self::EDIT_TASK_ACTION, ['task' => $task['id']]),
            ]);
    }

    private static function lastInteractionEntry(): TextEntry
    {
        return TextEntry::make(RecordSummary::LAST_INTERACTION)
            ->label(__('filament/record-page.overview.last_interaction'))
            ->beforeLabel(Icon::make('lucide-messages-square'))
            ->since()
            ->dateTimeTooltip()
            ->placeholder(__('filament/record-page.overview.no_interaction'));
    }

    private static function stageEntry(Opportunity $record): ?Entry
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

        return ViewEntry::make(self::STAGE_PROGRESS)
            ->label($field->name)
            ->beforeLabel(Icon::make('lucide-chart-no-axes-column'))
            ->view('filament.app.record-overview-stage', [
                'stages' => $field->options->map(fn (CustomAttributeOption $option): array => [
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
                    ->alpineClickHandler('$wire.set(\'activeRelationManager\', '.Js::from($tabKey).')'),
            ]))
            ->schema([
                Livewire::make(ActivityPreview::class, self::deferOnPageLoad())->key('activityPreview'),
            ])
            ->extraAttributes(['class' => 'fi-record-overview-section']);
    }

    /**
     * @param  array<string, string>  $arguments
     */
    private static function mountRecordAction(string $name, array $arguments): string
    {
        return '$wire.mountAction('.Js::from($name).', '.Js::from($arguments).')';
    }
}
