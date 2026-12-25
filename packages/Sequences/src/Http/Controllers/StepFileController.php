<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Storage;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Support\ComposerInlineImage;
use Relaticle\Sequences\Queries\StepFilesQuery;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class StepFileController
{
    public function __construct(private StepFilesQuery $files, private ComposerInlineImage $images) {}

    public function __invoke(#[CurrentUser] User $user, string $holder, string $id, string $file): StreamedResponse
    {
        $disk = Storage::disk(EmailAttachment::disk());
        $found = $this->files->find($user, $holder, $id, $file);
        $path = $found === null ? null : $this->images->authorizedPath($user, $found['path']);
        abort_unless($path !== null && $disk->exists($path), 404);

        return $disk->download($path, str_replace(['/', '\\', '%'], '-', $found['name']), [
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox", 'Cache-Control' => 'private, no-store',
        ]);
    }
}
