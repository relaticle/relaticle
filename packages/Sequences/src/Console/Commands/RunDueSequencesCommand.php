<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Console\Commands;

use App\Models\Scopes\WorkspaceScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Jobs\RunDueStepJob;

#[Description('Dispatch the current step of each due sequence run.')]
#[Signature('sequences:run-due')]
final class RunDueSequencesCommand extends Command
{
    public function handle(): int
    {
        $runs = Run::query()->withoutGlobalScope(WorkspaceScope::class)->due()
            ->select(['workspace_id', 'id', 'step_id'])->lazyById(100);

        foreach ($runs as $run) {
            dispatch(new RunDueStepJob($run->workspace_id, $run->id, $run->step_id))->afterCommit();
        }

        return self::SUCCESS;
    }
}
