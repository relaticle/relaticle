<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Relaticle\EmailIntegration\Actions\CreateSignatureAction;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\ComposerContent;
use Relaticle\EmailIntegration\Services\ComposerMailboxes;

final readonly class ComposerSignatureController
{
    public function store(Request $request, #[CurrentUser] User $user, ComposerMailboxes $mailboxes, CreateSignatureAction $create, ComposerContent $content, ComposerClient $client): JsonResponse
    {
        $request->validate([
            'mailbox' => ['required', 'string'],
            'name' => ['required', 'string', 'max:'.EmailSignature::NAME_MAX_LENGTH],
            'content_html' => ['required', 'string'],
            'is_default' => ['boolean'],
        ], attributes: [
            'name' => __('filament/emails/composer.fields.signature_name'),
            'content_html' => __('filament/emails/composer.fields.signature_content'),
        ]);

        $mailbox = $mailboxes->find($user, $request->string('mailbox')->toString());
        abort_unless($mailbox instanceof ConnectedAccount, 404);

        $signature = $create->execute($mailbox, [
            'name' => $request->string('name')->toString(),
            'content_html' => $content->fromEditor($request->string('content_html')->toString()),
            'is_default' => $request->boolean('is_default'),
        ]);

        return response()->json(['id' => (string) $signature->getKey(), 'notice' => ComposerNotice::signatureCreated(), 'choices' => $client->choices($user)], 201);
    }
}
