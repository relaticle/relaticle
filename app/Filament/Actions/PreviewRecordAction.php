<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Js;
use Livewire\Component;

final class PreviewRecordAction extends ViewAction
{
    /** @var class-string<ViewCompany|ViewPeople|ViewOpportunity> */
    private string $page;

    public static function getDefaultName(): string
    {
        return 'preview';
    }

    public static function openForRecord(Model $record): string
    {
        return self::open(['record' => (string) $record->getKey()]);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     */
    public static function open(array $arguments, array $context = []): string
    {
        $name = Js::from(self::getDefaultName());

        return "replaceMountedAction({$name}, ".Js::from($arguments).', '.Js::from((object) $context).')';
    }

    /**
     * @param  class-string<ViewCompany|ViewPeople|ViewOpportunity>  $page
     */
    public function page(string $page): static
    {
        $this->page = $page;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament/record-page.actions.open_preview'))
            ->tableIcon('lucide-panel-right')
            ->groupedIcon('lucide-panel-right')
            ->authorize('view')
            ->modal()
            ->slideOver()
            ->modalClickThrough()
            ->modalWidth(Width::FourExtraLarge)
            ->modalCancelAction(false)
            ->modalHeading(fn (Model $record): string => (string) Filament::getModelResource($record)::getRecordTitle($record))
            ->extraModalWindowAttributes(fn (Component $livewire): array => [
                'class' => 'fi-record-preview',
                'x-on:click.outside' => $this->closeOnOutsideClick($this->modalId($livewire)),
                'x-on:modal-closed.window' => $this->forgetTabOnClose($this->modalId($livewire)),
            ])
            ->modalContent(fn (Model $record, Component $livewire, array $arguments): View => view('filament.app.record-preview-header', [
                'modalId' => $this->modalId($livewire),
                'recordUrl' => Filament::getModelResource($record)::getUrl('view', ['record' => $record]),
                'pluralLabel' => Filament::getModelResource($record)::getTitleCasePluralModelLabel(),
                ...$this->neighbours($record, $livewire, $arguments['position'] ?? null),
            ]))
            ->schema(fn (Schema $schema, ?Model $record): Schema => $record instanceof Model ? $schema->components([
                Livewire::make($this->page, ['record' => $record->getKey(), 'isEmbedded' => true])
                    ->key("record-preview-{$record->getKey()}"),
            ]) : $schema);
    }

    private function modalId(Component $livewire): string
    {
        return "fi-{$livewire->getId()}-action-{$this->getNestingIndex()}";
    }

    private function forgetTabOnClose(string $modalId): string
    {
        return sprintf(
            "if (\$event.detail.id === %s) { const url = new URL(window.location.href); url.searchParams.delete('relation'); history.replaceState(history.state, '', url) }",
            Js::from($modalId),
        );
    }

    private function closeOnOutsideClick(string $modalId): string
    {
        return sprintf(
            "if (! \$event.target.closest('.fi-modal, .fi-record-preview-trigger, .fi-dropdown-panel, [data-tippy-root], .fi-no')) \$dispatch('close-modal', { id: %s })",
            Js::from($modalId),
        );
    }

    /**
     * @return array{position: ?int, total: int, previousKey: ?string, nextKey: ?string}
     */
    private function neighbours(Model $record, Component $livewire, mixed $position): array
    {
        $unplaced = ['position' => null, 'total' => 0, 'previousKey' => null, 'nextKey' => null];

        if (! $livewire instanceof ListRecords) {
            return $unplaced;
        }

        $query = $livewire->getFilteredSortedTableQuery();

        if (! $query instanceof Builder) {
            return $unplaced;
        }

        $window = is_numeric($position) ? $this->windowWithin($query, $record, (int) $position, 1) : null;
        $window ??= $this->windowOnCurrentPage($query, $record, $livewire);

        if ($window === null) {
            return $unplaced;
        }

        return [...$window, 'total' => $livewire->getAllTableRecordsCount()];
    }

    /**
     * @param  Builder<Model>  $query
     * @return array{position: int, previousKey: ?string, nextKey: ?string}|null
     */
    private function windowOnCurrentPage(Builder $query, Model $record, ListRecords $livewire): ?array
    {
        $perPage = $livewire->getTableRecordsPerPage();

        return is_numeric($perPage)
            ? $this->windowWithin($query, $record, ((int) $livewire->getTablePage() - 1) * (int) $perPage, (int) $perPage)
            : $this->windowWithin($query, $record, 0, null);
    }

    /**
     * Reads one key past each end of the range, so its first and last records have neighbours too.
     *
     * @param  Builder<Model>  $query
     * @return array{position: int, previousKey: ?string, nextKey: ?string}|null
     */
    private function windowWithin(Builder $query, Model $record, int $offset, ?int $length): ?array
    {
        $start = max($offset - 1, 0);
        $keys = (clone $query)->toBase()
            ->when($length !== null, fn (QueryBuilder $keys): QueryBuilder => $keys->offset($start)->limit($offset - $start + $length + 1))
            ->pluck($record->getQualifiedKeyName())
            ->map(fn (mixed $key): string => (string) $key)
            ->all();
        $index = array_search((string) $record->getKey(), $keys, strict: true);

        if (! is_int($index)) {
            return null;
        }

        $position = $start + $index;

        if ($position < $offset || ($length !== null && $position >= $offset + $length)) {
            return null;
        }

        return [
            'position' => $position,
            'previousKey' => $keys[$index - 1] ?? null,
            'nextKey' => $keys[$index + 1] ?? null,
        ];
    }
}
