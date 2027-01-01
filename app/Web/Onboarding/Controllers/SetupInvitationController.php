<?php

declare(strict_types=1);

namespace App\Web\Onboarding\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Onboarding\Actions\FinishWorkspaceSetup;
use App\Domain\Workspaces\Rules\SendableInvitations;
use App\Models\User;
use App\Models\Workspace;
use App\Support\EmailAddress;
use App\Support\Workspaces\RoleOptions;
use App\Web\Onboarding\Support\SetupLanding;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final readonly class SetupInvitationController
{
    public function store(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, FinishWorkspaceSetup $finish): JsonResponse
    {
        $input = $request->validate([
            'emails' => ['nullable', 'string', new SendableInvitations($user)],
            'role' => ['required', Rule::in(array_keys(RoleOptions::assignable($user, $workspace)))],
        ], attributes: [
            'emails' => Str::lcfirst(__('filament/pages/workspaces.setup_workspace.invite.emails_label')),
            'role' => Str::lcfirst(__('workspaces.form.invite_as.label')),
        ]);

        $notices = $finish->execute($user, $workspace, EmailAddress::listIn($input['emails'] ?? ''), $input['role']);

        // The page the owner lands on tells them.
        foreach ($notices ?? [] as $notice) {
            Notification::make()->title($notice->title)->body($notice->body)->status($notice->status)->send();
        }

        return response()->json(['url' => $notices === null ? null : SetupLanding::of($workspace)]);
    }
}
