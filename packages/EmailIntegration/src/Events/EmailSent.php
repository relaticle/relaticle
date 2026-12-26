<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Relaticle\EmailIntegration\Models\Email;

final readonly class EmailSent
{
    use Dispatchable;

    public function __construct(public Email $email) {}
}
