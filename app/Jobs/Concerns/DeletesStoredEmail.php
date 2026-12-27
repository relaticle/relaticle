<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;

trait DeletesStoredEmail
{
    /**
     * Commits batch by batch, so a mailbox too large for one run keeps its progress and the next run continues.
     *
     * @param  Closure(): int  $deleteBatch
     */
    private function deleteStoredEmail(Closure $deleteBatch): bool
    {
        // Leaves two minutes of the job's timeout for the rest of the purge.
        $stopAt = now()->addMinutes(3);

        while (DB::transaction($deleteBatch) > 0) {
            if (now()->greaterThanOrEqualTo($stopAt)) {
                $this->release();

                return false;
            }
        }

        return true;
    }
}
