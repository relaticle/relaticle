<?php

declare(strict_types=1);

namespace App\Web\Boards\Presenters;

use App\Domain\Boards\Data\OpenedBoard;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

final readonly class CardDates
{
    /**
     * A deadline of a record that is not finished says when it is near or past.
     *
     * @return array{text: string, late: bool}|null
     */
    public function deadline(OpenedBoard $board, HasCustomAttributes $record, CustomAttribute $field, bool $isFinished, string $zone): ?array
    {
        $value = $record->getCustomAttributeValue($field);

        if (! $value instanceof CarbonInterface) {
            return null;
        }

        $now = now($zone);
        $date = $field->isDateField() ? $value : $value->setTimezone($zone);
        $text = $this->short($date, $now);
        $isLate = $this->isLate($record, $field, $isFinished, $zone);

        return ['late' => $isLate, 'text' => match (true) {
            $isFinished => $text,
            $isLate => $this->overdue($board, $text),
            $date->toDateString() === $now->toDateString() => __($this->badge($board, 'today')),
            $date->toDateString() === $now->addDay()->toDateString() => __($this->badge($board, 'tomorrow')),
            default => $text,
        }];
    }

    /** A close date is a calendar day. A due date is a moment. */
    public function isLate(HasCustomAttributes $record, CustomAttribute $field, bool $isFinished, string $zone): bool
    {
        $value = $record->getCustomAttributeValue($field);

        return ! $isFinished && $value instanceof CarbonInterface
            && ($field->isDateField() ? $value->toDateString() < now($zone)->toDateString() : $value->isPast());
    }

    public function overdue(OpenedBoard $board, string $date): string
    {
        return __($this->badge($board, 'overdue'), ['date' => $date]);
    }

    /**
     * When the record was made or changed. A record made and changed on one day says so once.
     *
     * @param  list<string>  $shown  the attributes on the card
     */
    public function history(OpenedBoard $board, Model $record, string $key, array $shown, string $zone): ?string
    {
        $date = $record->getAttribute($key)?->setTimezone($zone);

        if (! $date instanceof CarbonImmutable) {
            return null;
        }

        $text = $this->short($date, now($zone));

        if ($board->state->showLabels) {
            return $text;
        }

        $both = array_values(array_intersect($shown, ['created_at', 'updated_at']));
        $isPaired = count($both) === 2 && $record->getAttribute($both[$key === $both[0] ? 1 : 0])?->setTimezone($zone)->isSameDay($date);

        return $isPaired && $key !== $both[0]
            ? null
            : trans()->string('filament/pages/boards.card_attributes.'.($isPaired ? 'created_and_updated' : $key), ['date' => $text]);
    }

    private function short(CarbonInterface $date, CarbonInterface $now): string
    {
        return $date->isoFormat($date->year === $now->year ? __('formats.iso.date_without_year') : 'll');
    }

    private function badge(OpenedBoard $board, string $name): string
    {
        return 'filament/pages/boards.'.($board->entity === CrmEntity::Opportunity ? 'opportunities' : 'tasks').".badges.{$name}";
    }
}
