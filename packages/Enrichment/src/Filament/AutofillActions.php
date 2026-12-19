<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Enums\WorkspaceCapability;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use LogicException;
use Relaticle\CustomAttributes\Contracts\FieldWriter;
use Relaticle\CustomAttributes\CustomAttributesPlugin;
use Relaticle\CustomAttributes\Data\ValueAction;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Filament\Integration\Support\ShortcutFooter;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\Enrichment\Actions\RunAutofill;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\AutofillQuery;

final class AutofillActions
{
    public const string VALUE_ACTION = 'autofill';

    public const string COLUMN = 'autofillColumn';

    public const string SETTINGS = 'autofillSettings';

    public static function valueAction(): ValueAction
    {
        return new ValueAction(
            name: self::VALUE_ACTION,
            icon: 'lucide-sparkles',
            label: static fn (): string => __('enrichment::enrichment.autofill.recalculate'),
            hoverLabel: static fn (): string => __('enrichment::enrichment.autofill.run'),
            settingsLabel: static fn (): string => __('enrichment::enrichment.autofill.settings'),
            pendingLabel: static fn (): string => __('enrichment::enrichment.autofill.thinking'),
            applies: static fn (CustomAttribute $attribute): bool => AttributesAutofill::fills($attribute) && AttributesAutofill::allowed((string) $attribute->tenant_id),
            authorized: self::canUpdateRecords(...),
            configurable: static fn (): bool => CustomAttributesPlugin::get()->isAuthorized(),
            run: static fn (CustomAttribute $attribute, array $records): array => self::keys($attribute, self::run(
                [$attribute],
                array_map(static fn (Model $record): string => (string) $record->getKey(), $records),
            )),
            pending: static fn (CustomAttribute $attribute, array $records): array => self::keys(
                $attribute,
                resolve(AutofillQuery::class)->pendingRecordIds($attribute, array_map(static fn (string $key): string => Str::after($key, ':'), $records)),
            ),
            columnAction: self::COLUMN,
            settingsAction: self::SETTINGS,
        );
    }

    /** @return list<Action> */
    public static function record(Model $record): array
    {
        return self::attributes($record->getMorphClass())->isEmpty() ? [] : [self::recordAction()];
    }

    private static function recordAction(): Action
    {
        return Action::make('autofill')
            ->label(__('enrichment::enrichment.autofill.run'))
            ->tooltip(__('enrichment::enrichment.autofill.run'))
            ->button()
            ->hiddenLabel(fn (ViewPeople|ViewCompany $livewire): bool => ! $livewire->isEmbedded)
            ->color('gray')
            ->size(Size::Small)
            ->icon('lucide-sparkles')
            ->visible(fn (People|Company $record): bool => self::actor()?->can('update', $record) === true)
            ->modalHeading(__('enrichment::enrichment.autofill.heading'))
            ->modalWidth(Width::Medium)
            ->schema([
                ViewComponent::make('enrichment::recalculate')->viewData(fn (People|Company $record): array => self::recordCost($record)),
                ViewComponent::make('enrichment::autofill')->viewData(fn (People|Company $record): array => ['items' => self::items($record)]),
            ])
            ->modalSubmitActionLabel(__('enrichment::enrichment.autofill.confirm'))
            ->action(function (People|Company $record, ViewPeople|ViewCompany $livewire): void {
                self::run(array_values(self::attributes($record->getMorphClass())->all()), [$record->getKey()]);
                // A bare refresh reloads the values without their attribute, which the infolist then lazy-loads.
                $record->refresh()->load('customAttributeValues.customAttribute.options');
                $livewire->forceRender();
            });
    }

    /** @param class-string<Model> $model */
    public static function selected(string $model): BulkAction
    {
        $entityType = new $model()->getMorphClass();

        return BulkAction::make('autofillSelected')
            ->label(__('enrichment::enrichment.autofill.run'))
            ->icon('lucide-sparkles')
            ->visible(fn (): bool => self::canUpdateRecords() && self::attributes($entityType)->isNotEmpty())
            ->mountUsing(function (BulkAction $action, ?Schema $schema) use ($entityType): void {
                if (self::runnable($entityType)->isEmpty()) {
                    self::webUnavailable();
                    $action->cancel();
                }

                $schema?->fill();
            })
            ->modalHeading(__('enrichment::enrichment.autofill.heading'))
            ->modalWidth(Width::Medium)
            ->schema(fn (Collection $records): array => self::choice($entityType, $records))
            ->modalSubmitActionLabel(__('enrichment::enrichment.autofill.confirm'))
            ->action(function (array $data, Collection $records, Component $livewire) use ($entityType): void {
                $attribute = self::attributes($entityType)->firstWhere('id', $data['attribute'] ?? null);
                if ($attribute instanceof CustomAttribute) {
                    self::started($livewire, $attribute, self::run([$attribute], array_values(array_map(strval(...), $records->modelKeys()))));
                }
            })
            ->deselectRecordsAfterCompletion();
    }

