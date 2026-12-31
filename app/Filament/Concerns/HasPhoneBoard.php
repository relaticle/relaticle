<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Data\BoardStateData;
use App\Enums\BoardCardSize;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Services\FilterBar\FilterFieldCatalog;
use App\Support\CustomAttributes\PhoneValue;
use Carbon\CarbonInterface;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\Flowforge\Board;

/**
 * Below 640px a board is one list: a heading per stage, or per lane when the board is grouped, and two-line rows under it.
 */
trait HasPhoneBoard
{
    private const array OFF_PHONE_ROWS = ['description', 'checklist'];

    /** @var list<string> */
    #[Locked]
    public array $openedStages = [];

    /**
     * Folding on a phone stays on that phone, so a stage the saved view keeps collapsed is only loaded here, never expanded there.
     *
     * @param  list<mixed>  $columnIds
     */
    public function openPhoneStages(array $columnIds): void
    {
        $this->openedStages = array_values(array_unique([
            ...$this->openedStages,
            ...array_filter($columnIds, fn (mixed $id): bool => is_string($id) && $this->ownsColumn($id)),
        ]));
        $this->rebuildBoard();
    }

    #[On('undo-card-move')]
    public function undoCardMove(string $card, string $column): void
    {
        $this->moveCard($card, $column);
    }

    protected function makeBoard(): Board
    {
        return parent::makeBoard()->view('filament.app.board');
    }

    /**
     * @return list<string>
     */
    protected function unloadedBoardColumnIds(): array
    {
        $collapsed = $this->storedBoardState()->columnsCollapsed
            ? [BoardStateData::NO_VALUE_COLUMN, ...$this->visibleBoardColumnIds()]
            : $this->collapsedBoardColumnIds();

        return array_values(array_diff($collapsed, $this->openedStages));
    }

    protected function collapsesEveryColumn(): bool
    {
        return $this->storedBoardState()->columnsCollapsed && $this->openedStages === [];
    }

