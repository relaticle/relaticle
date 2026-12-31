<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\ComposerOpener;

final readonly class ComposerReplyController
{
    public function __construct(private ComposerOpener $opener, private ComposerClient $client) {}

    /**
     * The reply left unfinished under this email, when there is one.
     */
    public function show(#[RouteParameter('email')] string $email, #[CurrentUser] User $user): JsonResponse
    {
        return response()->json($this->client->opened($user, $this->opener->resume($user, $email)));
    }

    public function store(Request $request, #[RouteParameter('email')] string $email, #[CurrentUser] User $user): JsonResponse
    {
        $request->validate(['mode' => ['required', Rule::in(ComposerDraft::REPLY_MODES)]]);

        return response()->json($this->client->opened($user, $this->opener->reply($user, $email, $request->string('mode')->toString())));
    }
}
