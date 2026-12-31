<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\EmailIntegration\Http\Requests\ComposerRequest;
use Relaticle\EmailIntegration\Services\ComposerClient;
use Relaticle\EmailIntegration\Services\ComposerOpener;

final readonly class ComposerController
{
    public function __construct(private ComposerClient $client) {}

    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return response()->json($this->client->forUser($user));
    }

    public function store(ComposerRequest $request, #[CurrentUser] User $user, ComposerOpener $opener): JsonResponse
    {
        $start = $request->draft();

        return response()->json($this->client->opened($user, $opener->compose($user, $start, $start->draftId)));
    }
}
