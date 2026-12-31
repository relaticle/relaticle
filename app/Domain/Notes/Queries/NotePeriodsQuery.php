<?php

declare(strict_types=1);

namespace App\Domain\Notes\Queries;

use App\Domain\Records\Data\RecordTableRows;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Enums\CreatedPeriod;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/**
 * How many of the notes that pass the filters were created in each period, on every page together.
 */
final readonly class NotePeriodsQuery
{
    public function __construct(private RecordTableQuery $records) {}

    /**
     * @return array<string, int>
     */
    public function counts(User $user, Workspace $workspace, RecordTableRows $rows): array
    {
        $now = Date::now($rows->zone->name);
        $query = $this->records->matching(CrmEntity::Note, $user, $workspace, $rows)->toBase()->selectRaw('count(*) as earlier');

        foreach (CreatedPeriod::cases() as $period) {
            $start = $period->startsAt($now);

            if ($start instanceof CarbonImmutable) {
                $query->selectRaw("count(*) filter (where notes.created_at >= ?) as {$period->value}", [$start->utc()]);
            }
        }

        // The notes of today are also notes of this week, and a week can begin before its month or year does.
        $reached = (array) $query->first();
        $counts = [];
        $newer = 0;

        foreach (CreatedPeriod::cases() as $period) {
            $counts[$period->value] = max((int) $reached[$period->value] - $newer, 0);
            $newer = max((int) $reached[$period->value], $newer);
        }

        return $counts;
    }
}
