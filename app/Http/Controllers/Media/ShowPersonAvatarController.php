<?php

declare(strict_types=1);

namespace App\Http\Controllers\Media;

use App\Enums\MediaCollection;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ShowPersonAvatarController
{
    public function __invoke(Request $request, string $people, string $media): StreamedResponse
    {
        // The policy checks the person's own workspace, so a member with another workspace open still sees it.
        $person = People::query()->withoutGlobalScope(WorkspaceScope::class)->withTrashed()->find($people);

        abort_unless($person instanceof People && $request->user()?->can('view', $person), 404);

        $avatar = $person->getFirstMedia(MediaCollection::Avatar->value);

        abort_unless($avatar instanceof Media && $avatar->uuid === $media && $avatar->hasGeneratedConversion(People::AVATAR_CONVERSION), 404);

        $disk = Storage::disk($avatar->conversions_disk ?? $avatar->disk);
        $path = $avatar->getPathRelativeToRoot(People::AVATAR_CONVERSION);

        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Cache-Control' => 'private, max-age=86400, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
        ]);
    }
}
