<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\EmailIntegration\Actions\CreateSignatureAction;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Http\Requests\SignatureRequest;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\ComposerMailboxes;

final readonly class ComposerSignatureController
{
    public function store(SignatureRequest $request, #[CurrentUser] User $user, ComposerMailboxes $mailboxes, CreateSignatureAction $create, ComposerClient $client): JsonResponse
    {
        $mailbox = $mailboxes->find($user, $request->string('mailbox')->toString());
        abort_unless($mailbox instanceof ConnectedAccount, 404);

        $signature = $create->execute($mailbox, $request->signature());

        return response()->json(['id' => (string) $signature->getKey(), 'notice' => ComposerNotice::signatureCreated(), 'choices' => $client->choices($user)], 201);
    }
}
