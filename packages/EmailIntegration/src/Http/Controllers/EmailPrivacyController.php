<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Data\Notice;
use App\Enums\WorkspaceCapability;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\EmailIntegration\Actions\UpdateWorkspaceContactCreationSettingsAction;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\ViewModels\EmailPrivacyViewModel;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

/**
 * What the workspace hides from everyone, and which records its email creates.
 */
final readonly class EmailPrivacyController
{
    public function index(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, EmailSettingsFrame $frame, EmailVisibilityService $visibility): Response
    {
        abort_unless($user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::EmailManage), 403);

        return Inertia::render('EmailSettings/Privacy', new EmailPrivacyViewModel($user, $workspace, $request->query('tab') === 'record_creation' ? 'record_creation' : 'visibility', $frame, $visibility));
    }

    public function update(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateWorkspaceContactCreationSettingsAction $save): JsonResponse
    {
        $request->validate(['mode' => ['required', Rule::enum(ContactCreationMode::class)], 'creates_companies' => ['required', 'boolean']]);

        $save->execute($workspace, $user, ContactCreationMode::from($request->string('mode')->toString()), $request->boolean('creates_companies'));

        return response()->json(new Notice('success', __('filament/pages/email-privacy-settings.notifications.saved')));
    }
}
