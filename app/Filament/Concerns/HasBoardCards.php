<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Actions\Views\SaveBoardState;
use App\Actions\Views\SetCardAttributes;
use App\Data\BoardStateData;
use App\Enums\BoardCardSize;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Filament\Components\Infolists\RecordChipEntry;
use App\Filament\Tables\FilterBar\FilterField;
use App\Filament\Tables\FilterBar\FilterFieldCatalog;
use App\Models\CustomAttribute;
use App\Models\SavedView;
use App\Models\Task;
use App\Queries\Views\BoardCardAttributesQuery;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Text;
use Filament\Support\Enums\TextSize;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\CustomAttributes\Facades\CustomAttributes;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\Flowforge\Components\CardFlex;

trait HasBoardCards
{
    private const array CARD_RELATIONS = ['company' => 'company.media', 'contact' => 'contact.media', 'creator' => 'creator', 'assignees' => 'assignees'];

    /** @var array{id: string, view: ?string, keys: list<string>}|null */
    #[Locked]
    public ?array $cardRestore = null;

    /** @var list<string>|null */
    private ?array $cardAttributeKeyList = null;

    /** @var Collection<string, CustomAttribute>|null */
    private ?Collection $cardAttributeFieldList = null;

    public function addCardAttribute(mixed $key = null): void
    {
        if (! is_string($key) || ! in_array($key, $this->offeredCardAttributes(), true)) {
            return;
        }

        $this->changeCardAttributes(static fn (array $stored): array => [...$stored, $key]);
    }

    public function removeCardAttribute(mixed $key = null): void
    {
        if (is_string($key)) {
            $this->changeCardAttributes(static fn (array $stored): array => array_values(array_diff($stored, [$key])));
        }
    }

    public function reorderCardAttributes(mixed $keys = null): void
    {
        if (! is_array($keys) || ! array_all($keys, static fn (mixed $key): bool => is_string($key))) {
            return;
        }

        $this->changeCardAttributes(static fn (array $stored): array => BoardStateData::reorderColumns($stored, array_values(array_intersect(array_unique($keys), $stored))));
    }

    /**
     * @param  Closure(list<string>): list<string>  $change
     */
    private function changeCardAttributes(Closure $change): void
    {
        $saved = $this->writingBoardState(fn (?SavedView $view): BoardStateData => resolve(SetCardAttributes::class)->execute($this->viewSwitcherUser(), $this->viewSwitcherWorkspace(), $this->viewSwitcherEntity(), $change, $view, $this->groupBy));

        if ($saved instanceof BoardStateData) {
            $this->boardStateWritten($saved);
        }
    }

    /**
     * @return list<string>
     */
    private function offeredCardAttributes(): array
    {
        return resolve(BoardCardAttributesQuery::class)->get($this->viewSwitcherUser(), $this->viewSwitcherWorkspace(), $this->viewSwitcherEntity());
    }

    public function setBoardCardSize(mixed $size = null): void
    {
        $size = is_string($size) ? BoardCardSize::tryFrom($size) : null;

        if ($size instanceof BoardCardSize && $size !== $this->storedBoardState()->cardSize) {
            $this->saveCardSettings(['card_size' => $size->value]);
        }
    }

    public function setCardLabels(mixed $show = false): void
    {
        $this->saveCardSettings(['show_labels' => filter_var($show, FILTER_VALIDATE_BOOL)]);
    }

    public function setHideEmptyAttributes(mixed $hide = true): void
    {
        $this->saveCardSettings(['hide_empty' => filter_var($hide, FILTER_VALIDATE_BOOL)]);
    }

    public function restoreCardAttributes(): void
    {
        $previous = null;
        $this->saveCardSettings(static function (BoardStateData $stored) use (&$previous): array {
            $previous = $stored->cardAttributes;

            return ['card_attributes' => null];
        });

        if ($previous === null) {
            return;
        }

        $id = (string) Str::uuid();
        $this->cardRestore = ['id' => $id, 'view' => $this->activeSavedViewId, 'keys' => $previous];

        Notification::make()->success()->seconds(10)
            ->title(__('filament/pages/boards.view_settings.cards_restored'))
            ->actions([
                Action::make('undo')->label(__('filament/pages/boards.view_settings.undo'))
                    ->dispatch('undo-card-restore', ['id' => $id])->close(),
            ])->send();
    }

