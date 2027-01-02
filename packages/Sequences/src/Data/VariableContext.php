<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Models\Enrollment;

final readonly class VariableContext
{
    /**
     * @param  array<string, CarbonImmutable>  $dates
     * @param  array<string, string|null>  $assignees
     * @param  Collection<int, RunEvent>|null  $events
     * @param  list<string>  $open
     * @param  array<string, string>  $texts  the AI texts of the run, by prompt id
     */
    public function __construct(
        public Company|People|Opportunity|null $target,
        public ?People $recipient,
        public ?string $address,
        public ?User $owner,
        public string $zone,
        public array $dates = [],
        public array $assignees = [],
        public ?Collection $events = null,
        public array $open = [],
        public array $texts = [],
    ) {}

    /** @param  list<Step>  $steps */
    public static function forRun(Enrollment $row, ?User $owner, string $zone, array $steps): self
    {
        $target = $row->target;
        $run = $row->run;
        $ids = array_column($steps, 'id');

        return new self(
            $target instanceof Company || $target instanceof People || $target instanceof Opportunity ? $target : null,
            $row->recipient, $row->address, $owner, $zone, $run->steps->pluck('planned_at', 'step_id')->all(),
            array_combine($ids, array_map($row->assignee(...), $steps)),
            $run->events->sortBy([['occurred_at', 'asc'], ['id', 'asc']])->values(),
            array_slice($ids, (int) array_search($run->step_id, $ids, true)), $row->ai_texts ?? [],
        );
    }
}
