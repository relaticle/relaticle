<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;

final readonly class MeetingStored
{
    use Dispatchable;

    public function __construct(public Meeting $meeting, public ConnectedAccount $account, public bool $created) {}
}
