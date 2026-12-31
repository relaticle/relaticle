<?php

declare(strict_types=1);

namespace App\Filament\Pages\Workspace;

use App\Domain\Workspaces\Support\AuditedRecords;
use App\Domain\Workspaces\Support\AuditLabels;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Models\ActivityLog\Activity;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLog\ActivityChangeSummary;
use App\Support\ActivityLog\ActivityValue;
use App\Support\CanonicalRecordUrl;
use App\Web\Workspaces\Controllers\ActivityController;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Override;
use Relaticle\ImportWizard\Filament\Pages\ImportHistory;

/**
 * The workspace audit trail: who changed or deleted which record, and when.
 *
 * A record's own timeline disappears with the record on a permanent delete, so
 * this page reads the activity rows directly. They outlive their subject, and
 * the name captured in the delete payload still identifies what was destroyed.
 */
final class ActivityLog extends Page implements HasTable
{
    use HasWorkspaceSettingsNavigation;
    use InteractsWithTable;

    /** Characters of each side of a diff the table shows before the title takes over. */
    private const int VALUE_LENGTH = 60;

    /** Characters of the full sentence the title carries before it, too, is clipped. */
    private const int TITLE_LENGTH = 240;

    /** @var array<int|string, list<array{label: string, old: string, new: string, full: array{old: string, new: string}|null}>> */
    private array $changeRows = [];

    protected static string|BackedEnum|null $navigationIcon = 'lucide-clock';

    protected static ?string $slug = 'workspace/activity';

    protected static string|array $routeMiddleware = 'react.pages:'.ActivityController::class;

    protected string $view = 'filament.pages.workspace.activity-log';

    /**
     * Filament binds these on resource list pages but not on a plain page, so a
     * filtered audit view could not be reloaded, bookmarked, or handed to a
     * colleague. Declared here to match every other table in the app.
     *
     * @var array<string, mixed>|null
     */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    #[Url(as: 'sort')]
    public ?string $tableSort = null;

