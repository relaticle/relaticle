<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Models\Email;

final readonly class RefuseLinkedMail
{
    public function __construct(private LinkedMail $linked) {}

    /** @throws ValidationException when the email is sent, changed and deleted in the review of its link */
    public function execute(Email $email): void
    {
        $url = $this->linked->reviewUrl($email);

        if ($url !== null) {
            throw ValidationException::withMessages(['draft_id' => __('filament/emails/composer.linked.refused', ['url' => $url])]);
        }
    }
}
