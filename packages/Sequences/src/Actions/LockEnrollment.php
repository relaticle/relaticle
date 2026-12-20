<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Scopes\WorkspaceScope;
use App\Support\Database\AdvisoryLock;
use App\Support\EmailAddress;
use Closure;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class LockEnrollment
{
    public function __construct(private AdvisoryLock $lock) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function execute(SequenceVersion $version, EnrollmentInput $input, Closure $callback): mixed
    {
        $workspace = $version->workspace_id;
        $target = $input->target ?? $input->sourceType->value.':'.$input->sourceId;
        $person = $input->recipientId ?? (str_starts_with($target, 'people:') ? substr($target, 7) : null);
        $key = "enroll:$workspace:$version->sequence_id:$target:$person";
        $acquire = fn (): mixed => $this->lock->transactional($key, static function () use ($workspace, $version, $callback): mixed {
            Sequence::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace)
                ->sharedLock()->findOrFail($version->sequence_id);

            return $callback();
        });
        $recipient = fn (): mixed => $person ? $this->lock->transactional("outreach:$workspace:person:$person", $acquire) : $acquire();

        return $input->address
            ? $this->lock->transactional("outreach:$workspace:address:".EmailAddress::canonicalize($input->address), $recipient)
            : $recipient();
    }
}
