<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use Illuminate\Support\Facades\Storage;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;

final readonly class AttachEmailFiles
{
    /**
     * Persist stored files on an outgoing email so the send job can attach their bytes.
     * The email owns the files from then on.
     *
     * @param  array<int, string>  $paths
     * @param  array<string, string>  $originalNames  storage path => original client filename
     * @param  array<string, array{is_inline?: bool, content_id?: ?string}>  $attributes
     */
    public function execute(Email $email, array $paths, array $originalNames, array $attributes): void
    {
        $disk = Storage::disk(EmailAttachment::disk());

        foreach ($paths as $path) {
            if (! $disk->exists($path)) {
                continue;
            }

            EmailAttachment::query()->create([
                'email_id' => $email->getKey(),
                'filename' => $originalNames[$path] ?? basename($path),
                'mime_type' => $disk->mimeType($path) ?: 'application/octet-stream',
                'size' => $disk->size($path),
                'storage_path' => $path,
                'is_inline' => $attributes[$path]['is_inline'] ?? false,
                'content_id' => $attributes[$path]['content_id'] ?? null,
            ]);
        }
    }
}
