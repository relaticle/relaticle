<?php

declare(strict_types=1);

namespace App\Web\Inbox\Controllers;

use App\Actions\Notifications\ArchiveNotification;
use App\Domain\Inbox\Actions\MarkNotificationRead;
use App\Models\Notification;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Inbox\Presenters\Inbox;
use App\Web\Inbox\Presenters\InboxPanel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InboxNotificationController
{
    public function __construct(private CurrentWorkspace $current, private Inbox $inbox, private InboxPanel $panel) {}

    public function update(Request $request, #[RouteParameter('notification')] string $notification, #[CurrentUser] User $user, MarkNotificationRead $mark): JsonResponse
    {
        $mark->execute($user, $this->find($user, $notification), $request->boolean('read'));

        return response()->json($this->panel->props($user, $this->workspace()));
    }

    public function destroy(#[RouteParameter('notification')] string $notification, #[CurrentUser] User $user, ArchiveNotification $archive): JsonResponse
    {
        $row = $this->find($user, $notification);

        $archive->execute($user, $row);

        return response()->json($this->panel->props($user, $this->workspace(), said: __('notifications.panel.announcements.archived', ['title' => $this->inbox->plainText($row)])));
    }

    private function find(User $user, string $id): Notification
    {
        return $this->inbox->rows($user, $this->workspace())->findOrFail($id);
    }

    private function workspace(): Workspace
    {
        $workspace = $this->current->get();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }
}
