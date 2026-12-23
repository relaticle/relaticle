<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Jobs\Concerns\DeletesStoredEmail;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\CountCrashesAsExceptions;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Jetstream\Contracts\DeletesUsers;

#[CountCrashesAsExceptions]
#[DeleteWhenMissingModels]
#[MaxExceptions(2)]
#[Timeout(300)]
#[Tries(50)]
#[UniqueFor(900)]
final class PurgeUser implements ShouldBeUnique, ShouldQueue
{
    use DeletesStoredEmail;
    use Queueable;

    public function __construct(public readonly User $user)
    {
        $this->onQueue('imports');
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->user->getKey();
    }

    public function handle(DeletesUsers $deletesUsers): void
    {
        if (! $this->deleteStoredEmail(fn (): int => $this->lockDueUser()?->deleteStoredEmailBatch() ?? 0)) {
            return;
        }

        $purged = DB::transaction(function () use ($deletesUsers): bool {
            $user = $this->lockDueUser();

            if (! $user instanceof User) {
                return false;
            }

            $deletesUsers->delete($user);

            return true;
        });

        if ($purged) {
            Log::info('Purged user account', ['user_id' => $this->user->getKey(), 'email' => $this->user->email]);
        }
    }

    private function lockDueUser(): ?User
    {
        $user = User::query()->whereKey($this->user->getKey())->lockForUpdate()->first();

        return $user?->isDeletionDue() ? $user : null;
    }
}
