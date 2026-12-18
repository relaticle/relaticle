<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Models\Company;
use App\Models\People;
use Filament\Schemas\Components\Icon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Filament\Integration\Support\SourceMark;
use Relaticle\Enrichment\Models\Enrichment;

final readonly class EnrichedMarks
{
    /** @param Collection<int, Enrichment> $rows */
    private function __construct(private People|Company $record, private Collection $rows) {}

    public static function for(People|Company $record): self
    {
        return new self($record, Enrichment::query()->forRecord($record)->removable()->get());
    }

    public function removable(): bool
    {
        return $this->rows->isNotEmpty();
    }

    /** @return list<Icon> */
    public function icons(string ...$targets): array
    {
        $at = $this->rows->flatMap(static fn (Enrichment $row): array => $row->written ?? [])
            ->filter(fn (array $entry): bool => in_array($entry['target'], $targets, true) && Enrichment::holds($this->record, $entry))
            ->max('at');

        return is_string($at) ? [SourceMark::icon(WriteSource::Enrichment, Date::parse($at))] : [];
    }
}
