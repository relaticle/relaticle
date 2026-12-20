<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Models\Email;

final readonly class EmailStored
{
    use Dispatchable;

    public function __construct(public Email $email, public FetchedEmailData $data) {}
}