    #[On('undo-card-restore')]
    public function undoCardRestore(string $id): void
    {
        $restore = $this->cardRestore;
        if ($restore === null || $restore['id'] !== $id || $restore['view'] !== $this->activeSavedViewId) {
            return;
        }

        $this->cardRestore = null;
        $this->saveCardSettings(static fn (BoardStateData $stored): array => $stored->cardAttributes === null
            ? ['card_attributes' => $restore['keys']]
            : []);
    }

    protected function attributeEntity(): CrmEntity
    {
        return $this->viewSwitcherEntity();
    }

    protected function attributeCreated(CustomAttribute $field): void
    {
        if (CustomAttributeType::tryFrom($field->type)?->fitsOnCard() !== true) {
            Notification::make()->success()->title(__('filament/pages/boards.view_settings.attribute_created_off_card', ['name' => e($field->name)]))->send();

            return;
        }

        $this->addCardAttribute(FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX.$field->code);
        $this->notifyTableAttributeAdded($field);
    }

    /**
     * @return array{cardAttributes: list<array{key: string, label: string, icon: string}>, addableAttributes: list<array{key: string, label: string, icon: string}>, entityLabel: string, showLabels: bool, hideEmpty: bool, canResetCards: bool, canCreateAttribute: bool}
     */
    protected function cardSettingsView(): array
    {
        $shown = $this->cardAttributeKeys();
        $offered = $this->offeredCardAttributes();
        $columnKey = FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX.$this->boardColumnField()->code;
        $state = $this->storedBoardState();

        return [
            'cardAttributes' => array_map($this->cardAttributeRow(...), $shown),
            'addableAttributes' => array_map($this->cardAttributeRow(...), array_values(array_diff($offered, $shown, [$columnKey]))),
            'entityLabel' => static::getResource()::getModelLabel(),
            'showLabels' => $state->showLabels,
            'hideEmpty' => $state->hideEmpty,
            'canResetCards' => $state->cardAttributes !== null,
            'canCreateAttribute' => $this->canCreateTableAttribute(),
        ];
    }

    /**
     * @return array{key: string, label: string, icon: string}
     */
    private function cardAttributeRow(string $key): array
    {
        return ['key' => $key, 'label' => $this->cardAttributeLabel($key), 'icon' => $this->cardAttributeIcon($key)];
    }

    /** @param array<string, mixed>|Closure(BoardStateData): array<string, mixed> $settings */
    private function saveCardSettings(array|Closure $settings): void
    {
        $saved = $this->writingBoardState(fn (?SavedView $view): BoardStateData => resolve(SaveBoardState::class)->execute($this->viewSwitcherUser(), $this->viewSwitcherWorkspace(), $this->viewSwitcherEntity(), $settings, $view));

        if ($saved instanceof BoardStateData) {
            $this->boardStateWritten($saved);
        }
    }

    /**
     * @return list<string>
     */
    protected function cardAttributeKeys(): array
    {
        return $this->cardAttributeKeyList ??= $this->resolveCardAttributeKeys();
    }

    /**
     * @return list<string>
     */
    private function resolveCardAttributeKeys(): array
    {
        $entity = $this->viewSwitcherEntity();
        $chosen = $this->storedBoardState()->cardAttributes ?? $entity->defaultCardAttributes($this->boardColumnField()->code, $this->groupBy);
        $offered = $this->offeredCardAttributes();
        $columnKey = FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX.$this->boardColumnField()->code;

        return array_values(array_filter(
            array_unique($chosen),
            static fn (string $key): bool => $key !== $columnKey && in_array($key, $offered, true),
        ));
    }

    /**
     * @return Collection<string, CustomAttribute>
     */
    protected function cardAttributeFields(): Collection
    {
        return $this->cardAttributeFieldList ??= resolve(BoardCardAttributesQuery::class)->fields(
            $this->viewSwitcherUser(),
            $this->viewSwitcherWorkspace(),
            $this->viewSwitcherEntity(),
        );
    }

    protected function forgetBoardCards(): void
    {
        $this->cardAttributeKeyList = null;
        $this->cardAttributeFieldList = null;
    }

