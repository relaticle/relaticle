<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Contracts\Billing;
use App\Data\Notice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\EmailIntegration\Actions\DisconnectConnectedAccountAction;
use Relaticle\EmailIntegration\Actions\SaveMailboxSharingTier;
use Relaticle\EmailIntegration\Actions\UpdateConnectedAccountSettingsAction;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\Presenters\MailboxCard;
use Relaticle\EmailIntegration\Http\Presenters\SignatureCards;
use Relaticle\EmailIntegration\Http\Requests\MailboxSettingsRequest;
use Relaticle\EmailIntegration\Http\ViewModels\MailboxesViewModel;
use Relaticle\EmailIntegration\Http\ViewModels\MailboxViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\MailboxLinks;
use Relaticle\EmailIntegration\Services\PrivacyService;
use Relaticle\EmailIntegration\Support\SharingTierChangeConfirmation;

final readonly class MailboxController
{
    public function __construct(private EmailSettingsFrame $frame, private MailboxCard $card, private PrivacyService $privacy) {}

    public function index(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MailboxLinks $links, Billing $billing): Response
    {
        Gate::authorize('viewAny', Email::class);

        // Left by the provider's page when a mailbox could not be connected.
        if (is_string($error = $request->session()->get('error'))) {
            Inertia::flash('toast', new Notice('danger', $error));
        }

        return Inertia::render('EmailSettings/Mailboxes', new MailboxesViewModel($user, $workspace, $this->frame, $this->card, $links, $billing));
    }

    public function edit(#[RouteParameter('account')] string $account, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SignatureCards $signatures): Response
    {
        Gate::authorize('viewAny', Email::class);

        return Inertia::render('EmailSettings/Mailbox', new MailboxViewModel($this->mailbox($user, $workspace, $account), $workspace, $this->frame, $this->card, $signatures, $this->privacy));
    }

    public function update(MailboxSettingsRequest $request, #[RouteParameter('account')] string $account, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateConnectedAccountSettingsAction $save, SaveMailboxSharingTier $share): JsonResponse
    {
        $mailbox = $this->mailbox($user, $workspace, $account);
        $tier = $request->sharingTier();
        $changesSharing = $tier !== $this->privacy->tierForMailbox($mailbox);

        // The level can also have changed in another tab, and then the member was never asked.
        if ($changesSharing && ! $request->boolean('is_confirmed')) {
            throw ValidationException::withMessages(['is_confirmed' => SharingTierChangeConfirmation::modalHeading()]);
        }

        if ($changesSharing && ! SharingTierChangeConfirmation::isConfirmedBy($tier, $request->string('phrase')->toString())) {
            throw ValidationException::withMessages(['phrase' => __('email/privacy-settings.sharing_confirmation.phrase_mismatch', ['phrase' => SharingTierChangeConfirmation::phrase()])]);
        }

        $save->execute($mailbox, $request->validated());

        if ($changesSharing) {
            $share->execute($user, $mailbox, $tier);
        }

        return response()->json(new Notice('success', __('filament/pages/email-account-settings.notifications.saved')));
    }

    public function destroy(#[RouteParameter('account')] string $account, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DisconnectConnectedAccountAction $disconnect): JsonResponse
    {
        $disconnect->execute($this->mailbox($user, $workspace, $account));

        return response()->json(new Notice('success', __('filament/pages/email-accounts.notifications.disconnected.title'), __('filament/pages/email-accounts.notifications.disconnected.body')));
    }

    private function mailbox(User $user, Workspace $workspace, string $id): ConnectedAccount
    {
        return ConnectedAccount::query()->ownedBy($user, $workspace)->findOrFail($id);
    }
}
