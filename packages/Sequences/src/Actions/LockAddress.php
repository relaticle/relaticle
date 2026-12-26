<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Support\Database\AdvisoryLock;
use App\Support\EmailAddress;
use Closure;

final readonly class LockAddress
{
    public function __construct(private AdvisoryLock $lock) {}

    // The order is address, then run: every path that suppresses, starts or runs a step for an address takes
    // this key before it locks an enrollment or a run row.
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function execute(string $workspaceId, ?string $address, Closure $callback): mixed
    {
        return $address === null
            ? $callback()
            : $this->lock->transactional("outreach:$workspaceId:address:".EmailAddress::canonicalize($address), $callback);
    }
}
