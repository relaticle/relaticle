<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Upload\StorePendingUpload;
use App\Enums\UploadSource;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use App\Support\Media\UploadAllowlist;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

final readonly class RecordImageController
{
    public function store(Request $request, #[CurrentUser] User $user, CompaniesTable $table, StorePendingUpload $upload): JsonResponse
    {
        $images = array_filter(UploadAllowlist::mimeTypes(), UploadAllowlist::isImage(...));
        $request->validate(['image' => ['required', 'file', 'mimetypes:'.implode(',', $images), 'max:'.intdiv(UploadAllowlist::maxBytes(), 1024)]]);

        /** @var UploadedFile $image */
        $image = $request->file('image');
        $media = $upload->execute($user, $table->workspace(), $image->getPathname(), $image->getClientOriginalName(), UploadSource::Panel);

        return response()->json(['id' => $media->uuid, 'url' => $media->getUrl()], 201);
    }
}
