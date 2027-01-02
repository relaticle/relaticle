<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Relaticle\Sequences\Actions\RunDueStep;

#[Tries(1)]
#[UniqueFor(600)]
final class RunDueStepJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceId,
        public readonly string $runId,
        public readonly string $stepId,
    ) {}

    public function uniqueId(): string
    {
        return "$this->runId:$this->stepId";
    }

    public function handle(RunDueStep $run): void
    {
        $run->execute($this->workspaceId, $this->runId, $this->stepId);
    }
}
