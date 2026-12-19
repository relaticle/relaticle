<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Description('Delete unauthenticated database sessions inactive for more than a specified number of hours')]
#[Signature('sessions:prune-guests
                            {--hours=24 : Delete guest sessions inactive for more than this many hours}')]
final class PruneGuestSessionsCommand extends Command
{
    private const int CHUNK_SIZE = 5000;

    public function handle(): void
    {
        if (config('session.driver') !== 'database') {
            $this->info('Skipped: session driver is not database.');

            return;
        }

        $hours = max(1, (int) $this->option('hours'));
        $cutoff = now()->subHours($hours)->getTimestamp();
        $connection = config('session.connection');
        $connectionName = is_string($connection) ? $connection : null;
        $table = (string) config('session.table', 'sessions');
        $pruned = 0;

        do {
            $ids = DB::connection($connectionName)
                ->table($table)
                ->whereNull('user_id')
                ->where('last_activity', '<', $cutoff)
                ->limit(self::CHUNK_SIZE)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $pruned += DB::connection($connectionName)
                ->table($table)
                ->whereIn('id', $ids->all())
                ->whereNull('user_id')
                ->where('last_activity', '<', $cutoff)
                ->delete();
        } while ($ids->count() === self::CHUNK_SIZE);

        $this->info("Pruned {$pruned} guest session(s).");
    }
}
