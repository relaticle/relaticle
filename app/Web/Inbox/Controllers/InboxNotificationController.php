<?php

declare(strict_types=1);

namespace App\Web\Inbox\Controllers;

use App\Actions\Notifications\ArchiveNotification;
use App\Attributes\ActiveWorkspace;
use App\Domain\Inbox\Actions\MarkNotificationRead;
use App\Models\Notification;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Inbox\Presenters\Inbox;
use App\Web\Inbox\Presenters\InboxPanel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InboxNotificationController
{
    public function __construct(private Inbox $inbox, private InboxPanel $panel) {}

    public function update(Request $request, #[RouteParameter('notification')] string $notification, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MarkNotificationRead $mark): JsonResponse
    {
        $mark->execute($user, $this->find($user, $workspace, $notification), $request->boolean('read'));

        return response()->json($this->panel->props($user, $workspace));
    }

    public function destroy(#[RouteParameter('notification')] string $notification, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ArchiveNotification $archive): JsonResponse
    {
        $row = $this->find($user, $workspace, $notification);

        $archive->execute($user, $row);

        return response()->json($this->panel->props($user, $workspace, said: __('notifications.panel.announcements.archived', ['title' => $this->inbox->plainText($row)])));
    }

    private function find(User $user, Workspace $workspace, string $id): Notification
    {
        return $this->inbox->rows($user, $workspace)->findOrFail($id);
    }
}
