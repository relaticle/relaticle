<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Relaticle\EmailIntegration\Actions\SendComposedBatch;
use Relaticle\EmailIntegration\Actions\SendComposedEmail;
use Relaticle\EmailIntegration\Actions\UndoQueuedSend;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Data\ComposerNotice;
use Relaticle\EmailIntegration\Exceptions\AttachmentsUnavailable;
use Relaticle\EmailIntegration\Exceptions\OutboxFull;
use Relaticle\EmailIntegration\Http\Requests\ComposerRequest;
use Relaticle\EmailIntegration\Services\ComposerMailboxes;

final readonly class ComposerSendController
{
    public function __construct(private SendComposedEmail $send, private SendComposedBatch $sendBatch, private ComposerMailboxes $mailboxes) {}

    public function store(ComposerRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $draft = $request->draft();
        $uploads = $request->uploads($draft);

        abort_unless($this->mailboxes->find($user, $draft->accountId)?->isSendable() ?? false, 403);

        try {
            return response()->json(['isSent' => true, ...$draft->isMassSend ? $this->toEveryone($user, $draft, $uploads) : $this->toOne($user, $draft, $uploads)]);
        } catch (OutboxFull|AttachmentsUnavailable $exception) {
            return response()->json(['isSent' => false, 'notice' => ComposerNotice::notSent($exception)]);
        }
    }

    public function destroy(#[RouteParameter('email')] string $email, #[CurrentUser] User $user, UndoQueuedSend $undo): JsonResponse
    {
        return response()->json($undo->execute($user, $email));
    }

    /**
     * @param  list<UploadedFile>  $uploads
     * @return array{notice: ComposerNotice, emailId: string, undoSeconds: ?int}
     */
    private function toOne(User $user, ComposerDraft $draft, array $uploads): array
    {
        $email = $this->send->execute($user, $draft, $uploads);

        return [
            'notice' => ComposerNotice::queued(),
            'emailId' => (string) $email->getKey(),
            'undoSeconds' => $email->scheduled_for?->isFuture() ? config()->integer('email-integration.outbox.undo_send_window_seconds') : null,
        ];
    }

    /**
     * @param  list<UploadedFile>  $uploads
     * @return array{notice: ComposerNotice}
     */
    private function toEveryone(User $user, ComposerDraft $draft, array $uploads): array
    {
        return ['notice' => ComposerNotice::massQueued($this->sendBatch->execute($user, $draft, $uploads))];
    }
}
