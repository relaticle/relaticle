<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\Profile\RequestEmailChange;
use App\Models\User;
use App\Support\EmailAddress;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final readonly class EmailChangeController
{
    public function store(Request $request, #[CurrentUser] User $user, RequestEmailChange $change): Response
    {
        $email = EmailAddress::canonicalize($request->string('email')->toString());
        $change->execute($user, $email);

        Notification::make()
            ->success()
            ->title(__('filament-panels::auth/pages/edit-profile.notifications.email_change_verification_sent.title', ['email' => $email]))
            ->body(__('filament-panels::auth/pages/edit-profile.notifications.email_change_verification_sent.body', ['email' => $email]))
            ->send();

        // The profile may have got a new language just before, which only a new document speaks.
        return Inertia::location($request->headers->get('Referer', url()->previous()));
    }
}
