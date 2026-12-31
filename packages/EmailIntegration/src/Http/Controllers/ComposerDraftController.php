<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Relaticle\EmailIntegration\Actions\DeleteDraftAttachmentAction;
use Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction;
use Relaticle\EmailIntegration\Actions\SaveComposerDraft;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Data\ComposerResult;
use Relaticle\EmailIntegration\Http\Requests\ComposerRequest;

final readonly class ComposerDraftController
{
    public function store(ComposerRequest $request, #[CurrentUser] User $user, SaveComposerDraft $save): JsonResponse
    {
        $draft = $request->draft();
        $saved = $save->execute($user, $draft, $request->uploads($draft));

        return response()->json(['notices' => $saved instanceof ComposerResult ? [...$saved->notices, ComposerNotice::draftSaved()] : []]);
    }

    public function destroy(#[RouteParameter('draft')] string $draft, #[CurrentUser] User $user, DeleteEmailDraftAction $delete): JsonResponse
    {
        $delete->executeIfExists($user, $draft);

        return response()->json([]);
    }

    public function destroyFile(#[RouteParameter('draft')] string $draft, #[RouteParameter('file')] string $file, #[CurrentUser] User $user, DeleteDraftAttachmentAction $delete): JsonResponse
    {
        $delete->execute($user, $draft, $file);

        return response()->json([]);
    }
}
