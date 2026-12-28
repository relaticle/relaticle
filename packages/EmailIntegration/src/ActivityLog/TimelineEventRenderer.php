<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\ActivityLog;

use App\Contracts\DescribesActivity;
use App\Data\ActivityEntry;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Relaticle\ActivityLog\Timeline\TimelineEntry;

final readonly class TimelineEventRenderer implements DescribesActivity
{
    public function __construct(private ViewFactory $viewFactory) {}

    /**
     * @return list<string>
     */
    public static function events(): array
    {
        return [
            ...array_column(EmailEventPalette::cases(), 'value'),
            ...array_column(MeetingEventPalette::cases(), 'value'),
        ];
    }

    public function render(TimelineEntry $entry): View|HtmlString
    {
        return $this->viewFactory->make('activity-log.entries.app-event', [
            'entry' => $entry,
            'drawn' => $this->describe($entry),
        ]);
    }

    public function describe(TimelineEntry $entry): ActivityEntry
    {
        $palette = EmailEventPalette::tryFrom($entry->event) ?? MeetingEventPalette::from($entry->event);

        return ActivityEntry::forEvent($entry, $palette->getIcon(), $palette->getLabel(), badge: $palette instanceof EmailEventPalette ? $palette->badge() : null);
    }
}