    /**
     * @return list<string>
     */
    protected function cardEagerLoads(): array
    {
        if ($this->storedBoardState()->cardSize === BoardCardSize::Compact) {
            return [];
        }

        $relations = array_intersect_key(self::CARD_RELATIONS, array_flip($this->cardAttributeKeys()));

        return array_values(array_merge($relations, isset($relations['company']) ? ['company.domainValue'] : []));
    }

    protected function cardAttributeLabel(string $key): string
    {
        $field = $this->cardCustomAttribute($key);

        return match (true) {
            $field instanceof CustomAttribute => $field->name,
            $key === 'description' => __('filament/pages/boards.card_attributes.description'),
            $key === 'checklist' => __('filament/pages/boards.card_attributes.checklist'),
            default => $this->cardNativeField($key)->label ?? $key,
        };
    }

    protected function cardAttributeIcon(string $key): string
    {
        $field = $this->cardCustomAttribute($key);

        return match (true) {
            $field instanceof CustomAttribute => $field->typeIcon(),
            $key === 'description' => 'lucide-text-align-start',
            $key === 'checklist' => 'lucide-circle-check',
            default => $this->cardNativeField($key)->icon ?? 'lucide-text-align-start',
        };
    }

    private function cardCustomAttribute(string $key): ?CustomAttribute
    {
        return str_starts_with($key, FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX)
            ? $this->cardAttributeFields()->get(substr($key, strlen(FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX)))
            : null;
    }

    private function cardNativeField(string $key): ?FilterField
    {
        $fields = FilterFieldCatalog::for($this->viewSwitcherEntity(), $this->viewSwitcherUser());

        return $fields[$key] ?? null;
    }

    /**
     * @return list<Component>
     */
    protected function boardCardComponents(): array
    {
        $components = $this->cardLeadingComponents();

        if ($this->storedBoardState()->cardSize === BoardCardSize::Compact) {
            return $components;
        }

        $packageEntries = $this->cardPackageEntries();
        $blocks = $this->blockCardAttributes();
        $stacked = $this->stackedCardAttributes();
        $state = $this->storedBoardState();
        $body = [];
        $inline = [];

        foreach ($this->cardAttributeKeys() as $key) {
            $entry = $this->cardEntry($key, $packageEntries->get($key)) ?? $this->cardNativeEntry($key) ?? $this->cardCustomEntry($packageEntries->get($key));

            if (! $entry instanceof Component) {
                continue;
            }

            $block = in_array($key, $blocks, true);

            if ($key === 'assignees') {
                $entry->hidden(fn (Task $record): bool => $this->laneShowsAssignees($record, $state));
            }

            if ($state->showLabels) {
                $body = [...$body, ...$this->flushInlineCardUnits($inline), $this->cardRow($key, $entry, in_array($key, $stacked, true), $state)];
                $inline = [];

                continue;
            }

            $emptyRow = $state->hideEmpty ? null : $this->cardRow($key, null, in_array($key, $stacked, true), $state);

            if ($block) {
                $body = [...$body, ...$this->flushInlineCardUnits($inline), $entry, ...($emptyRow instanceof CardFlex ? [$emptyRow] : [])];
                $inline = [];

                continue;
            }

            $inline = [...$inline, $entry, ...($emptyRow instanceof CardFlex ? [$emptyRow] : [])];
        }

        $body = [...$body, ...$this->flushInlineCardUnits($inline)];

        if ($state->hideEmpty && ! $state->showLabels) {
            return [...$components, ...$body];
        }

        return [...$components, CardFlex::make($body)->wrap(false)->align('stretch')->extraAttributes(['class' => 'flex-col! gap-y-2'])];
    }

    /**
     * @param  list<Component>  $units
     * @return list<Component>
     */
    private function flushInlineCardUnits(array $units): array
    {
        return $units === [] ? [] : [CardFlex::make($units)->align('center')->extraAttributes(['class' => 'fi-board-metadata'])];
    }

    private function laneShowsAssignees(Task $record, BoardStateData $state): bool
    {
        return $this->groupBy === 'assignee' && $state->cardAttributes === null && $record->assignees->count() <= 1;
    }