    /**
     * @return array{closed: list<string>, sums: array<string, string>}
     */
    protected function phoneStageFacts(): array
    {
        $field = $this->boardColumnField();
        $progress = $this->defaultBoardColumnField();

        return [
            'closed' => $progress?->is($field) ? $progress->terminalOptionIds() : [],
            'sums' => $this->phoneStageSums(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function phoneStageSums(): array
    {
        $amount = $this->phoneAmountField();
        $query = $amount instanceof CustomAttribute ? $this->getBoard()->getFilteredBoardQuery() : null;

        if (! $query instanceof Builder) {
            return [];
        }

        $stage = $this->boardColumnExpression();

        return $query->reorder()->toBase()
            ->join('custom_attribute_values as amount', function (JoinClause $join) use ($query, $amount): void {
                $join->on('amount.entity_id', '=', $query->getModel()->getQualifiedKeyName())
                    ->where('amount.entity_type', $this->viewSwitcherEntity()->value)
                    ->where('amount.custom_attribute_id', $amount->getKey());
            })
            ->select("{$stage} as stage")
            ->selectRaw('sum(amount.float_value) as total')
            ->whereNotNull($stage)
            ->groupBy($stage)
            ->pluck('total', 'stage')
            ->reject(static fn (mixed $total): bool => (float) $total === 0.0)
            ->map(static fn (mixed $total): string => $amount->formatAmount((float) $total, trimsWholeAmounts: true))
            ->all();
    }

    private function phoneAmountField(): ?CustomAttribute
    {
        return $this->cardAttributeFields()->first(
            fn (CustomAttribute $field): bool => $field->type === CustomAttributeType::CURRENCY->value
                && in_array(FilterFieldCatalog::CUSTOM_ATTRIBUTE_PREFIX.$field->code, $this->phoneAttributeKeys(), true),
        );
    }

    /**
     * What a member chose for cards also decides the phone rows: none for a compact card, or else two, with the amount or the due date at the end.
     *
     * @return list<string>
     */
    private function phoneAttributeKeys(): array
    {
        return $this->storedBoardState()->cardSize === BoardCardSize::Compact
            ? []
            : array_values(array_diff($this->cardAttributeKeys(), self::OFF_PHONE_ROWS));
    }

    /**
     * @return array{details: list<array{text: string, late: bool}>, end: ?array{text: string, late: bool, label: ?string}, canUpdate: bool, canDelete: bool}
     */
    protected function phoneRow(Model $record): array
    {
        $keys = $this->phoneAttributeKeys();
        $end = array_find($keys, fn (string $key): bool => $this->cardCustomAttribute($key)?->type === CustomAttributeType::CURRENCY->value)
            ?? array_find($keys, fn (string $key): bool => $this->isPhoneDate($key));
        $endText = $end === null ? null : $this->phoneValue($record, $end);
        $details = [];

        foreach (array_diff($keys, [$end]) as $key) {
            $text = $this->phoneValue($record, $key);

            if (filled($text) && count($details) < 2) {
                $late = $this->isLateOnCard($record, $key);
                $details[] = ['text' => $this->phoneCaption($key, $text, $late), 'late' => $late];
            }
        }

        $late = $end !== null && $this->isLateOnCard($record, $end);

        return [
            'details' => $details,
            'end' => blank($endText) ? null : ['text' => $endText, 'late' => $late, 'label' => $late ? $this->overdueLabel($endText) : null],
            'canUpdate' => Gate::allows('update', $record),
            'canDelete' => Gate::allows('delete', $record),
        ];
    }

    private function phoneCaption(string $key, string $text, bool $late): string
    {
        return match (true) {
            $late => $this->overdueLabel($text),
            $this->storedBoardState()->showLabels => $this->cardAttributeLabel($key).': '.$text,
            $key === 'creator' => __('filament/pages/boards.card_attributes.created_by', ['name' => $text]),
            ! $this->isPhoneDate($key) => $text,
            $this->cardCustomAttribute($key)?->code === OpportunityField::CLOSE_DATE->value => __('filament/pages/boards.phone.closes', ['date' => $text]),
            default => $this->cardAttributeLabel($key).': '.$text,
        };
    }

    private function overdueLabel(string $date): string
    {
        return __($this->viewSwitcherEntity() === CrmEntity::Opportunity ? 'filament/pages/boards.opportunities.badges.overdue' : 'filament/pages/boards.tasks.badges.overdue', ['date' => $date]);
    }

    private function isPhoneDate(string $key): bool
    {
        return in_array(CustomAttributeType::tryFrom((string) $this->cardCustomAttribute($key)?->type), [CustomAttributeType::DATE, CustomAttributeType::DATE_TIME], true);
    }

    private function phoneValue(Model $record, string $key): ?string
    {
        $field = $this->cardCustomAttribute($key);

        if ($this->isPhoneDate($key)) {
            return PhoneValue::date($record, $key, $field, FilamentTimezone::get());
        }

        if (! $field instanceof CustomAttribute || ! $record instanceof HasCustomAttributes) {
            return match ($key) {
                'company', 'contact', 'creator' => $record->getRelationValue($key)?->name,
                'created_at', 'updated_at' => $this->historyCaption($record, $key),
                'assignees' => $record->getRelationValue($key)?->pluck('name')->join(', '),
                default => null,
            };
        }

        return PhoneValue::of($record, $field);
    }

    private function isLateOnCard(Model $record, string $key): bool
    {
        $field = $this->cardCustomAttribute($key);

        if (! in_array($field?->code, [OpportunityField::CLOSE_DATE->value, TaskField::DUE_DATE->value], true) || ! $record instanceof HasCustomAttributes) {
            return false;
        }

        $value = $record->getCustomAttributeValue($field);

        return $value instanceof CarbonInterface
            && $this->isPastDeadline($value->toDateTimeString(), $record, dateOnly: $field->type === CustomAttributeType::DATE->value);
    }
}
