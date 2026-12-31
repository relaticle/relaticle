<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Upload\StorePendingUpload;
use App\Attributes\ActiveWorkspace;
use App\Enums\UploadSource;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Media\UploadAllowlist;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;

final readonly class RecordImageController
{
    public function store(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, StorePendingUpload $upload): JsonResponse
    {
        Gate::authorize('create', $records->entity()->model());

        $images = array_filter(UploadAllowlist::mimeTypes(), UploadAllowlist::isImage(...));
        $request->validate(['image' => ['required', 'file', 'mimetypes:'.implode(',', $images), 'max:'.intdiv(UploadAllowlist::maxBytes(), 1024)]]);

        /** @var UploadedFile $image */
        $image = $request->file('image');
        $media = $upload->execute($user, $workspace, $image->getPathname(), $image->getClientOriginalName(), UploadSource::Panel);

        return response()->json(['id' => $media->uuid, 'url' => $media->getUrl()], 201);
    }
}
