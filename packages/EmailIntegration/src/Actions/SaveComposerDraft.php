<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Data\ComposerResult;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Services\ComposerContent;
use Relaticle\EmailIntegration\Services\ComposerFiles;
use Relaticle\EmailIntegration\Services\ComposerMailboxes;

final readonly class SaveComposerDraft
{
    public function __construct(
        private ComposerMailboxes $mailboxes,
        private ComposerContent $content,
        private ComposerFiles $files,
        private SaveEmailDraftAction $save,
    ) {}

    /**
     * Null when there is nothing to keep: nobody wrote anything, or the mailbox is not the member's own.
     *
     * @param  array<int, UploadedFile>  $uploads
     */
    public function execute(User $user, ComposerDraft $draft, array $uploads = []): ?ComposerResult
    {
        if ($this->content->isUntouched($draft, $uploads !== []) || ! $this->mailboxes->find($user, $draft->accountId) instanceof ConnectedAccount) {
            return null;
        }

        $files = $this->files->forSaving($user, $draft, $uploads);
        $saved = $this->save->execute($user, [
            'connected_account_id' => (string) $draft->accountId,
            'subject' => $draft->subject,
            'body_html' => $draft->bodyHtml,
            'to' => $draft->isMassSend ? $draft->massAddresses() : $draft->to,
            'cc' => $draft->isMassSend ? [] : $draft->cc,
            'bcc' => $draft->isMassSend ? [] : $draft->bcc,
            'source_email_id' => $draft->sourceEmailId,
            'creation_source' => $draft->creationSource(),
            ...$files->payload(),
            'unresolved_attachments' => array_map($this->unresolved(...), $files->unavailable),
        ], $draft->draftId);

        $draft->draftId = (string) $saved->getKey();
        $draft->savedAttachments = $this->files->saved($saved);

        return new ComposerResult($draft, $files->unavailable === [] ? [] : [ComposerNotice::filesLeftOut('attachment_unavailable', $files->unavailableNames())]);
    }

    /**
     * A file the mailbox did not hand over stays on the draft without its bytes, so sending can ask for it again.
     *
     * @return array{filename: string, mime_type: string, size: int, is_inline: bool, content_id: ?string, provider_attachment_id: ?string}
     */
    private function unresolved(EmailAttachment $attachment): array
    {
        return [
            'filename' => (string) $attachment->filename,
            'mime_type' => (string) ($attachment->mime_type ?: 'application/octet-stream'),
            'size' => (int) $attachment->size,
            'is_inline' => $attachment->is_inline,
            'content_id' => $attachment->content_id,
            'provider_attachment_id' => $attachment->provider_attachment_id,
        ];
    }
}
