<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Contracts;

use Closure;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Throwable;

/**
 * What the outbox asks about an email that another feature holds a link to. Ordinary mail has no link.
 */
interface LinkedMail
{
    /** Where the email is reviewed when its link owns sending, editing and deleting it. */
    public function reviewUrl(Email $email): ?string;

    /** The link that stops this kind of mail for its recipient, sent as a List-Unsubscribe header. */
    public function unsubscribeUrl(Email $email): ?string;

    /**
     * Wraps the worker's claim, the last step before the provider call. Null means the provider is not called.
     *
     * @param  Closure(): ?Email  $claim
     */
    public function handoff(string $emailId, Closure $claim): ?Email;

    /**
     * Wraps a change of status that is not the handoff, so the link takes its locks first and sees the result.
     *
     * @template T
     *
     * @param  Closure(): T  $apply
     * @return T
     */
    public function changing(string $emailId, EmailStatus $to, Closure $apply): mixed;

    /** Whether a retry may call the provider again after its lookup found no sent message. */
    public function resend(Email $email): bool;

    public function threw(Email $email, Throwable $error): void;
}
