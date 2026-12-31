<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Enums\EmailPriority;
use Relaticle\EmailIntegration\Exceptions\AttachmentsUnavailable;
use Relaticle\EmailIntegration\Exceptions\OutboxFull;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\ComposerContent;
use Relaticle\EmailIntegration\Services\ComposerFiles;
use Relaticle\EmailIntegration\Services\ComposerSource;
use Relaticle\EmailIntegration\Services\EmailTemplateRenderService;

final readonly class SendComposedEmail
{
    public function __construct(
        private ComposerContent $content,
        private ComposerFiles $files,
        private ComposerSource $source,
        private EmailTemplateRenderService $renderer,
        private SendEmailAction $send,
        private DeleteEmailDraftAction $deleteDraft,
    ) {}

    /**
     * @param  array<int, UploadedFile>  $uploads
     *
     * @throws ValidationException|AttachmentsUnavailable|OutboxFull
     */
    public function execute(User $user, ComposerDraft $draft, array $uploads = []): Email
    {
        $this->content->assertSendable($draft);

        $files = $this->files->forSending($user, $draft, $uploads);
        $about = $this->content->variablesRecord($user, $draft);
        $linked = $this->content->linkedRecord($user, $draft);

        try {
            $email = $this->send->execute($user, [
                'connected_account_id' => (string) $draft->accountId,
                'subject' => $this->renderer->renderPlainText((string) $draft->subject, $about),
                'body_html' => $this->withQuote($user, $draft, $this->renderer->renderForSending($draft->bodyHtml, $about)),
                'to' => $this->people($draft->to),
                'cc' => $this->people($draft->cc),
                'bcc' => $this->people($draft->bcc),
                'in_reply_to_email_id' => $draft->replyMode === 'forward' ? null : $draft->sourceEmailId,
                'creation_source' => $draft->creationSource(),
                'batch_id' => null,
                // The undo window belongs to this priority.
                'priority' => EmailPriority::PRIORITY,
                ...$files->payload(),
            ], $linked === null ? null : $linked::class, $linked?->getKey());
        } catch (OutboxFull $exception) {
            $this->files->delete($files);

            throw $exception;
        }

        // The email is queued by now, and a draft that is already gone must not look like a failed send.
        if ($draft->draftId !== null) {
            $this->deleteDraft->executeIfExists($user, $draft->draftId);
        }

        return $email;
    }

    /**
     * The original goes below the reply only now. The composer has it on screen already, and it can be large.
     */
    private function withQuote(User $user, ComposerDraft $draft, string $bodyHtml): string
    {
        $source = $this->source->readable($user, $draft);

        return $source instanceof Email ? $source->quotedBelow($bodyHtml, asForward: $draft->replyMode === 'forward') : $bodyHtml;
    }

    /**
     * @param  list<string>  $addresses
     * @return list<array{email: string, name: null}>
     */
    private function people(array $addresses): array
    {
        return array_map(static fn (string $address): array => ['email' => $address, 'name' => null], $addresses);
    }
}