    private function cardRow(string $key, ?Component $entry, bool $stacked, BoardStateData $state): CardFlex
    {
        $field = $this->cardCustomAttribute($key);
        $shown = function (Model $record) use ($key, $field, $state): bool {
            if ($key === 'assignees' && $record instanceof Task && $this->laneShowsAssignees($record, $state)) {
                return false;
            }

            return $state->showLabels
                ? ! $state->hideEmpty || ! $this->cardAttributeIsEmpty($record, $key, $field)
                : $this->cardAttributeIsEmpty($record, $key, $field);
        };

        $row = CardFlex::make([
            $this->cardLabel($key, $shown),
            $this->cardEmptyText($key, $state->hideEmpty),
            ...($entry instanceof Component ? [$entry] : []),
        ])->visible($shown);

        return $stacked
            ? $row->wrap(false)->align('stretch')->extraAttributes(['class' => 'flex-col! gap-y-0.5'])
            : $row->align('center')->extraAttributes(['class' => 'fi-board-card-row']);
    }

    /**
     * @return Collection<string, Entry>
     */
    private function cardPackageEntries(): Collection
    {
        $codes = $this->cardAttributeFields()->keys()
            ->filter(fn (string $code): bool => in_array(FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX.$code, $this->cardAttributeKeys(), true))
            ->values()
            ->all();

        if ($codes === []) {
            return new Collection;
        }

        /** @var Collection<string, Entry> */
        return CustomAttributes::infolist()
            ->forModel($this->viewSwitcherEntity()->model())
            ->only($codes)
            ->hiddenLabels()
            ->visibleWhenFilled()
            ->values()
            ->keyBy(fn (mixed $entry): string => $entry->getName());
    }

    private function cardCustomEntry(?Entry $entry): ?Entry
    {
        if (! $entry instanceof Entry) {
            return null;
        }

        if ($entry instanceof TextEntry) {
            $field = $this->cardCustomAttribute($entry->getName());

            if ($field && CustomAttributeType::from($field->type)->isChoice()) {
                $entry->badge()->color('gray');
            }

            $entry->size(TextSize::ExtraSmall)->wrap();
        }

        return $entry->grow(false);
    }

    private function cardNativeEntry(string $key): ?Component
    {
        return match ($key) {
            'contact' => RecordChipEntry::make('contact.name')
                ->chipSize('sm')
                ->hiddenLabel()
                ->visible(fn (?string $state): bool => filled($state))
                ->color('gray')
                ->size(TextSize::ExtraSmall)
                ->grow(false),
            'creator' => TextEntry::make('creator.name')
                ->hiddenLabel()
                ->size(TextSize::ExtraSmall)
                ->color('gray')
                ->formatStateUsing(fn (string $state): string => $this->storedBoardState()->showLabels ? $state : __('filament/pages/boards.card_attributes.created_by', ['name' => $state]))
                ->grow(false)
                ->visible(fn (?string $state): bool => filled($state)),
            'created_at', 'updated_at' => $this->cardHistoryDate($key),
            default => null,
        };
    }

    private function cardHistoryDate(string $key): TextEntry
    {
        return TextEntry::make($key)
            ->hiddenLabel()
            ->color('gray')
            ->size(TextSize::ExtraSmall)
            ->grow(false)
            ->state(fn (Model $record): ?string => $this->historyCaption($record, $key))
            ->visible(fn (?string $state): bool => filled($state));
    }

    protected function historyCaption(Model $record, string $key): ?string
    {
        $timezone = FilamentTimezone::get();
        $date = $record->getAttribute($key)?->setTimezone($timezone);

        if (! $date instanceof CarbonImmutable) {
            return null;
        }

        $value = $date->isoFormat($date->isCurrentYear() ? __('formats.iso.date_without_year') : 'll');

        if ($this->storedBoardState()->showLabels) {
            return $value;
        }

        $history = array_values(array_intersect($this->cardAttributeKeys(), ['created_at', 'updated_at']));
        $other = $key === 'created_at' ? 'updated_at' : 'created_at';
        $paired = count($history) === 2 && $record->getAttribute($other)?->setTimezone($timezone)->isSameDay($date);

        if ($paired && $key !== $history[0]) {
            return null;
        }

        $caption = $paired ? 'created_and_updated' : $key;

        return __("filament/pages/boards.card_attributes.{$caption}", ['date' => $value]);
    }

