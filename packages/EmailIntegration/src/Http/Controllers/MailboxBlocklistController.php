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
use Relaticle\EmailIntegration\Actions\AddMailboxBlocklistEntries;
use Relaticle\EmailIntegration\Actions\DeleteMailboxBlocklistEntry;
use Relaticle\EmailIntegration\Actions\UpdateMailboxBlocklistEntry;
use Relaticle\EmailIntegration\Http\Requests\HiddenAddressesRequest;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailBlocklist;

final readonly class MailboxBlocklistController
{
    public function store(HiddenAddressesRequest $request, #[RouteParameter('account')] string $account, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, AddMailboxBlocklistEntries $add): JsonResponse
    {
        $add->execute($user, $this->mailbox($user, $workspace, $account), $request->addresses());

        return $this->said('added');
    }

    public function update(Request $request, #[RouteParameter('account')] string $account, #[RouteParameter('entry')] string $entry, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateMailboxBlocklistEntry $update): JsonResponse
    {
        $request->validate(['include_subdomains' => ['required', 'boolean']]);

        $update->execute($user, $this->entry($user, $workspace, $account, $entry), $request->boolean('include_subdomains'));

        return $this->said('added');
    }

    public function destroy(#[RouteParameter('account')] string $account, #[RouteParameter('entry')] string $entry, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DeleteMailboxBlocklistEntry $delete): JsonResponse
    {
        $delete->execute($user, $this->entry($user, $workspace, $account, $entry));

        return $this->said('deleted');
    }

    private function mailbox(User $user, Workspace $workspace, string $id): ConnectedAccount
    {
        return ConnectedAccount::query()->ownedBy($user, $workspace)->findOrFail($id);
    }

    private function entry(User $user, Workspace $workspace, string $account, string $id): EmailBlocklist
    {
        return $this->mailbox($user, $workspace, $account)->blocklist()->findOrFail($id);
    }

    private function said(string $what): JsonResponse
    {
        return response()->json(new Notice('success', __("filament/pages/email-account-settings.blocklist.notifications.{$what}")));
    }
}
