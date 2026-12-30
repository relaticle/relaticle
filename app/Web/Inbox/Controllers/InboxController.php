<?php

declare(strict_types=1);

namespace App\Web\Inbox\Controllers;

use App\Domain\Inbox\Actions\MarkAllNotificationsRead;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Inbox\Presenters\InboxPanel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InboxController
{
    public function __construct(private CurrentWorkspace $current, private InboxPanel $panel) {}

    public function show(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['since' => ['nullable', 'date']]);
        $since = $request->date('since');

        return response()->json($this->panel->props($user, $this->workspace(), $since?->format('Y-m-d H:i:s.u')));
    }

    public function update(#[CurrentUser] User $user, MarkAllNotificationsRead $markAll): JsonResponse
    {
        $markAll->execute($user, $this->workspace());

        return response()->json($this->panel->props($user, $this->workspace()));
    }

    private function workspace(): Workspace
    {
        $workspace = $this->current->get();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }
}
