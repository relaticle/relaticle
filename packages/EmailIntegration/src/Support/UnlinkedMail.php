<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Support;

use Closure;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Throwable;

final readonly class UnlinkedMail implements LinkedMail
{
    public function reviewUrl(Email $email): ?string
    {
        return null;
    }

    public function unsubscribeUrl(Email $email): ?string
    {
        return null;
    }

    public function handoff(string $emailId, Closure $claim): ?Email
    {
        return $claim();
    }

    public function changing(string $emailId, EmailStatus $to, Closure $apply): mixed
    {
        return $apply();
    }

    public function resend(Email $email): bool
    {
        return true;
    }

    public function threw(Email $email, Throwable $error): void {}
}
