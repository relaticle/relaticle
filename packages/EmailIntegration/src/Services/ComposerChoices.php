<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailTemplate;

/**
 * What picking another mailbox, signature or template does to the email being written.
 */
final readonly class ComposerChoices
{
    public function __construct(private ComposerMailboxes $mailboxes, private EmailTemplateRenderService $renderer) {}

    public function mailbox(User $user, ComposerDraft $draft, ?string $id): ComposerDraft
    {
        $mailbox = $this->mailboxes->find($user, $id);

        if ($id !== null && ! $mailbox instanceof ConnectedAccount) {
            $draft->accountId = null;

            return $draft;
        }

        $draft->accountId = $id;

        return $this->signature($user, $draft, $this->mailboxes->defaultSignature($mailbox)?->getKey());
    }

    public function signature(User $user, ComposerDraft $draft, ?string $id): ComposerDraft
    {
        $signature = $this->mailboxes->signature($this->mailboxes->find($user, $draft->accountId), $id);
        $draft->signatureId = $id;
        $draft->bodyHtml = $this->renderer->applySignatureBlock($draft->bodyHtml !== '' ? $draft->bodyHtml : '<p></p>', $signature);

        return $draft;
    }

    public function template(User $user, ComposerDraft $draft, string $id): ComposerDraft
    {
        $template = $this->templates($user)->whereKey($id)->first();

        if (! $template instanceof EmailTemplate) {
            return $draft;
        }

        $signature = $this->mailboxes->signature($this->mailboxes->find($user, $draft->accountId), $draft->signatureId);
        ['subject' => $draft->subject, 'body_html' => $draft->bodyHtml] = $this->renderer->renderWithSignature($template, null, $signature);

        return $draft;
    }

    /**
     * @return array<string, string>
     */
    public function templateNames(User $user): array
    {
        return $this->templates($user)->pluck('name', 'id')->all();
    }

    /**
     * @return Builder<EmailTemplate>
     */
    private function templates(User $user): Builder
    {
        return EmailTemplate::query()
            ->where('workspace_id', $user->current_workspace_id)
            ->where(fn (Builder $query): Builder => $query->where('is_shared', true)->orWhere('created_by', $user->getKey()));
    }
}
