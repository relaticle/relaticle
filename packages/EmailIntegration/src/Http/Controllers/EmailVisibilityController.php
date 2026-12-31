<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Data\Notice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Actions\AddWorkspaceEmailVisibilityEntries;
use Relaticle\EmailIntegration\Actions\DeleteWorkspaceEmailVisibilityEntryAction;
use Relaticle\EmailIntegration\Actions\UpdateWorkspaceEmailVisibilityEntryAction;
use Relaticle\EmailIntegration\Actions\UpdateWorkspaceEmailVisibilityEntrySubdomainsAction;
use Relaticle\EmailIntegration\Enums\EmailVisibilityEnforcement;
use Relaticle\EmailIntegration\Http\Requests\HiddenAddressesRequest;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

final readonly class EmailVisibilityController
{
    public function store(HiddenAddressesRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, AddWorkspaceEmailVisibilityEntries $add): JsonResponse
    {
        $add->execute($workspace, $user, $request->addresses());

        return $this->said('added');
    }

    public function update(Request $request, #[RouteParameter('entry')] string $entry, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateWorkspaceEmailVisibilityEntryAction $enforce, UpdateWorkspaceEmailVisibilityEntrySubdomainsAction $widen): JsonResponse
    {
        $request->validate([
            'enforcement' => ['required_without:include_subdomains', Rule::enum(EmailVisibilityEnforcement::class)],
            'include_subdomains' => ['boolean'],
        ]);

        $found = $this->entry($workspace, $entry);

        if ($request->has('include_subdomains')) {
            $widen->execute($workspace, $user, $found, $request->boolean('include_subdomains'));

            return $this->said('added');
        }

        $enforce->execute($workspace, $user, $found, EmailVisibilityEnforcement::from($request->string('enforcement')->toString()));

        return $this->said('updated');
    }

    public function destroy(#[RouteParameter('entry')] string $entry, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DeleteWorkspaceEmailVisibilityEntryAction $delete): JsonResponse
    {
        $delete->execute($workspace, $user, $this->entry($workspace, $entry));

        return $this->said('deleted');
    }

    private function entry(Workspace $workspace, string $id): WorkspaceEmailBlocklist
    {
        return WorkspaceEmailBlocklist::query()->where('workspace_id', $workspace->getKey())->findOrFail($id);
    }

    private function said(string $what): JsonResponse
    {
        return response()->json(new Notice('success', __("filament/pages/email-privacy-settings.visibility.notifications.{$what}")));
    }
}