    /** @param class-string<Model> $model */
    public static function column(string $model): Action
    {
        $entityType = new $model()->getMorphClass();

        return Action::make(self::COLUMN)
            ->label(__('enrichment::enrichment.autofill.run'))
            ->icon('lucide-sparkles')
            ->visible(fn (array $arguments): bool => self::canUpdateRecords() && self::attribute($entityType, $arguments) instanceof CustomAttribute)
            ->mountUsing(function (Action $action, array $arguments, ?Schema $schema) use ($entityType): void {
                $attribute = self::attribute($entityType, $arguments);
                if ($attribute instanceof CustomAttribute && ! AttributesAutofill::runnable(self::workspace(), $attribute)) {
                    self::webUnavailable();
                    $action->cancel();
                }

                $schema?->fill();
            })
            ->modalHeading(__('enrichment::enrichment.autofill.heading'))
            ->modalWidth(Width::Medium)
            ->schema(fn (array $arguments): array => [
                ViewComponent::make('enrichment::recalculate')->viewData(fn (): array => self::columnCost($entityType, $arguments)),
            ])
            ->modalSubmitActionLabel(__('enrichment::enrichment.autofill.confirm'))
            ->action(function (array $arguments, Component $livewire) use ($entityType): void {
                $attribute = self::attribute($entityType, $arguments);
                if ($attribute instanceof CustomAttribute) {
                    self::started($livewire, $attribute, self::run([$attribute], resolve(AutofillQuery::class)->fillableRecordIds($attribute)));
                }
            });
    }

    /** @param class-string<Model> $model */
    public static function settings(string $model): Action
    {
        $entityType = new $model()->getMorphClass();

        return ShortcutFooter::apply(Action::make(self::SETTINGS)
            ->label(__('enrichment::enrichment.autofill.settings'))
            ->icon('lucide-settings')
            ->visible(fn (array $arguments): bool => CustomAttributesPlugin::get()->isAuthorized() && self::attribute($entityType, $arguments) instanceof CustomAttribute)
            ->record(fn (array $arguments): ?CustomAttribute => self::attribute($entityType, $arguments))
            ->fillForm(fn (CustomAttribute $record): array => [
                'type' => $record->type,
                'entity_type' => $record->entity_type,
                'settings' => $record->settings->toArray(),
            ])
            ->schema(AutofillFormSection::panel())
            ->modalHeading(new HtmlString(
                '<button type="button" class="fi-column-popover-back" aria-label="'.e(__('enrichment::enrichment.autofill.variable.back')).'"'
                .' x-on:click="$el.closest(\'.fi-modal-window\').querySelector(\'.fi-modal-footer-actions [data-shortcut=ESC]\')?.click(); setTimeout(() => window.columnPopoverReturn?.(), 50)">'
                .svg('lucide-chevron-left', 'size-menu-icon')->toHtml().'</button>'.e(__('enrichment::enrichment.autofill.settings')),
            ))
            ->modalCloseButton(false)
            ->modalWidth(Width::Small)
            ->extraModalWindowAttributes(['class' => 'fi-column-popover', 'x-bind:style' => 'window.columnPopoverStyle?.($el)'])
            ->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
            ->action(function (array $data, CustomAttribute $record, Schema $schema): void {
                try {
                    resolve(FieldWriter::class)->update($record, ['settings' => ['additional' => [AutofillSetting::KEY => data_get($data, 'settings.additional.'.AutofillSetting::KEY)]]]);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(Arr::prependKeysWith($exception->errors(), "{$schema->getStatePath()}."));
                }

                Notification::make()->success()->title(__('filament-actions::edit.single.notifications.saved.title'))->send();
            }));
    }