    private ?AuditedRecords $auditedRecords = null;

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Workspace) {
            return false;
        }

        $user = auth()->user();

        return $user instanceof User && $user->can('viewActivity', $tenant);
    }

    public function mount(): void
    {
        abort_unless(self::canAccess(), 403);
    }

    public static function getLabel(): string
    {
        return __('workspaces.tabs.activity');
    }

    public function getTitle(): string
    {
        return __('workspaces.tabs.activity');
    }

    /**
     * The search term belongs in the URL for the same reason the filters do, but
     * it cannot get there the same way: Filament's `InteractsWithTable` declares
     * `$tableSearch` untyped, so redeclaring it here to carry a `#[Url]` is a
     * fatal property-composition conflict. Livewire's query-string map attaches
     * the same binding without touching the property.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function queryString(): array
    {
        return [
            'tableSearch' => ['as' => 'search', 'except' => ''],
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->onePerSave()->inAuditTrail()->with('causer'))
            ->defaultSort('created_at', 'desc')
            ->stackedOnMobile()
            ->recordUrl($this->subjectUrl(...))
            ->searchPlaceholder(__('workspaces.activity.search_placeholder'))
            ->emptyStateIcon(fn (): string => $this->isFiltered() ? 'lucide-search' : 'lucide-clock')
            ->emptyStateHeading(fn (): string => $this->isFiltered()
                ? __('workspaces.activity.no_results.heading')
                : __('workspaces.activity.empty.heading'))
            ->emptyStateDescription(fn (): string => $this->isFiltered()
                ? __('workspaces.activity.no_results.description')
                : __('workspaces.activity.empty.description'))
            ->emptyStateActions([
                Action::make('clearFilters')
                    ->label(__('workspaces.activity.no_results.action'))
                    ->icon('lucide-x')
                    ->color('gray')
                    ->visible(fn (): bool => $this->isFiltered())
                    ->action(function (): void {
                        $this->resetTableSearch();
                        $this->removeTableFilters();
                    }),
            ])
            ->columns($this->columns())
            ->filters([
                SelectFilter::make('event')
                    ->label(__('workspaces.activity.filters.event'))
                    ->options(AuditLabels::events())
                    ->query(function (Builder $query, array $data): Builder {
                        /** @var Builder<Activity> $query */
                        return filled($data['value'] ?? null) ? $query->ofEvent($data['value']) : $query;
                    }),
                SelectFilter::make('subject_type')
                    ->label(__('workspaces.activity.filters.subject_type'))
                    ->options(AuditLabels::types()),
                SelectFilter::make('causer')
                    ->label(__('workspaces.activity.filters.causer'))
                    ->options($this->causerOptions(...))
                    ->searchable()
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('causer_type', 'user')->where('causer_id', $data['value'])
                        : $query),
                SelectFilter::make('source')
                    ->label(__('workspaces.activity.filters.source'))
                    ->options(CreationSource::class)
                    ->query($this->filterBySource(...)),
                Filter::make('created_at')
                    ->schema([
                        DatePicker::make('from')->label(__('workspaces.activity.filters.from')),
                        DatePicker::make('until')->label(__('workspaces.activity.filters.until')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(filled($data['from'] ?? null), fn (Builder $q): Builder => $q->whereDate('activity_log.created_at', '>=', $data['from']))
                        ->when(filled($data['until'] ?? null), fn (Builder $q): Builder => $q->whereDate('activity_log.created_at', '<=', $data['until'])))
                    ->indicateUsing($this->dateIndicators(...)),
            ]);
    }

    /**
     * @return array<int, Column>
     */
    private function columns(): array
    {
        return [
            TextColumn::make('created_at')
                ->label(__('workspaces.activity.columns.created_at'))
                ->extraCellAttributes(fn (Activity $record): array => [
                    'data-column-trailing' => '1',
                    'data-phone-date' => $record->created_at?->diffForHumans(short: true),
                ])
                ->since()
                ->dateTimeTooltip()
                ->sortable(),
            TextColumn::make('causer.name')
                ->label(__('workspaces.activity.columns.causer'))
                ->weight(FontWeight::Medium)
                ->placeholder(fn (Activity $record): string => $record->causerLabel()),
            TextColumn::make('source')
                ->label(__('workspaces.activity.columns.source'))
                ->badge()
                ->visibleFrom('sm')
                ->placeholder(ActivityValue::EMPTY),
            TextColumn::make('event')
                ->label(__('workspaces.activity.columns.event'))
                ->badge()
                ->icon(fn (?string $state): string => AuditLabels::eventIcon($state))
                ->color(fn (?string $state): string => AuditLabels::eventTone($state))
                ->formatStateUsing(fn (?string $state): string => AuditLabels::event($state)),
            TextColumn::make('subject_type')
                ->label(__('workspaces.activity.columns.subject_type'))
                ->visibleFrom('sm')
                ->color('gray')
                ->icon(fn (?string $state): ?string => AuditLabels::typeIcon($state))
                ->formatStateUsing(fn (?string $state): string => AuditLabels::type($state)),
            TextColumn::make('subject_id')
                ->label(__('workspaces.activity.columns.record'))
                ->extraCellAttributes(['data-column-title' => '1'])
                ->state(fn (Activity $record): string => $this->auditedRecords()->nameIn($record))
                ->weight(FontWeight::Medium)
                ->color(fn (Activity $record): ?string => $this->auditedRecords()->exists($record) ? null : 'gray')
                ->tooltip($this->destroyedNotice(...))
                ->searchable(query: function (Builder $query, string $search): Builder {
                    /** @var Builder<Activity> $query */
                    $tenant = Filament::getTenant();

                    return $tenant instanceof Workspace ? $query->aboutRecordNamed($tenant, $search) : $query;
                })
                ->wrap(),
            $this->changesColumn(),
        ];
    }

    private function auditedRecords(): AuditedRecords
    {
        if ($this->auditedRecords instanceof AuditedRecords) {
            return $this->auditedRecords;
        }

        $records = $this->getTableRecords();

        return $this->auditedRecords = AuditedRecords::of($records instanceof Collection ? $records->all() : $records->items());
    }

    private function changesColumn(): TextColumn
    {
        return TextColumn::make('batch_uuid')
            ->label(__('workspaces.activity.columns.changes'))
            ->extraCellAttributes(fn (Activity $record): array => $this->changes($record) === [] ? [] : ['data-phone-line' => '1'])
            ->state($this->changes(...))
            ->formatStateUsing($this->changeLine(...))
            ->listWithLineBreaks()
            ->limitList(1)
            ->placeholder(ActivityValue::EMPTY)
            ->description($this->slideOverHint(...))
            ->action($this->viewChangesAction());
    }

    /**
     * A save that moved one field is the common case and reads inline. Anything
     * longer would stretch the row and truncate the values that make it worth
     * reading, so the rest opens in a slide-over where the whole diff fits.
     */
    private function viewChangesAction(): Action
    {
        return Action::make('viewChanges')
            ->label(__('workspaces.activity.changes_modal.trigger'))
            ->slideOver()
            ->modalHeading(fn (Activity $record): string => $this->auditedRecords()->nameIn($record))
            ->modalDescription($this->changesDescription(...))
            ->modalIcon(fn (Activity $record): string => AuditLabels::eventIcon($record->event))
            ->modalContent(fn (Activity $record): View => view('filament.pages.workspace.activity-changes', [
                'rows' => $this->changes($record),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('workspaces.activity.changes_modal.close'))
            ->visible(fn (Activity $record): bool => $this->needsSlideOver($this->changes($record)));
    }

    /**
     * @return list<array{label: string, old: string, new: string, full: array{old: string, new: string}|null}>
     */
    private function changes(Activity $record): array
    {
        return $this->changeRows[$record->getKey()] ??= ActivityChangeSummary::for($record);
    }

    private function slideOverHint(Activity $record): ?HtmlString
    {
        $rows = $this->changes($record);

        if (! $this->needsSlideOver($rows)) {
            return null;
        }

        return new HtmlString(view('filament.pages.workspace.activity-more', [
            'label' => count($rows) > 1
                ? __('workspaces.activity.changes_modal.trigger')
                : __('workspaces.activity.changes_modal.trigger_full'),
        ])->render());
    }

    /**
     * @param  list<array{label: string, old: string, new: string, full: array{old: string, new: string}|null}>  $rows
     */
    private function needsSlideOver(array $rows): bool
    {
        if (count($rows) > 1) {
            return true;
        }

        return array_any($rows, fn (array $row): bool => $row['full'] !== null);
    }

    /**
     * The row's own timestamp is converted for the reader by the column, which
     * reads `FilamentTimezone` itself. Nothing does that for a string built by
     * hand, so the same instant printed here has to be converted here too.
     */
    private function changesDescription(Activity $record): string
    {
        return implode(' · ', [
            AuditLabels::type($record->subject_type),
            AuditLabels::event($record->event),
            $record->causerLabel(),
            $record->created_at?->copy()->setTimezone(FilamentTimezone::get())->isoFormat('lll') ?? ActivityValue::EMPTY,
        ]);
    }

    private function destroyedNotice(Activity $record): ?string
    {
        if ($record->subject_type === AuditLabels::importType()) {
            return null;
        }

        if ($this->auditedRecords()->exists($record)) {
            return null;
        }

        return __('workspaces.activity.record_destroyed');
    }

    /**
     * Tasks and notes have no record page of their own, so their canonical URL
     * is the index deep link that opens the edit modal, the same URL the search
     * tools and digest emails publish, built by the same class.
     */
    private function subjectUrl(Activity $record): ?string
    {
        $entity = CrmEntity::tryFrom((string) $record->subject_type);
        $tenant = Filament::getTenant();

        if (in_array($record->subject_type, AuditLabels::attributeTypes(), true) && $tenant instanceof Workspace) {
            return CustomAttributes::getUrl(tenant: $tenant);
        }

        if ($record->subject_type === AuditLabels::importType() && $tenant instanceof Workspace) {
            return ImportHistory::getUrl(tenant: $tenant);
        }

        if (! $entity instanceof CrmEntity || ! $tenant instanceof Workspace) {
            return null;
        }

        if (! $this->auditedRecords()->exists($record)) {
            return null;
        }

        return (new CanonicalRecordUrl)->build($entity, (string) $record->subject_id, $tenant);
    }

    /**
     * Reads as one sentence (field, what it was, what it became) with the
     * before struck through so the after is what the eye lands on. The title
     * carries the same sentence in plain text, which is what a reader gets back
     * when a long value wraps or is clipped. It is capped too: a rich-editor
     * body arrives here stripped but not shortened, and uncapped it would ship
     * the whole note into the title of every row on the page.
     *
     * @param  array{label: string, old: string, new: string, full: array{old: string, new: string}|null}  $state
     */
    private function changeLine(array $state): HtmlString
    {
        return new HtmlString(view('filament.pages.workspace.activity-line', [
            'label' => $state['label'],
            'old' => Str::limit($state['old'], self::VALUE_LENGTH),
            'new' => Str::limit($state['new'], self::VALUE_LENGTH),
            'title' => Str::limit($state['label'].': '.$state['old'].' → '.$state['new'], self::TITLE_LENGTH),
        ])->render());
    }

    /**
     * @param  Builder<Activity>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<Activity>
     */
    private function filterBySource(Builder $query, array $data): Builder
    {
        $value = $data['value'] ?? null;
        $source = is_string($value) ? CreationSource::tryFrom($value) : null;

        if (! $source instanceof CreationSource) {
            return $query;
        }

        return $query->fromSource($source);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<Indicator>
     */
    private function dateIndicators(array $data): array
    {
        $indicators = [];

        foreach (['from', 'until'] as $field) {
            $value = $data[$field] ?? null;

            if (! is_string($value) || $value === '') {
                continue;
            }

            $indicators[] = Indicator::make(__('workspaces.activity.filters.'.$field).': '.$value)
                ->removeField($field);
        }

        return $indicators;
    }

    /**
     * The indicator bar is already the answer to "is anything narrowing this
     * table": it unions the search term, the per-column searches and every
     * filter's own indicators, so the empty state cannot disagree with the
     * chips the reader can see above it.
     */
    private function isFiltered(): bool
    {
        return $this->getTable()->getFilterIndicators() !== [];
    }

    /**
     * @return array<string, string>
     */
    private function causerOptions(): array
    {
        $tenant = Filament::getTenant();

        if (! $tenant instanceof Workspace) {
            return [];
        }

        return $tenant->allUsers()
            ->sortBy('name')
            ->mapWithKeys(fn (User $user): array => [(string) $user->getKey() => $user->name])
            ->all();
    }
}
