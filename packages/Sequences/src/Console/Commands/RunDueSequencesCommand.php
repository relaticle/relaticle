<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Console\Commands;

use App\Enums\CreationSource;
use App\Models\Scopes\WorkspaceScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\ImportWizard\Jobs\ExecuteImportJob;
use Relaticle\Sequences\Exceptions\SignalStalled;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Jobs\ProcessSignalJob;
use Relaticle\Sequences\Jobs\RunDueStepJob;
use Relaticle\Sequences\Models\SequenceSignal;

#[Description('Dispatch the current step of each due sequence run and each signal no worker finished.')]
#[Signature('sequences:run-due')]
final class RunDueSequencesCommand extends Command
{
    public function handle(): int
    {
        $runs = Run::query()->withoutGlobalScope(WorkspaceScope::class)->due()
            ->select(['workspace_id', 'id', 'step_id'])->lazyById(1000);

        foreach ($runs as $run) {
            dispatch(new RunDueStepJob($run->workspace_id, $run->id, $run->step_id));
        }

        $signals = SequenceSignal::query()->withoutGlobalScope(WorkspaceScope::class)->whereNull('processed_at')->where('created_at', '<=', now()->subMinute())
            // An import stores a record's values after the row that created it, so its entry signals wait out the import job.
            ->whereNot(static fn (Builder $query): Builder => $query->where('kind', SequenceSignal::ENTRY)->where('source', CreationSource::IMPORT->value)
                ->where('created_at', '>', now()->subSeconds(ExecuteImportJob::TIMEOUT_SECONDS)))
            ->where(static fn (Builder $query): Builder => $query->where('attempts', '<=', SequenceSignal::MAX_ATTEMPTS)->orWhere('attempted_at', '<=', now()->subHour()))
            ->select(['workspace_id', 'id', 'kind', 'source', 'attempts'])->lazyById(100);

        foreach ($signals as $signal) {
            $this->reportStalled($signal);
            ProcessSignalJob::push($signal->workspace_id, $signal->id, $signal->source);
        }

        return self::SUCCESS;
    }

    private function reportStalled(SequenceSignal $signal): void
    {
        $unprocessed = SequenceSignal::query()->withoutGlobalScope(WorkspaceScope::class)->whereKey($signal->id)->whereNull('processed_at');
        if ((clone $unprocessed)->where('attempts', SequenceSignal::MAX_ATTEMPTS)->increment('attempts', 1, ['attempted_at' => now()]) === 1) {
            report(SignalStalled::after($signal->id, $signal->kind, SequenceSignal::MAX_ATTEMPTS));
        } elseif ($signal->attempts > SequenceSignal::MAX_ATTEMPTS) {
            $unprocessed->update(['attempted_at' => now()]);
        }
    }
}
