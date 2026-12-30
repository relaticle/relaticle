<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Contracts\DescribesActivity;
use App\Data\ActivityEntry;
use App\Support\IconPath;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Relaticle\ActivityLog\Contracts\HasTimeline;
use Relaticle\ActivityLog\Renderers\RendererRegistry;
use Relaticle\ActivityLog\Timeline\TimelineEntry;

/**
 * @phpstan-import-type ActivityChange from ActivityEntry
 *
 * @phpstan-type DrawnEntry array{id: string, icon: string, title: string, text: ?string, changed: ?string, notes: list<string>, changes: list<ActivityChange>, badge: array{text: string, tone: string}|null, isEvent: bool, at: array{iso: string, full: string, ago: string}}
 */
final readonly class RecordActivity
{
    public function __construct(private RendererRegistry $renderers) {}

    /**
     * The newest entries by week.
     *
     * @return array{groups: list<array{label: string, entries: list<DrawnEntry>}>, hasMore: bool}
     */
    public function byWeek(HasTimeline $record, int $count): array
    {
        $entries = $record->timeline()->get();

        return [
            'groups' => array_values($entries
                ->take($count)
                ->groupBy(fn (TimelineEntry $entry): string => $this->week($entry->occurredAt))
                ->map(fn (Collection $week, string $label): array => ['label' => $label, 'entries' => $this->draw($week)])
                ->all()),
            'hasMore' => $entries->count() > $count,
        ];
    }

    /**
     * @param  Collection<int, TimelineEntry>  $entries
     * @return list<DrawnEntry>
     */
    public function draw(Collection $entries): array
    {
        $drawn = [];

        foreach ($entries as $entry) {
            $renderer = $this->renderers->resolve($entry);

            if (! $renderer instanceof DescribesActivity) {
                continue;
            }

            $words = $renderer->describe($entry);
            $drawn[] = [
                'id' => $entry->id,
                'icon' => IconPath::for($words->icon),
                'title' => $words->title,
                'text' => $words->text,
                'changed' => $words->changed,
                'notes' => $words->notes,
                'changes' => $words->changes,
                'badge' => $words->badge,
                'isEvent' => $words->isEvent,
                'at' => [
                    'iso' => $entry->occurredAt->toIso8601String(),
                    'full' => $entry->occurredAt->isoFormat('lll'),
                    'ago' => $entry->occurredAt->diffForHumans(syntax: null, short: true),
                ],
            ];
        }

        return $drawn;
    }

    private function week(CarbonImmutable $at): string
    {
        $week = $at->startOfWeek(CarbonImmutable::MONDAY);
        $thisWeek = CarbonImmutable::now()->startOfWeek(CarbonImmutable::MONDAY);

        return match (true) {
            $week->equalTo($thisWeek) => __('activity-log::messages.groups.this_week'),
            $week->equalTo($thisWeek->subWeek()) => __('activity-log::messages.groups.last_week'),
            default => __('activity-log::messages.groups.week_of', ['date' => $week->format($week->isSameYear($thisWeek) ? 'M j' : 'M j, Y')]),
        };
    }
}
