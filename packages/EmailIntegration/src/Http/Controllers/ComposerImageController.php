<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Media\UploadAllowlist;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Support\ComposerInlineImage;

final readonly class ComposerImageController
{
    public function store(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, ComposerInlineImage $images): JsonResponse
    {
        abort_unless(ConnectedAccount::hasConnectedFor($user, $workspace), 403);

        $types = array_filter(UploadAllowlist::mimeTypes(), UploadAllowlist::isImage(...));
        $request->validate(['image' => ['required', 'file', 'mimetypes:'.implode(',', $types), 'max:'.intdiv(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES, 1024)]]);

        /** @var UploadedFile $image */
        $image = $request->file('image');
        $path = $image->store(EmailAttachment::composeImagesDirectory($workspace->id), ['disk' => EmailAttachment::disk(), 'visibility' => 'private']);

        return response()->json(['id' => $path, 'url' => $images->previewUrl($user, $path)], 201);
    }
}
