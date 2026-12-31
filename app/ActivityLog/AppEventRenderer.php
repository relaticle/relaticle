<?php

declare(strict_types=1);

namespace App\ActivityLog;

use App\Contracts\DescribesActivity;
use App\Data\ActivityEntry;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Relaticle\ActivityLog\Timeline\TimelineEntry;

final readonly class AppEventRenderer implements DescribesActivity
{
    public function __construct(private ViewFactory $viewFactory) {}

    public function render(TimelineEntry $entry): View|HtmlString
    {
        return $this->viewFactory->make('activity-log.entries.app-event', [
            'entry' => $entry,
            'drawn' => $this->describe($entry),
        ]);
    }

    public function describe(TimelineEntry $entry): ActivityEntry
    {
        $palette = AppEventPalette::from($entry->event);
        $causer = $entry->causer?->getAttribute('name');

        return ActivityEntry::forEvent($entry, $palette->getIcon(), $palette->getLabel(), is_string($causer) ? "{$causer} {$palette->inlineLabel()}" : null);
    }
}
