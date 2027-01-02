<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Timing;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\Step;

final readonly class StepSchedule
{
    /**
     * @param  non-empty-list<Step>  $steps
     * @return array<string, CarbonImmutable>
     */
    public function rescheduled(CarbonImmutable $date, array $steps, Definition $definition): array
    {
        if (! $date->isFuture() || ! $this->window($date, $definition)->equalTo($date)) {
            throw ValidationException::withMessages(['date' => __('sequences::work.future')]);
        }

        $current = array_shift($steps);

        return [$current->id => $date, ...$this->forecast($date, $steps, $definition)];
    }

    /**
     * @param  list<Step>  $steps
     * @return array<string, CarbonImmutable>
     */
    public function forecast(CarbonImmutable $anchor, array $steps, Definition $definition): array
    {
        $dates = [];
        foreach ($steps as $step) {
            $anchor = $this->next($anchor, $step, $definition);
            $dates[$step->id] = $anchor;
        }

        return $dates;
    }

    public function next(CarbonImmutable $anchor, Step $step, Definition $definition): CarbonImmutable
    {
        $local = $anchor->setTimezone($definition->timezone);
        $due = $step->unit === 'business' ? $local->addWeekdays($step->gap) : $local->addDays($step->gap);

        return $this->window($due, $definition);
    }

    public function window(CarbonImmutable $date, Definition $definition): CarbonImmutable
    {
        $due = $date->setTimezone($definition->timezone);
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
