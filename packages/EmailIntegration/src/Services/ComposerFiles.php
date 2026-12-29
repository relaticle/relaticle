<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use App\Support\Media\UploadAllowlist;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Data\ComposerAttachments;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Exceptions\AttachmentsUnavailable;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;

/**
 * @phpstan-import-type SavedFile from ComposerDraft
 */
final readonly class ComposerFiles
{
    public function __construct(private ForwardAttachmentCopyService $copies, private ComposerSource $source) {}

    /**
     * @template TFile of UploadedFile
     *
     * @param  array<int, TFile>  $files
     * @return array{0: list<TFile>, 1: list<ComposerNotice>}
     */
    public function accept(array $files, int $savedBytes): array
    {
        $kept = [];
        $refused = [];
        $total = $savedBytes;

        foreach ($files as $file) {
            $size = (int) $file->getSize();
            $reason = match (true) {
                $size > ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES, $total + $size > ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES => 'attachment_too_large',
                $size === 0 => 'attachment_empty',
                ! UploadAllowlist::isAllowedEmailAttachment($file) => 'attachment_type_not_allowed',
                default => null,
            };

            if ($reason !== null) {
                $refused[$reason][] = $file->getClientOriginalName();

                continue;
            }

            $total += $size;
            $kept[] = $file;
        }

        return [$kept, array_map(ComposerNotice::filesLeftOut(...), array_keys($refused), array_values($refused))];
    }

    /**
     * The files a forward starts with. Images inside the message are not listed, because they belong to its text.
     *
     * @return array{0: list<SavedFile>, 1: list<ComposerNotice>}
     */
    public function forwarded(Email $source): array
    {
        [$kept, $tooLarge] = $this->copies->forwardableNonInlineAttachments($source);

        return [$this->rows($kept), $tooLarge === [] ? [] : [ComposerNotice::filesLeftOut('attachment_too_large', $tooLarge)]];
    }

    /**
     * @return list<SavedFile>
     */
    public function saved(Email $draft): array
    {
        return $this->rows($draft->attachments()->where('is_inline', false)->get());
    }

    /**
     * The draft and the queued email never share a file, because the draft is deleted right after the send.
     *
     * @param  array<int, UploadedFile>  $uploads
     *
     * @throws AttachmentsUnavailable
     */
    public function forSending(User $user, ComposerDraft $draft, array $uploads): ComposerAttachments
    {
        $copied = $this->ofDraft($user, $draft)
            ->plus($this->ofSource($user, $draft))
            ->plus($draft->draftId === null ? $this->imagesOfSource($user, $draft) : $this->imagesOfDraft($user, $draft));

        if ($copied->unavailable !== []) {
            $this->delete($copied);

            throw AttachmentsUnavailable::named($copied->unavailableNames());
        }

        return $this->stored($uploads)->plus($copied);
    }

    /**
     * @param  array<int, UploadedFile>  $uploads
     */
    public function forSaving(User $user, ComposerDraft $draft, array $uploads): ComposerAttachments
    {
        $stored = $this->stored($uploads)->plus($this->ofSource($user, $draft));

        return $draft->draftId === null ? $stored->plus($this->imagesOfSource($user, $draft)) : $stored;
    }

    public function delete(ComposerAttachments $files): void
    {
        $this->copies->deleteCopiedFiles($files->paths);
    }

    /**
     * @param  array<int, UploadedFile>  $uploads
     */
    private function stored(array $uploads): ComposerAttachments
    {
        foreach ($uploads as $file) {
            if (! UploadAllowlist::isAllowedEmailAttachment($file)) {
                throw ValidationException::withMessages([
                    'attachments' => __('filament/emails/composer.notifications.attachment_type_not_allowed.body', ['files' => $file->getClientOriginalName()]),
                ]);
            }
        }

        $names = [];

        foreach ($uploads as $file) {
            $names[(string) $file->store('email-attachments', EmailAttachment::disk())] = $file->getClientOriginalName();
        }

        return new ComposerAttachments(array_keys($names), $names);
    }

    /**
     * A lost upload is left out. A file the mailbox still has, or never gave, stops the send as a direct forward does.
     */
    private function ofDraft(User $user, ComposerDraft $draft): ComposerAttachments
    {
        if ($draft->savedAttachments === []) {
            return new ComposerAttachments;
        }

        $files = $this->copy($user, $this->draftFiles($user, $draft)->where('is_inline', false)->whereKey($draft->savedFileIds())->get());

        return new ComposerAttachments($files->paths, $files->names, $files->attributes, array_values(array_filter(
            $files->unavailable,
            static fn (EmailAttachment $attachment): bool => $attachment->storage_path === null || filled($attachment->provider_attachment_id),
        )));
    }

    private function imagesOfDraft(User $user, ComposerDraft $draft): ComposerAttachments
    {
        return $this->copy($user, $this->draftFiles($user, $draft)->where('is_inline', true)->get(), isInline: true);
    }

    /**
     * Once the forward is saved its files carry the ids of the draft, so this finds none of them.
     */
    private function ofSource(User $user, ComposerDraft $draft): ComposerAttachments
    {
        $source = $draft->replyMode === 'forward' && $draft->savedAttachments !== [] ? $this->source->readable($user, $draft) : null;

        return $source instanceof Email ? new ComposerAttachments(...$this->copies->copyNonInlineByIds($user, $source, $draft->savedFileIds())) : new ComposerAttachments;
    }

    private function imagesOfSource(User $user, ComposerDraft $draft): ComposerAttachments
    {
        $source = $draft->replyMode === 'forward' ? $this->source->readable($user, $draft) : null;

        return $source instanceof Email ? new ComposerAttachments(...$this->copies->copyInlineFromSource($user, $source)) : new ComposerAttachments;
    }

    /**
     * @param  iterable<int, EmailAttachment>  $attachments
     */
    private function copy(User $user, iterable $attachments, bool $isInline = false): ComposerAttachments
    {
        return new ComposerAttachments(...$this->copies->copyRecords($user, $attachments, $isInline));
    }

    /**
     * @return Builder<EmailAttachment>
     */
    private function draftFiles(User $user, ComposerDraft $draft): Builder
    {
        return EmailAttachment::query()
            ->with('email.connectedAccount')
            ->where('email_id', $draft->draftId)
            ->whereHas('email', fn (Builder $query): Builder => $query->draftedBy($user));
    }

    /**
     * @param  iterable<int, EmailAttachment>  $attachments
     * @return list<SavedFile>
     */
    private function rows(iterable $attachments): array
    {
        $rows = [];

        foreach ($attachments as $attachment) {
            $rows[] = ['id' => (string) $attachment->getKey(), 'filename' => (string) $attachment->filename, 'size' => (int) $attachment->size];
        }

        return $rows;
    }
}