    /**
     * @param  Collection<int, Model>  $records
     * @return list<Select|ViewComponent>
     */
    private static function choice(string $entityType, Collection $records): array
    {
        return [
            Select::make('attribute')
                ->label(__('enrichment::enrichment.autofill.attribute'))
                ->options(fn (): array => self::attributes($entityType)->pluck('name', 'id')->all())
                ->disableOptionWhen(fn (string $value): bool => self::runnable($entityType)->doesntContain('id', $value))
                ->required()
                ->live(),
            ViewComponent::make('enrichment::recalculate')
                ->visible(fn (Get $get): bool => self::runnable($entityType)->firstWhere('id', $get('attribute')) instanceof CustomAttribute)
                ->viewData(function (Get $get) use ($entityType, $records): array {
                    $attribute = self::runnable($entityType)->firstWhere('id', $get('attribute'));

                    return self::recordsCost($attribute instanceof CustomAttribute ? $attribute : null, array_values(array_map(strval(...), $records->modelKeys())));
                }),
        ];
    }

    /**
     * @param  list<CustomAttribute>  $attributes
     * @param  list<string>  $recordIds
     * @return list<string>
     */
    private static function run(array $attributes, array $recordIds): array
    {
        $user = self::actor();
        if (! $user instanceof User) {
            return [];
        }

        // A Web agent attribute without the web stops only itself; running out of credits stops the rest.
        [$queued, $open, $short, $web, $records] = [0, 0, false, false, []];
        foreach ($attributes as $attribute) {
            if ($short) {
                $open += AttributesAutofill::runnable(self::workspace(), $attribute) ? self::openCount($attribute, $recordIds) : 0;

                continue;
            }

            $result = resolve(RunAutofill::class)->execute($user, $attribute, $recordIds);
            [$queued, $open, $records] = [$queued + $result['queued'], $open + $result['open'], [...$records, ...$result['records']]];
            $web = $web || $result['error'] === 'web';
            $short = $result['error'] === 'credits';
        }

        if ($web) {
            self::webUnavailable();
        }

        $notice = match (true) {
            $short && $queued > 0 => Notification::make()->warning()->title(__('enrichment::enrichment.autofill.partial', ['queued' => $queued, 'count' => $open])),
            $short => Notification::make()->warning()->title(__('enrichment::enrichment.autofill.credits')),
            $queued === 0 && $web => null,
            $queued === 0 => Notification::make()->warning()->title(__('enrichment::enrichment.autofill.nothing')),
            default => Notification::make()->success()->title(__('enrichment::enrichment.autofill.requested'))
                ->body(trans_choice('enrichment::enrichment.autofill.recalculating', $queued, ['count' => $queued])),
        };
        $notice?->send();

        return array_values(array_unique($records));
    }

    // Only the rows on screen wait for their value, so the page carries no list as long as the column.
    /** @param list<string> $recordIds */
    private static function started(Component $livewire, CustomAttribute $attribute, array $recordIds): void
    {
        $records = $livewire instanceof HasTable ? $livewire->getTableRecords() : null;
        $shown = $records === null ? $recordIds : array_map(
            static fn (Model $record): string => (string) $record->getKey(),
            $records instanceof SupportCollection ? $records->all() : $records->items(),
        );
        $waiting = array_values(array_intersect($recordIds, $shown));
        if ($waiting !== []) {
            $livewire->dispatch('value-action-started', attribute: (string) $attribute->getKey(), records: self::keys($attribute, $waiting));
        }
    }

    /**
     * @param  list<string>  $recordIds
     * @return list<string>
     */
    private static function keys(CustomAttribute $attribute, array $recordIds): array
    {
        return array_map(static fn (string $id): string => "{$attribute->entity_type}:{$id}", $recordIds);
    }

