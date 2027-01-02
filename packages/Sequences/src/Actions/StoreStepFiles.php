<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use App\Support\Media\UploadAllowlist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Models\Sequence;

final readonly class StoreStepFiles
{
    // The folder of the workspace goes with the workspace. A published version and a copied step share the stored file.
    /**
     * @param  list<UploadedFile>  $files
     * @param  list<array{path: string, name: string, size: int}>  $kept  the files the step already has
     * @return list<array{path: string, name: string, size: int}>
     */
    public function execute(User $user, Sequence $sequence, array $files, array $kept = [], bool $images = false): array
    {
        abort_unless($user->can('update', $sequence), 403);
        $names = static fn (callable $wrong): string => implode(', ', array_map(static fn (UploadedFile $file): string => $file->getClientOriginalName(), array_filter($files, $wrong)));
        $allowed = static fn (UploadedFile $file): bool => UploadAllowlist::isAllowedEmailAttachment($file) && (! $images || UploadAllowlist::isImage((string) $file->getMimeType()));
        $total = array_sum(array_column($kept, 'size')) + array_sum(array_map(static fn (UploadedFile $file): int => (int) $file->getSize(), $files));
        $max = ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES;
        $most = ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES;

        $this->refuse(count($kept) + count($files) > Definition::MAX_ATTACHMENTS ? (string) Definition::MAX_ATTACHMENTS : '', 'sequences::mail.too_many');
        $this->refuse($names(static fn (UploadedFile $file): bool => (int) $file->getSize() === 0), 'filament/emails/composer.notifications.attachment_empty.body');
        $this->refuse($names(static fn (UploadedFile $file): bool => $total > $most || (int) $file->getSize() > $max), 'filament/emails/composer.notifications.attachment_too_large.body', [
            'max' => Number::fileSize($max), 'total' => Number::fileSize($most),
        ]);
        $this->refuse($names(static fn (UploadedFile $file): bool => ! $allowed($file)), $images ? 'sequences::mail.not_image' : 'filament/emails/composer.notifications.attachment_type_not_allowed.body');

        return array_map(static fn (UploadedFile $file): array => [
            'path' => (string) $file->store(EmailAttachment::composeImagesDirectory($sequence->workspace_id), EmailAttachment::disk()),
            'name' => mb_substr($file->getClientOriginalName(), -255), 'size' => (int) $file->getSize(),
        ], $files);
    }

    /** @param  array<string, string|false>  $replace */
    private function refuse(string $files, string $message, array $replace = []): void
    {
        throw_if($files !== '', ValidationException::withMessages(['uploads' => __($message, ['files' => $files, ...$replace])]));
    }
}
