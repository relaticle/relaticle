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
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Relaticle\EmailIntegration\Actions\CreateSignatureAction;
use Relaticle\EmailIntegration\Actions\DeleteSignatureAction;
use Relaticle\EmailIntegration\Actions\UpdateSignatureAction;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Http\Presenters\SignatureCards;
use Relaticle\EmailIntegration\Http\Requests\SignatureRequest;
use Relaticle\EmailIntegration\Http\ViewModels\SignaturesViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailSignature;

final readonly class SignatureController
{
    public function index(#[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, EmailSettingsFrame $frame, SignatureCards $cards): Response
    {
        Gate::authorize('viewAny', Email::class);

        return Inertia::render('EmailSettings/Signatures', new SignaturesViewModel($user, $workspace, $frame, $cards));
    }

    public function store(SignatureRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CreateSignatureAction $create): JsonResponse
    {
        $mailbox = ConnectedAccount::query()->ownedBy($user, $workspace)->findOrFail($request->string('mailbox')->toString());

        $create->execute($mailbox, $request->signature());

        return $this->said('created');
    }

    public function update(SignatureRequest $request, #[RouteParameter('signature')] string $signature, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, UpdateSignatureAction $update): JsonResponse
    {
        $update->execute($this->signature($user, $workspace, $signature), $request->signature());

        return $this->said('updated');
    }

    public function destroy(#[RouteParameter('signature')] string $signature, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DeleteSignatureAction $delete): JsonResponse
    {
        $delete->execute($this->signature($user, $workspace, $signature));

        return $this->said('deleted');
    }

    private function signature(User $user, Workspace $workspace, string $id): EmailSignature
    {
        return EmailSignature::query()->ownedBy($user, $workspace)->findOrFail($id);
    }

    private function said(string $what): JsonResponse
    {
        return response()->json(new Notice('success', __("filament/pages/email-signatures.notifications.{$what}")));
    }
}
