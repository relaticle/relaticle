<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as ViewComponent;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Relaticle\Enrichment\Actions\RunAutofill;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\Queries\AutofillQuery;

final class AutofillActions
{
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
            ->modalHeading(__('enrichment::enrichment.autofill.run'))
            ->modalWidth(Width::Medium)
            ->modalDescription(fn (People|Company $record): string => self::recordCost($record))
            ->schema([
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
            ->visible(fn (): bool => self::attributes($entityType)->isNotEmpty())
            ->modalHeading(__('enrichment::enrichment.autofill.run'))
            ->modalWidth(Width::Medium)
            ->schema(fn (Collection $records): array => self::choice($entityType, $records))
            ->modalSubmitActionLabel(__('enrichment::enrichment.autofill.confirm'))
            ->action(function (array $data, Collection $records) use ($entityType): void {
                $attribute = self::attributes($entityType)->firstWhere('id', $data['attribute'] ?? null);
                if ($attribute instanceof CustomAttribute) {
                    self::run([$attribute], array_values(array_map(strval(...), $records->modelKeys())));
                }
            })
            ->deselectRecordsAfterCompletion();
    }

    /** @param class-string<Model> $model */
    public static function column(string $model): Action
    {
        $entityType = new $model()->getMorphClass();

        return Action::make('autofillColumn')
            ->label(__('enrichment::enrichment.autofill.run_column'))
            ->icon('lucide-sparkles')
            ->color('gray')
            ->size(Size::Small)
            ->visible(fn (): bool => self::attributes($entityType)->isNotEmpty())
            ->modalHeading(__('enrichment::enrichment.autofill.run_column'))
            ->modalWidth(Width::Medium)
            ->schema(self::choice($entityType))
            ->modalSubmitActionLabel(__('enrichment::enrichment.autofill.confirm'))
            ->action(function (array $data) use ($entityType): void {
                $attribute = self::attributes($entityType)->firstWhere('id', $data['attribute'] ?? null);
                if ($attribute instanceof CustomAttribute) {
                    self::run([$attribute], resolve(AutofillQuery::class)->emptyRecordIds($attribute));
                }
            });
    }

    /**
     * @param  Collection<int, Model>|null  $records
     * @return list<Select|Text>
     */
    private static function choice(string $entityType, ?Collection $records = null): array
    {
        return [
            Select::make('attribute')
                ->label(__('enrichment::enrichment.autofill.attribute'))
                ->options(fn (): array => self::attributes($entityType)->pluck('name', 'id')->all())
                ->required()
                ->live(),
            Text::make(function (Get $get) use ($entityType, $records): ?string {
                $attribute = self::attributes($entityType)->firstWhere('id', $get('attribute'));
                if (! $attribute instanceof CustomAttribute) {
                    return null;
                }

                $count = $records instanceof Collection ? self::openCount($attribute, $records) : count(resolve(AutofillQuery::class)->emptyRecordIds($attribute));

                return self::cost($count, resolve(AttributesAutofill::class)->quote(self::workspace(), $attribute, $count));
            }),
        ];
    }

    /**
     * @param  list<CustomAttribute>  $attributes
     * @param  list<string>  $recordIds
     */
    private static function run(array $attributes, array $recordIds): void
    {
        $user = self::actor();
        if (! $user instanceof User) {
            return;
        }

        [$queued, $open, $error] = [0, 0, null];
        foreach ($attributes as $attribute) {
            $result = resolve(RunAutofill::class)->execute($user, $attribute, $recordIds);
            [$queued, $open, $error] = [$queued + $result['queued'], $open + $result['open'], $result['error']];
            if ($error !== null) {
                break;
            }
        }

        $title = match (true) {
            $error === 'credits' && $queued > 0 => __('enrichment::enrichment.autofill.partial', ['queued' => $queued, 'count' => $open]),
            $error === 'credits' => __('enrichment::enrichment.autofill.credits'),
            $queued === 0 => __('enrichment::enrichment.autofill.nothing'),
            default => __('enrichment::enrichment.autofill.queued'),
        };
        $notice = Notification::make()->title($title);
        ($queued > 0 && $error === null ? $notice->success() : $notice->warning())->send();
    }

    /** @param Collection<int, Model> $records */
    private static function openCount(CustomAttribute $attribute, Collection $records): int
    {
        $records->loadMissing('customAttributeValues.customAttribute');
        $rows = resolve(AutofillQuery::class)->rowsByRecord($attribute, array_values(array_map(strval(...), $records->modelKeys())));
        $autofill = resolve(AttributesAutofill::class);

        return $records->filter(fn (Model $record): bool => $autofill->open($rows->get($record->getKey()), $record, $attribute))->count();
    }

    private static function recordCost(People|Company $record): string
    {
        $record->loadMissing('customAttributeValues.customAttribute');
        $rows = resolve(AutofillQuery::class)->rows($record)->keyBy('custom_attribute_id');
        $autofill = resolve(AttributesAutofill::class);
        $open = self::attributes($record->getMorphClass())
            ->filter(fn (CustomAttribute $attribute): bool => $autofill->open($rows->get($attribute->getKey()), $record, $attribute));

        return self::cost($open->count(), $open->sum(fn (CustomAttribute $attribute): int => $autofill->quote(self::workspace(), $attribute, 1)));
    }

    private static function cost(int $values, int $credits): string
    {
        return match (true) {
            $values === 0 => __('enrichment::enrichment.autofill.nothing'),
            $credits === 0 => trans_choice('enrichment::enrichment.autofill.free', $values, ['count' => $values]),
            default => trans_choice('enrichment::enrichment.autofill.cost', $values, ['count' => $values, 'credits' => $credits]),
        };
    }

    /** @return list<array{name: string, confidence: int|null, sources: list<string>, at: string|null}> */
    private static function items(People|Company $record): array
    {
        $rows = resolve(AutofillQuery::class)->rows($record)->keyBy('custom_attribute_id');
        $autofill = resolve(AttributesAutofill::class);

        return array_values(self::attributes($record->getMorphClass())->map(function (CustomAttribute $attribute) use ($rows, $autofill): array {
            $row = $rows->get($attribute->getKey());
            $last = $row instanceof Enrichment ? $autofill->last($row) : null;
            $confidence = $last['confidence'] ?? null;

            return [
                'name' => $attribute->name,
                'confidence' => is_numeric($confidence) ? (int) round((float) $confidence * 100) : null,
                'sources' => array_values(array_filter($last['sources'] ?? [], is_string(...))),
                'at' => is_string($last['at'] ?? null) ? $last['at'] : null,
            ];
        })->all());
    }

    /** @return Collection<int, CustomAttribute> */
    private static function attributes(string $entityType): Collection
    {
        $workspace = Filament::getTenant()?->getKey();

        return is_string($workspace) && AttributesAutofill::allowed($workspace)
            ? resolve(AutofillQuery::class)->attributes($workspace, $entityType)
            : new Collection;
    }

    private static function workspace(): Workspace
    {
        $workspace = Filament::getTenant();

        return $workspace instanceof Workspace ? $workspace : throw new LogicException('No workspace is open.');
    }

    private static function actor(): ?User
    {
        $user = Filament::auth()->user();

        return $user instanceof User ? $user : null;
    }
}
