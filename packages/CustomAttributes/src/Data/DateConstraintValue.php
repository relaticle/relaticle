<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Relaticle\CustomAttributes\Enums\DateAnchor;
use Relaticle\CustomAttributes\Enums\DateOffsetDirection;
use Relaticle\CustomAttributes\Enums\DateUnit;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class DateConstraintValue extends Data
{
    public function __construct(
        public DateAnchor $anchor,
        public int $offset = 0,
        public DateUnit $offsetUnit = DateUnit::Days,
        public DateOffsetDirection $offsetDirection = DateOffsetDirection::After,
        public ?string $fixedDate = null,
        public ?string $fieldReference = null,
    ) {}

    public function resolve(?Closure $getCallback = null, ?Model $record = null): CarbonInterface
    {
        $base = match ($this->anchor) {
            DateAnchor::Today => today(),
            DateAnchor::FixedDate => Date::parse($this->fixedDate)->startOfDay(),
            DateAnchor::CustomField => $this->resolveCustomField($getCallback),
            DateAnchor::RecordCreated => $record?->getAttribute('created_at')?->copy() ?? today(),
        };

        if ($this->offset === 0) {
            return $base;
        }

        return $this->offsetDirection === DateOffsetDirection::Before
            ? $base->sub($this->offsetUnit->value, $this->offset)
            : $base->add($this->offsetUnit->value, $this->offset);
    }

    private function resolveCustomField(?Closure $getCallback): CarbonInterface
    {
        $value = $getCallback instanceof Closure ? $getCallback('custom_fields.'.$this->fieldReference) : null;

        if ($value === null || $value === '') {
            return today();
        }

        return Date::parse($value)->startOfDay();
    }
}
