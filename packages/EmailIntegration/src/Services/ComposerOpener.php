<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Data\ComposerResult;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailParticipant;

/**
 * What the composer holds the moment it opens. Every way in answers null when the member has no mailbox to write from.
 */
final readonly class ComposerOpener
{
    public function __construct(
        private ComposerMailboxes $mailboxes,
        private ComposerRecipients $recipients,
        private ComposerSource $source,
        private ComposerFiles $files,
        private EmailTemplateRenderService $renderer,
    ) {}

    public function compose(User $user, ComposerDraft $start, ?string $draftId = null): ?ComposerResult
    {
        $mailbox = $this->mailboxes->first($user);

        if (! $mailbox instanceof ConnectedAccount) {
            return null;
        }

        $draft = $this->signed($start, $mailbox);
        $draft->prefilledTo = $draft->to;
        $saved = $draftId === null ? null : Email::query()->draftedBy($user)->whereKey($draftId)->first();

        return $saved instanceof Email ? $this->saved($user, $draft, $saved) : new ComposerResult($draft);
    }

    public function reply(User $user, string $emailId, string $mode): ?ComposerResult
    {
        $email = $this->source->find($user, $emailId);
        $mailbox = $this->mailboxes->first($user);

        if (! $email instanceof Email || ! $mailbox instanceof ConnectedAccount) {
            return null;
        }

        $mode = in_array($mode, ComposerDraft::REPLY_MODES, true) ? $mode : 'reply';
        $draft = $this->signed(new ComposerDraft(sourceEmailId: (string) $email->getKey(), replyMode: $mode), $mailbox);
        $draft->to = match ($mode) {
            'forward' => [],
            'reply_all' => $email->replyAllRecipients($mailbox->email_address),
            default => $email->replyRecipients(),
        };
        // A member who may only see that the email exists gets no subject from it.
        $draft->subject = ($mode === 'forward' ? 'Fwd: ' : 'Re: ').($user->can('viewSubject', $email) ? $email->subject : '');
        $draft->prefilledTo = $draft->to;
        $draft->prefilledSubject = $draft->subject;
        $notices = [];

        if ($mode === 'forward' && $user->can('viewBody', $email)) {
            [$draft->savedAttachments, $notices] = $this->files->forwarded($email);
        }

        return new ComposerResult($draft, $notices);
    }

    /**
     * The reply or forward the member left unfinished under this email.
     */
    public function resume(User $user, string $emailId): ?ComposerResult
    {
        $source = $this->source->find($user, $emailId);
        $mailbox = $this->mailboxes->all($user)->first();

        if (! $source instanceof Email || blank($source->rfc_message_id) || ! $mailbox instanceof ConnectedAccount) {
            return null;
        }

        $saved = Email::query()->draftedBy($user)->where('in_reply_to', $source->rfc_message_id)->latest('updated_at')->first();

        return $saved instanceof Email ? $this->saved($user, new ComposerDraft(accountId: (string) $mailbox->getKey()), $saved) : null;
    }

    private function signed(ComposerDraft $draft, ConnectedAccount $mailbox): ComposerDraft
    {
        $signature = $this->mailboxes->defaultSignature($mailbox);
        $draft->accountId = (string) $mailbox->getKey();
        $draft->signatureId = $signature?->getKey();
        $draft->bodyHtml = $this->renderer->applySignatureBlock('<p></p>', $signature);

        return $draft;
    }

    /**
     * A draft whose mailbox was disconnected keeps the mailbox the composer picked, because it can no longer be sent
     * from its own.
     */
    private function saved(User $user, ComposerDraft $draft, Email $saved): ComposerResult
    {
        $saved->loadMissing(['body', 'participants']);
        $mailbox = $this->mailboxes->find($user, (string) $saved->connected_account_id);

        $draft->draftId = (string) $saved->getKey();
        $draft->accountId = $mailbox instanceof ConnectedAccount ? (string) $mailbox->getKey() : $draft->accountId;
        $draft->subject = $saved->subject;
        $draft->bodyHtml = $saved->body?->body_html ?: '<p></p>';
        $draft->prefilledTo = [];
        $draft->prefilledSubject = null;
        $draft->to = $this->addresses($saved, EmailParticipantRole::TO);
        $draft->cc = $this->addresses($saved, EmailParticipantRole::CC);
        $draft->bcc = $this->addresses($saved, EmailParticipantRole::BCC);
        $draft->savedAttachments = $this->files->saved($saved);

        if ($saved->creation_source === EmailCreationSource::MASS_SEND) {
            $draft->isMassSend = true;
            $draft->massRecipients = $this->recipients->fromAddresses($user, $draft->to);
            $draft->to = $draft->cc = $draft->bcc = [];
        }

        $source = $this->source->ofSavedDraft($user, $saved);

        if ($source instanceof Email) {
            $draft->sourceEmailId = (string) $source->getKey();
            $draft->replyMode = match ($saved->creation_source) {
                EmailCreationSource::REPLY_ALL => 'reply_all',
                EmailCreationSource::FORWARD => 'forward',
                default => 'reply',
            };
        }

        return new ComposerResult($draft, $mailbox instanceof ConnectedAccount ? [] : [ComposerNotice::accountDisconnected()]);
    }

    /**
     * @return list<string>
     */
    private function addresses(Email $saved, EmailParticipantRole $role): array
    {
        return array_values($saved->participants->where('role', $role)->map(static fn (EmailParticipant $participant): string => (string) $participant->email_address)->all());
    }
}
