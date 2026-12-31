<?php

declare(strict_types=1);

namespace App\Web\Auth\Controllers;

use Filament\Auth\Http\Requests\BlockEmailChangeVerificationRequest;
use Filament\Auth\Http\Requests\EmailChangeVerificationRequest;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The two links in the mails about a new address: one proves the new mailbox, the other one stops the change.
 */
final readonly class EmailChangeController
{
    public function update(EmailChangeVerificationRequest $request): RedirectResponse
    {
        $outcome = match (true) {
            $request->fulfill() => 'verified',
            $request->wasEmailUpdateRejected() => 'rejected',
            default => 'unavailable',
        };

        return $this->leave($request, "email-change-verification-controller.notifications.{$outcome}", $outcome === 'verified');
    }

    public function destroy(BlockEmailChangeVerificationRequest $request): RedirectResponse
    {
        $isBlocked = $request->fulfill();

        return $this->leave($request, 'block-email-change-verification-controller.notifications.'.($isBlocked ? 'blocked' : 'failed'), $isBlocked);
    }

    private function leave(Request $request, string $words, bool $isDone): RedirectResponse
    {
        Notification::make()
            ->title(__("filament-panels::auth/http/controllers/{$words}.title"))
            ->body(__("filament-panels::auth/http/controllers/{$words}.body", ['email' => e(decrypt($request->route('email')))]))
            ->status($isDone ? 'success' : 'danger')
            ->persistent()
            ->send();

        return redirect()->intended(route('app.entrance'));
    }
}
