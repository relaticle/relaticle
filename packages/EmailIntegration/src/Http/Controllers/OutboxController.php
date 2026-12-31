<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Relaticle\EmailIntegration\Actions\CancelQueuedEmails;
use Relaticle\EmailIntegration\Actions\RescheduleQueuedEmailAction;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use RuntimeException;

final readonly class OutboxController
{
    public function update(Request $request, #[RouteParameter('email')] string $email, #[CurrentUser] User $user, ComposedEmailsQuery $emails, RescheduleQueuedEmailAction $reschedule): JsonResponse
    {
        $zone = $user->effectiveTimezone();

        $request->validate(
            ['scheduled_for' => ['required', 'date_format:Y-m-d\TH:i', 'after:'.now($zone)->format('Y-m-d\TH:i')]],
            ['scheduled_for.after' => __('filament/pages/email-outbox.reschedule_past')],
            ['scheduled_for' => __('filament/pages/email-outbox.actions.reschedule_field')],
        );

        $found = $emails->outbox($user, $email);
        abort_unless($found instanceof Email, 404);

        try {
            $reschedule->execute($found, Date::parse($request->string('scheduled_for')->toString(), $zone)->utc());
        } catch (RuntimeException) {
            return response()->json(ComposerNotice::statusChanged());
        }

        return response()->json(new ComposerNotice('success', __('filament/pages/email-outbox.notifications.rescheduled')));
    }

    public function destroy(Request $request, #[CurrentUser] User $user, CancelQueuedEmails $cancel): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'max:'.RecordTable::MAX_SELECTED], 'ids.*' => ['string']]);

        ['cancelled' => $cancelled, 'skipped' => $skipped] = $cancel->execute($user, $request->array('ids'));

        return response()->json($skipped > 0
            ? new ComposerNotice('warning', __('filament/pages/email-outbox.notifications.bulk_cancelled_with_skipped', ['cancelled' => $cancelled, 'skipped' => $skipped]))
            : new ComposerNotice('success', trans_choice('filament/pages/email-outbox.notifications.bulk_cancelled', $cancelled)));
    }
}
