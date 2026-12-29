<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use App\Support\Media\UploadAllowlist;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Support\ComposerInlineImage;

final readonly class ComposerImageController
{
    public function store(Request $request, #[CurrentUser] User $user, ComposerInlineImage $images): JsonResponse
    {
        $types = array_filter(UploadAllowlist::mimeTypes(), UploadAllowlist::isImage(...));
        $request->validate(['image' => ['required', 'file', 'mimetypes:'.implode(',', $types), 'max:'.intdiv(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES, 1024)]]);

        /** @var UploadedFile $image */
        $image = $request->file('image');
        $path = $image->store(EmailAttachment::composeImagesDirectory((string) $user->current_workspace_id), ['disk' => EmailAttachment::disk(), 'visibility' => 'private']);

        return response()->json(['id' => $path, 'url' => $images->previewUrl($user, $path)], 201);
    }
}
