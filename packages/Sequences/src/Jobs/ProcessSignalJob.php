<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Actions\ProcessSignal;
use Relaticle\Sequences\Exceptions\AddressSetChanged;

#[Tries(1)]
final class ProcessSignalJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $workspaceId,
        public readonly string $signalId,
    ) {}

    // The change behind a signal is already committed, and the due command picks up a signal this push misses.
    public static function push(string $workspaceId, string $signalId): void
    {
        DB::afterCommit(static fn () => rescue(static fn () => Bus::dispatch(new self($workspaceId, $signalId))));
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
