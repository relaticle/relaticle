<?php

declare(strict_types=1);

namespace App\Web\Boards\Presenters;

use App\Domain\Boards\Data\OpenedBoard;
use App\Domain\Records\Data\TableColumn;
use App\Enums\BoardCardSize;
use App\Enums\CustomAttributes\OpportunityField;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Support\CustomAttributes\PhoneValue;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

/**
 * A card as a phone lists it: the name, two details under it, and the amount or the date at the end.
 */
final readonly class PhoneCards
{
    private const array ON_CARDS_ONLY = ['description', 'checklist'];

    private const int DETAILS = 2;

    public function __construct(private CardDates $dates) {}

    /**
     * @param  array<string, TableColumn>  $shown
     * @return array{details: list<array{text: string, late: bool}>, end: ?array{text: string, late: bool, label: ?string}}
     */
    public function row(OpenedBoard $board, Model&HasCustomAttributes $record, array $shown, bool $isFinished, string $zone): array
    {
        $attributes = $this->attributes($board, $shown);
        $end = array_find_key($attributes, static fn (TableColumn $column): bool => $column->attribute?->type === CustomAttributeType::CURRENCY->value)
            ?? array_find_key($attributes, $this->isDate(...));
        $details = [];

        foreach (array_diff_key($attributes, [$end => true]) as $key => $column) {
            $text = $this->text($board, $record, $key, $shown, $zone);

            if (filled($text) && count($details) < self::DETAILS) {
                $late = $this->isLate($record, $column, $isFinished, $zone);
                $details[] = ['text' => $this->caption($board, $key, $column, $text, $late), 'late' => $late];
            }
        }

        return ['details' => $details, 'end' => $end === null ? null : $this->end($board, $record, $end, $shown, $isFinished, $zone)];
    }

    /**
     * The attribute whose amounts the heading of a stage adds up.
     *
     * @param  array<string, TableColumn>  $shown
     */
    public function amount(OpenedBoard $board, array $shown): ?CustomAttribute
    {
        return array_find($this->attributes($board, $shown), static fn (TableColumn $column): bool => $column->attribute?->type === CustomAttributeType::CURRENCY->value)?->attribute;
    }

    /**
     * @param  array<string, TableColumn>  $shown
     * @return array<string, TableColumn>
     */
    private function attributes(OpenedBoard $board, array $shown): array
    {
        return $board->state->cardSize === BoardCardSize::Compact ? [] : array_diff_key($shown, array_flip(self::ON_CARDS_ONLY));
    }

    /**
     * @param  array<string, TableColumn>  $shown
     * @return array{text: string, late: bool, label: ?string}|null
     */
    private function end(OpenedBoard $board, Model&HasCustomAttributes $record, string $key, array $shown, bool $isFinished, string $zone): ?array
    {
        $text = $this->text($board, $record, $key, $shown, $zone);
        $late = $this->isLate($record, $shown[$key], $isFinished, $zone);

        return blank($text) ? null : ['text' => $text, 'late' => $late, 'label' => $late ? $this->dates->overdue($board, $text) : null];
    }

    private function caption(OpenedBoard $board, string $key, TableColumn $column, string $text, bool $late): string
    {
        return match (true) {
            $late => $this->dates->overdue($board, $text),
            $board->state->showLabels => "{$column->label}: {$text}",
            $key === 'creator' => __('filament/pages/boards.card_attributes.created_by', ['name' => $text]),
            ! $this->isDate($column) => $text,
            $column->attribute?->code === OpportunityField::CLOSE_DATE->value => __('filament/pages/boards.phone.closes', ['date' => $text]),
            default => "{$column->label}: {$text}",
        };
    }

    /**
     * @param  array<string, TableColumn>  $shown
     */
    private function text(OpenedBoard $board, Model&HasCustomAttributes $record, string $key, array $shown, string $zone): ?string
    {
        $column = $shown[$key];

        return match (true) {
            $this->isDate($column) => PhoneValue::date($record, $key, $column->attribute, $zone),
            $column->attribute instanceof CustomAttribute => PhoneValue::of($record, $column->attribute),
            $key === 'created_at', $key === 'updated_at' => $this->dates->history($board, $record, $key, array_keys($shown), $zone),
            $key === 'assignees' => $record->getRelationValue($key)?->pluck('name')->join(', '),
            default => $record->getRelationValue($key)?->name,
        };
    }

    private function isDate(TableColumn $column): bool
    {
        return in_array($column->attribute?->type, [CustomAttributeType::DATE->value, CustomAttributeType::DATE_TIME->value], true);
    }

    private function isLate(HasCustomAttributes $record, TableColumn $column, bool $isFinished, string $zone): bool
    {
        return $column->attribute instanceof CustomAttribute
            && CardAttributes::isDeadline($column->attribute)
            && $this->dates->isLate($record, $column->attribute, $isFinished, $zone);
    }
}
