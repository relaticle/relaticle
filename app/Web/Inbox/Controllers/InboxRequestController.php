<?php

declare(strict_types=1);

namespace App\Web\Inbox\Controllers;

use App\Domain\Inbox\Actions\DecideInboxRequest;
use App\Enums\Notifications\RequestOutcome;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Web\Inbox\Presenters\InboxPanel;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class InboxRequestController
{
    public function update(
        Request $request,
        #[RouteParameter('kind')] string $kind,
        #[RouteParameter('inboxRequest')] string $id,
        #[CurrentUser] User $user,
        CurrentWorkspace $current,
        DecideInboxRequest $decide,
        InboxPanel $panel,
    ): JsonResponse {
        $workspace = $current->get();
        abort_unless($workspace instanceof Workspace, 404);

        [$decided, $outcome] = $decide->execute($user, $workspace, $kind, $id, $request->boolean('approve') ? RequestOutcome::Approved : RequestOutcome::Denied) ?? [null, null];

        return response()->json([
            'inbox' => $panel->props($user, $workspace, said: $decided === null ? null : $outcome->announcement($decided->title)),
            'decided' => $decided === null ? null : $panel->request($decided, $outcome),
        ]);
    }
}
