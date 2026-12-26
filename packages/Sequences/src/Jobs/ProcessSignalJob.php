<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Jobs;

use App\Enums\CreationSource;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Exceptions\AddressSetChanged;

#[Tries(1)]
#[UniqueFor(600)]
final class ProcessSignalJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceId,
        public readonly string $signalId,
    ) {}

    // The change behind a signal is already committed, and the due command picks up a signal this push misses.
    // One import can match thousands of records, so its signals wait on the import queue and never in front of a due step.
    public static function push(string $workspaceId, string $signalId, ?string $source = null): void
    {
        $queue = $source === CreationSource::IMPORT->value ? 'imports' : null;
        DB::afterCommit(static fn () => rescue(static function () use ($workspaceId, $signalId, $queue): void {
            dispatch(new self($workspaceId, $signalId)->onQueue($queue));
        }));
    }

    public function uniqueId(): string
    {
        return $this->signalId;
    }

    public function handle(ProcessSignal $process): void
    {
        try {
            $process->execute($this->workspaceId, $this->signalId);
        } catch (AddressSetChanged) {
            self::push($this->workspaceId, $this->signalId);
        }
    }
}