    private function cardDeadline(?Entry $entry, bool $dateOnly): ?TextEntry
    {
        if (! $entry instanceof TextEntry) {
            return null;
        }

        $timezone = FilamentTimezone::get();
        $now = now($timezone);
        $prefix = $dateOnly ? 'filament/pages/boards.opportunities.badges' : 'filament/pages/boards.tasks.badges';
        $finished = $this->isFinishedOnBoard(...);
        $cutoff = $this->deadlineCutoff($dateOnly);
        $overdue = fn (?string $state, HasCustomAttributes $record): bool => $this->isPastDeadline($state, $record, $dateOnly);

        return $entry
            ->visible(fn (?string $state): bool => filled($state))
            ->hiddenLabel()
            ->grow(false)
            ->size(TextSize::ExtraSmall)
            ->badge($overdue)
            ->color(fn (TextEntry $component): string => $component->isBadge() ? 'danger' : 'gray')
            ->icon(fn (TextEntry $component): string => $component->isBadge() ? 'lucide-triangle-alert' : 'lucide-calendar')
            ->formatStateUsing(static function (string $state, HasCustomAttributes $record) use ($timezone, $now, $prefix, $dateOnly, $cutoff, $finished): string {
                $date = $dateOnly ? Date::parse($state) : Date::parse($state)->setTimezone($timezone);
                $value = $date->isoFormat($date->year === $now->year ? __('formats.iso.date_without_year') : 'll');

                return match (true) {
                    $finished($record) => $value,
                    $date->lt($cutoff) => __("{$prefix}.overdue", ['date' => $value]),
                    $date->isSameDay($now) => __("{$prefix}.today"),
                    $date->isSameDay($now->addDay()) => __("{$prefix}.tomorrow"),
                    default => $value,
                };
            });
    }

    // A close date is a calendar day. Only task deadlines are UTC instants.
    private function deadlineCutoff(bool $dateOnly): CarbonImmutable
    {
        $now = now(FilamentTimezone::get());

        return $dateOnly ? Date::parse($now->toDateString(), 'UTC') : $now;
    }

    protected function isPastDeadline(?string $state, HasCustomAttributes $record, bool $dateOnly): bool
    {
        return filled($state) && Date::parse($state)->lt($this->deadlineCutoff($dateOnly)) && ! $this->isFinishedOnBoard($record);
    }

    private function isFinishedOnBoard(HasCustomAttributes $record): bool
    {
        $status = $this->defaultBoardColumnField();

        return $status instanceof CustomAttribute && in_array((string) $record->getCustomAttributeValue($status), $status->terminalOptionIds(), true);
    }

    private function cardLabel(string $key, Closure $shown): Text
    {
        $label = $this->cardAttributeLabel($key);

        return Text::make($label)
            ->color('gray')
            ->size(TextSize::ExtraSmall)
            ->extraAttributes(['class' => 'block truncate', 'title' => $label])
            ->grow(false)
            ->visible($shown);
    }

    private function cardEmptyText(string $key, bool $hideEmpty): Text
    {
        $field = $this->cardCustomAttribute($key);

        return Text::make(__('filament/pages/boards.card_attributes.empty'))
            ->color('gray')
            ->size(TextSize::ExtraSmall)
            ->grow(false)
            ->visible(fn (Model $record): bool => ! $hideEmpty && $this->cardAttributeIsEmpty($record, $key, $field));
    }

    private function cardAttributeIsEmpty(Model $record, string $key, ?CustomAttribute $field): bool
    {
        return match (true) {
            $field instanceof CustomAttribute && $record instanceof HasCustomAttributes => blank($record->getCustomAttributeValue($field)),
            $key === 'created_at', $key === 'updated_at' => false,
            array_key_exists($key, self::CARD_RELATIONS) => blank($record->getRelationValue($key)),
            default => $this->derivedCardAttributeIsEmpty($record, $key),
        };
    }

    protected function derivedCardAttributeIsEmpty(Model $record, string $key): bool
    {
        return false;
    }

    /**
     * @return list<Component>
     */
    protected function cardLeadingComponents(): array
    {
        return [];
    }

    abstract protected function cardEntry(string $key, ?Entry $customEntry): ?Component;

    /**
     * @return list<string>
     */
    abstract protected function blockCardAttributes(): array;

    /**
     * @return list<string>
     */
    protected function stackedCardAttributes(): array
    {
        return [];
    }
}
