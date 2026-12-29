<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Relaticle\EmailIntegration\Http\Requests\ComposerRequest;
use Relaticle\EmailIntegration\Services\ComposerChoices;
use Relaticle\EmailIntegration\Services\ComposerClient;

/**
 * The subject and the text a template puts in the email that is written, with the signature the email has now.
 */
final readonly class ComposerTemplateTextController
{
    public function __construct(private ComposerChoices $choices, private ComposerClient $client) {}

    public function __invoke(ComposerRequest $request, #[RouteParameter('template')] string $template, #[CurrentUser] User $user): JsonResponse
    {
        $draft = $this->choices->template($user, $request->draft(), $template);

        return response()->json(Arr::only($this->client->draft($user, $draft), ['subject', 'bodyHtml']));
    }
}
