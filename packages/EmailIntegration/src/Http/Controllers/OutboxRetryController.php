<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Relaticle\EmailIntegration\Actions\RetryFailedEmailAction;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use RuntimeException;

final readonly class OutboxRetryController
{
    public function store(#[RouteParameter('email')] string $email, #[CurrentUser] User $user, ComposedEmailsQuery $emails, RetryFailedEmailAction $retry): JsonResponse
    {
        $found = $emails->outbox($user, $email);
        abort_unless($found instanceof Email, 404);

        try {
            $retry->execute($found);
        } catch (RuntimeException) {
            return response()->json(ComposerNotice::statusChanged());
        }

        return response()->json(new ComposerNotice('success', __('filament/pages/email-outbox.notifications.retry_queued')));
    }
}
