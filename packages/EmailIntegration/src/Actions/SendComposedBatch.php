<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\People;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Exceptions\AttachmentsUnavailable;
use Relaticle\EmailIntegration\Exceptions\OutboxFull;
use Relaticle\EmailIntegration\Services\ComposerContent;
use Relaticle\EmailIntegration\Services\ComposerFiles;
use Relaticle\EmailIntegration\Services\MassSendRecipientResolver;

final readonly class SendComposedBatch
{
    public function __construct(
        private ComposerContent $content,
        private ComposerFiles $files,
        private MassSendRecipientResolver $recipients,
        private SendEmailBatchAction $send,
        private DeleteEmailDraftAction $deleteDraft,
    ) {}

    /**
     * Returns how many people the email goes to. Each gets their own copy, with the variables filled in for them.
     *
     * @param  array<int, UploadedFile>  $uploads
     *
     * @throws ValidationException|AttachmentsUnavailable|OutboxFull
     */
    public function execute(User $user, ComposerDraft $draft, array $uploads = []): int
    {
        $this->content->assertSendable($draft);

        $recipients = $this->recipientsOf($user, $draft);

        if ($recipients === []) {
            throw ValidationException::withMessages(['massRecipients' => __('filament/emails/composer.mass_send.no_recipients')]);
        }

        $files = $this->files->forSending($user, $draft, $uploads);

        try {
            $this->send->execute($user, $recipients, [
                'connected_account_id' => (string) $draft->accountId,
                'subject' => (string) $draft->subject,
                'body_html' => $draft->bodyHtml,
                ...$files->payload(),
            ]);
        } catch (OutboxFull $exception) {
            $this->files->delete($files);

            throw $exception;
        }

        if ($draft->draftId !== null) {
            $this->deleteDraft->executeIfExists($user, $draft->draftId);
        }

        return count($recipients);
    }

    /**
     * Names and addresses are read again, because the ones in the draft come from the browser.
     *
     * @return list<array{person: People, email: string}>
     */
    private function recipientsOf(User $user, ComposerDraft $draft): array
    {
        $order = array_flip(array_column($draft->massRecipients, 'personId'));
        $people = People::query()
            ->with('company')
            ->where('workspace_id', $user->current_workspace_id)
            ->whereKey(array_keys($order))
            ->get()
            ->sortBy(static fn (People $person): int => $order[(string) $person->getKey()])
            ->values();

        return $this->recipients->resolveFromPeople($people)->recipients;
    }
}
