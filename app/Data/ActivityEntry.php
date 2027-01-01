<?php

declare(strict_types=1);

namespace App\Data;

use Relaticle\ActivityLog\Timeline\TimelineEntry;

/**
 * What a reader sees of one line in the timeline.
 *
 * @phpstan-type ActivityChange array{label: string, old: string, new: string, full: array{old: string, new: string}|null}
 */
final readonly class ActivityEntry
{
    /**
     * @param  ?string  $text  what follows the title in the same sentence
     * @param  ?string  $changed  the attribute or the number of attributes a save changed
     * @param  list<string>  $notes
     * @param  list<ActivityChange>  $changes
     * @param  array{text: string, tone: string}|null  $badge
     */
    public function __construct(
        public string $icon,
        public string $title,
        public ?string $text = null,
        public ?string $changed = null,
        public array $notes = [],
        public array $changes = [],
        public ?array $badge = null,
        public bool $isEvent = false,
    ) {}

    /**
     * @param  array{text: string, tone: string}|null  $badge
     */
    public static function forEvent(TimelineEntry $entry, string $icon, string $label, ?string $byline = null, ?array $badge = null): self
    {
        return new self(
            icon: $icon,
            title: $entry->title ?? $label,
            notes: array_filter([$entry->description ?? $byline ?? $label]),
            badge: $badge,
            isEvent: true,
        );
    }
}
