<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\ActivityEntry;
use Relaticle\ActivityLog\Contracts\TimelineRenderer;
use Relaticle\ActivityLog\Timeline\TimelineEntry;

/**
 * Says what an entry shows, so Blade and React draw the same words.
 */
interface DescribesActivity extends TimelineRenderer
{
    public function describe(TimelineEntry $entry): ActivityEntry;
}
