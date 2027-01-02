<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Jobs;

use App\Enums\CreationSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Auth;
use Relaticle\Sequences\Actions\ActAsSystem;
use Relaticle\Sequences\Actions\ChangeRuns;
use Symfony\Component\HttpKernel\Exception\HttpException;

#[Tries(3)]
#[Timeout(280)]
#[Backoff(10)]
final class ChangeRunsJob implements ShouldQueue
{
    use Batchable;
    use Queueable;

    /** @param list<string> $ids */
    public function __construct(
        public readonly string $workspaceId,
        public readonly string $userId,
        public readonly string $command,
        public readonly array $ids,
        public readonly string $detail,
        public readonly string $requestId,
    ) {
        $this->onQueue('imports');
    }

    public function handle(ActAsSystem $system, ChangeRuns $change): void
    {
        $workspace = Workspace::query()->find($this->workspaceId);
        $user = $workspace ? User::query()->memberOf($workspace)->find($this->userId) : null;
        if (! $workspace || ! $user) {
            return;
        }
        $user->forceFill(['current_workspace_id' => $workspace->id])->setRelation('currentWorkspace', $workspace);

        $system->execute($workspace, function () use ($user, $change): void {
            Auth::guard('web')->setUser($user);
            try {
                CurrentSource::during(CreationSource::WEB, fn (): ?string => $change->execute($user, $this->command, $this->ids, $this->detail, $this->requestId));
            } catch (HttpException) {
                // The member may no longer change runs, so nobody is changed for them.
            }
        });
    }
}
