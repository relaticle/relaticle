<?php

declare(strict_types=1);

namespace App\Web\Inbox\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Inbox\Actions\MarkAllNotificationsRead;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Inbox\Presenters\InboxPanel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InboxController
{
    public function __construct(private InboxPanel $panel) {}

    public function show(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace): JsonResponse
    {
        $request->validate(['since' => ['nullable', 'date']]);
        $since = $request->date('since');

        return response()->json($this->panel->props($user, $workspace, $since?->format('Y-m-d H:i:s.u')));
    }

    public function update(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MarkAllNotificationsRead $markAll): JsonResponse
    {
        $markAll->execute($user, $workspace);

        return response()->json($this->panel->props($user, $workspace));
    }
}