    /** @param list<string> $recordIds */
    private static function openCount(CustomAttribute $attribute, array $recordIds): int
    {
        $user = self::actor();

        return $user instanceof User ? count(resolve(AutofillQuery::class)->openRecords($user, $attribute, $recordIds)) : 0;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{body: string, credits: string|null}
     */
    private static function columnCost(string $entityType, array $arguments): array
    {
        $attribute = self::attribute($entityType, $arguments);

        return self::recordsCost($attribute, $attribute instanceof CustomAttribute ? resolve(AutofillQuery::class)->fillableRecordIds($attribute) : []);
    }

    /**
     * @param  list<string>  $recordIds
     * @return array{body: string, credits: string|null}
     */
    private static function recordsCost(?CustomAttribute $attribute, array $recordIds): array
    {
        $count = $attribute instanceof CustomAttribute ? self::openCount($attribute, $recordIds) : 0;

        return self::cost('records', $count, $attribute instanceof CustomAttribute ? resolve(AttributesAutofill::class)->quote(self::workspace(), $attribute, $count) : 0);
    }

    /** @return array{body: string, credits: string|null} */
    private static function recordCost(People|Company $record): array
    {
        $runnable = self::runnable($record->getMorphClass());
        if ($runnable->isEmpty()) {
            return ['body' => (string) __('enrichment::enrichment.autofill.web_unavailable'), 'credits' => null];
        }

        $record->loadMissing('customAttributeValues.customAttribute');
        $rows = resolve(AutofillQuery::class)->rows($record)->keyBy('custom_attribute_id');
        $autofill = resolve(AttributesAutofill::class);
        $open = $runnable->filter(function (CustomAttribute $attribute) use ($rows, $autofill, $record): bool {
            $row = $rows->get($attribute->getKey());

            return $row?->status->inFlight() !== true && $autofill->open($row, $record, $attribute);
        });

        return self::cost('values', $open->count(), $open->sum(fn (CustomAttribute $attribute): int => $autofill->price(self::workspace(), $attribute)));
    }

    /** @return array{body: string, credits: string|null} */
    private static function cost(string $unit, int $count, int $credits): array
    {
        return [
            'body' => $count === 0 ? __('enrichment::enrichment.autofill.nothing') : trans_choice("enrichment::enrichment.autofill.{$unit}", $count, ['count' => $count]),
            'credits' => $count === 0 || $credits === 0 ? null : trans_choice('enrichment::enrichment.autofill.credits_used', $credits, ['count' => $credits]),
        ];
    }

    /** @return list<array{name: string, filled: bool, level: string|null, reasoning: string|null, sources: list<string>}> */
    private static function items(People|Company $record): array
    {
        return array_values(self::attributes($record->getMorphClass())->map(static function (CustomAttribute $attribute) use ($record): array {
            $value = SourceMark::value($record, $attribute);
            $filled = $value?->source === WriteSource::Ai;
            $rated = $filled && $value->confidence !== null && AutofillSetting::of($attribute)->showsConfidence();

            return [
                'name' => $attribute->name,
                'filled' => $filled,
                'level' => $rated ? SourceMark::level($value->confidence) : null,
                'reasoning' => $rated ? $value->reasoning : null,
                'sources' => $filled ? array_values(array_filter(
                    $value->citations ?? [],
                    static fn (string $url): bool => preg_match('#^https?://#i', $url) === 1,
                )) : [],
            ];
        })->all());
    }

    /** @param array<string, mixed> $arguments */
    private static function attribute(string $entityType, array $arguments): ?CustomAttribute
    {
        $attribute = self::attributes($entityType)->firstWhere('id', $arguments['attribute'] ?? null);

        return $attribute instanceof CustomAttribute ? $attribute : null;
    }

    /** @return Collection<int, CustomAttribute> */
    private static function attributes(string $entityType): Collection
    {
        $workspace = Filament::getTenant()?->getKey();

        return is_string($workspace) && AttributesAutofill::allowed($workspace)
            ? resolve(AutofillQuery::class)->attributes($workspace, $entityType)
            : new Collection;
    }

    /** @return Collection<int, CustomAttribute> */
    private static function runnable(string $entityType): Collection
    {
        return self::attributes($entityType)->filter(static fn (CustomAttribute $attribute): bool => AttributesAutofill::runnable(self::workspace(), $attribute))->values();
    }

    private static function webUnavailable(): void
    {
        Notification::make()->warning()->title(__('enrichment::enrichment.autofill.web_unavailable'))->send();
    }

    private static function workspace(): Workspace
    {
        $workspace = Filament::getTenant();

        return $workspace instanceof Workspace ? $workspace : throw new LogicException('No workspace is open.');
    }

    private static function canUpdateRecords(): bool
    {
        return self::actor()?->hasWorkspaceCapability(Filament::getTenant()?->getKey(), WorkspaceCapability::RecordsUpdate) === true;
    }

    private static function actor(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }
}
