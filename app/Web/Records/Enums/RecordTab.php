<?php

declare(strict_types=1);

namespace App\Web\Records\Enums;

use App\Enums\CrmEntity;
use App\Models\ActivityLog\Activity;
use App\Models\People;

/**
 * The tabs a record's page can hold. RecordPage::tabs() says which, in order.
 */
enum RecordTab: string
{
    case Activity = 'activities';
    case People = 'people';
    case Tasks = 'tasks';
    case Notes = 'notes';
    case Emails = 'emails';
    case Meetings = 'meetings';

    public function label(): string
    {
        return match ($this) {
            self::Activity => __('activity-log::messages.title'),
            self::People => __('filament/resources/person.navigation_label'),
            self::Tasks => __('filament/resources/task.navigation_label'),
            self::Notes => __('filament/resources/note.navigation_label'),
            self::Emails => __('filament/relation-managers/emails.title'),
            self::Meetings => __('filament/relation-managers/meetings.title'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Activity => 'lucide-clock',
            self::People => CrmEntity::People->icon(),
            self::Tasks => CrmEntity::Task->icon(),
            self::Notes => CrmEntity::Note->icon(),
            self::Emails => 'lucide-mail',
            self::Meetings => 'lucide-calendar',
        };
    }

    /** The record type the tab lists in a table, or null for a tab that draws its own list. */
    public function entity(): ?CrmEntity
    {
        return match ($this) {
            self::People => CrmEntity::People,
            self::Tasks => CrmEntity::Task,
            self::Notes => CrmEntity::Note,
            self::Activity, self::Emails, self::Meetings => null,
        };
    }
}
