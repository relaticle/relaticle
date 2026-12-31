<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Actions\User\UpdateNotificationPreferences;
use App\Models\User;
use App\Web\Account\Requests\NotificationPreferenceRequest;
use App\Web\Account\ViewModels\NotificationsViewModel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

final readonly class NotificationPreferenceController
{
    public function index(): Response
    {
        return Inertia::render('Account/Notifications', resolve(NotificationsViewModel::class));
    }

    public function update(NotificationPreferenceRequest $request, #[CurrentUser] User $user, UpdateNotificationPreferences $update): JsonResponse
    {
        $isOn = $request->boolean('isOn');
        $update->execute($user, $request->type(), $request->channel(), $isOn);

        return response()->json(['isOn' => $isOn]);
    }
}
