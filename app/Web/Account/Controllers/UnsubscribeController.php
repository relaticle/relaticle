<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\User\UpdateNotificationPreferences;
use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Models\User;
use App\Web\Account\ViewModels\UnsubscribeViewModel;
use App\Web\Frame\Support\StandalonePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response as PlainResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Behind the link under a digest. The signature stands for the person, so nobody has to sign in.
 */
final readonly class UnsubscribeController implements StandalonePage
{
    public function show(User $user, NotificationType $type): Response
    {
        return Inertia::render('Steps/Unsubscribe', new UnsubscribeViewModel($user, $type));
    }

    public function store(Request $request, User $user, NotificationType $type, UpdateNotificationPreferences $update): Response|PlainResponse
    {
        $update->execute($user, $type, NotificationChannel::Email, false);

        // A mail program unsubscribes by itself and reads no page.
        if ($request->expectsJson() || $request->has('List-Unsubscribe')) {
            return response()->noContent(PlainResponse::HTTP_OK);
        }

        return $this->show($user, $type);
    }
}
