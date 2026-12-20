<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Timing;

use Carbon\CarbonImmutable;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\Step;

final readonly class StepSchedule
{
    public function next(CarbonImmutable $anchor, Step $step, Definition $definition): CarbonImmutable
    {
        $local = $anchor->setTimezone($definition->timezone);
        $due = $step->unit === 'business' ? $local->addWeekdays($step->gap) : $local->addDays($step->gap);

        while (true) {
            if ($due->format('H:i') < $definition->startsAt) {
                $due = $due->setTimeFromTimeString($definition->startsAt);
            }

            if (in_array($due->isoWeekday(), $definition->days, true) && $due->format('H:i') < $definition->endsAt) {
                return $due->utc();
            }

            $due = $due->addDay()->startOfDay();
        }
    }
}
