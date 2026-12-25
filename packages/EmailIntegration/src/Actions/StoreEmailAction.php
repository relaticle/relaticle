<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Events\EmailSent;
use Relaticle\EmailIntegration\Events\EmailStored;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Models\EmailLabel;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailRead;
use Relaticle\EmailIntegration\Models\EmailThread;
use Relaticle\EmailIntegration\Services\EmailClassifier;
use Relaticle\EmailIntegration\Services\MailboxSyncTracker;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

final readonly class StoreEmailAction
{
    /**
     * Persist a pre-fetched message to the database.
     * The caller is responsible for deduplication and CRM linking (via LinkEmailJob).
     *
     * @throws Throwable
     */
    public function execute(ConnectedAccount $connectedAccount, FetchedEmailData $data): Email
    {
        return resolve(CurrentWorkspace::class)->within(
            $connectedAccount->workspace_id,
            fn (): Email => $this->storeForAccount($connectedAccount, $data),
        );
    }

    /**
     * @throws Throwable
     */
    private function storeForAccount(ConnectedAccount $connectedAccount, FetchedEmailData $data): Email
    {
        $adopted = $this->adoptSentEmail($connectedAccount, $data);

        if ($adopted instanceof Email) {
            $this->bumpInitialImportProgress($connectedAccount);

            return $adopted;
        }

        $storedInlinePaths = [];

        try {
            $email = DB::transaction(function () use ($connectedAccount, $data, &$storedInlinePaths): Email {
                $email = $connectedAccount->emails()->chaperone()->create([
                    'workspace_id' => $connectedAccount->workspace_id,
                    'user_id' => $connectedAccount->user_id,
                    'rfc_message_id' => $data->rfcMessageId,
                    'provider_message_id' => $data->providerMessageId,
                    'thread_id' => $data->threadId,
                    'in_reply_to' => $data->inReplyTo,
                    'subject' => $data->subject,
                    'snippet' => $data->snippet,
                    'sent_at' => $data->sentAt,
                    'direction' => $data->direction,
                    'folder' => $data->folder,
                    'has_attachments' => $data->hasAttachments,
                ]);

                // Read state is per-viewer; the provider's "already read" flag reflects
                // the owner's mailbox, so seed only the owner's read row.
                if ($data->isRead) {
                    EmailRead::query()->create([
                        'email_id' => $email->getKey(),
                        'user_id' => $connectedAccount->user_id,
                        'read_at' => $data->sentAt,
                    ]);
                }

                $email->body()->create([
                    'body_text' => $data->bodyText,
                    'body_html' => $data->bodyHtml,
                ]);

                foreach ($data->participants as $participant) {
                    EmailParticipant::query()->create([
                        'email_id' => $email->getKey(),
                        'email_address' => $participant['email_address'],
                        'name' => $participant['name'] ?? null,
                        'role' => $participant['role'],
                    ]);
                }

                foreach ($data->attachments as $attachment) {
                    EmailAttachment::query()->create([
                        'email_id' => $email->getKey(),
                        'filename' => $this->persistableAttachmentFilename($attachment),
                        'mime_type' => filled($attachment['mime_type'] ?? null) ? $attachment['mime_type'] : 'application/octet-stream',
                        'size' => $attachment['size'],
                        'content_id' => $attachment['content_id'],
                        'is_inline' => $attachment['is_inline'] ?? false,
                        'provider_attachment_id' => $attachment['attachment_id'],
                        'storage_path' => $this->storeInlineData($email, $attachment, $storedInlinePaths),
                    ]);
                }

                // "Internal" means every participant is a member of this workspace.
                // Membership lives in the workspace_user pivot (plus the owner), NOT in
                // users.current_workspace_id, which only reflects a user's *active* workspace and
                // would misclassify members whose active workspace is elsewhere.
                $workspace = Workspace::query()->find($connectedAccount->workspace_id);

                $workspaceUserEmails = ($workspace?->allUsers() ?? collect())
                    ->pluck('email')
                    ->map(fn (string $e): string => strtolower($e));

                $participantAddresses = $email->participants()
                    ->pluck('email_address')
                    ->map(fn (string $e): string => strtolower($e));

                $isInternal = $participantAddresses->isNotEmpty() && $participantAddresses->every(
                    fn (string $address): bool => $workspaceUserEmails->contains($address)
                );

                $email->updateQuietly(['is_internal' => $isInternal]);

                // Deterministic, rule-based categorisation using cheap string heuristics,
                // no LLM call. Runs inline now that participants/attachments/internal
                // state are all known.
                EmailLabel::query()->create([
                    'email_id' => $email->getKey(),
                    'label' => resolve(EmailClassifier::class)->classify($data, $isInternal)->value,
                    'source' => 'system',
                    'created_at' => now(),
                ]);

                resolve(SyncEmailThreadAction::class)->execute($connectedAccount, $email->thread_id);

                resolve(LinkEmailAction::class)->execute($email);

                return tap($email, static fn (Email $email): mixed => event(new EmailStored($email, $data)));
            });

            $this->bumpInitialImportProgress($connectedAccount);

            return $email;
        } catch (Throwable $exception) {
            Storage::disk(EmailAttachment::disk())->delete($storedInlinePaths);

            // Gmail keeps a separate message for each delivery of one Message-ID, such as a
            // newsletter that arrived twice. The mailbox keeps the first copy.
            if ($exception instanceof UniqueConstraintViolationException) {
                return $this->storedCopy($connectedAccount, $data) ?? throw $exception;
            }

            throw $exception;
        }
    }

    private function storedCopy(ConnectedAccount $connectedAccount, FetchedEmailData $data): ?Email
    {
        return Email::query()
            ->where('connected_account_id', $connectedAccount->getKey())
            ->where(function (Builder $query) use ($data): void {
                $query->where('provider_message_id', $data->providerMessageId);

                if ($data->rfcMessageId !== null) {
                    $query->orWhere('rfc_message_id', $data->rfcMessageId);
                }
            })
            ->first();
    }

    /**
     * Providers often omit a filename on CID inline images. The column is not
     * nullable, so invent a stable name from the part's mime type.
     *
     * @param  array{filename: string|null, mime_type: string|null, size: int, content_id: string|null, attachment_id: string|null, inline_data: string|null, is_inline?: bool}  $attachment
     */
    private function persistableAttachmentFilename(array $attachment): string
    {
        if (filled($attachment['filename'])) {
            return (string) $attachment['filename'];
        }

        $stem = ($attachment['is_inline'] ?? false) ? 'inline' : 'attachment';

        return "{$stem}.{$this->extensionFromMimeType($attachment['mime_type'])}";
    }

    private function extensionFromMimeType(?string $mimeType): string
    {
        if (blank($mimeType)) {
            return 'bin';
        }

        $extensions = MimeTypes::getDefault()->getExtensions($mimeType);

        return $extensions[0] ?? 'bin';
    }

    /**
     * Persist Gmail-inlined bytes. Small parts (<25 KB) arrive as body data with
     * no attachment ID, including ordinary files, so downloads 404 unless we store them.
     *
     * @param  array{filename: string|null, mime_type: string|null, size: int, content_id: string|null, attachment_id: string|null, inline_data: string|null, is_inline?: bool}  $attachment
     * @param  list<string>  $storedInlinePaths
     */
    private function storeInlineData(Email $email, array $attachment, array &$storedInlinePaths): ?string
    {
        if (blank($attachment['inline_data'])) {
            return null;
        }

        $binary = base64_decode(strtr((string) $attachment['inline_data'], '-_', '+/'), true);

        if ($binary === false) {
            return null;
        }

        $path = "email-inline-attachments/{$email->getKey()}/".Str::ulid();

        Storage::disk(EmailAttachment::disk())->put($path, $binary);
        $storedInlinePaths[] = $path;

        return $path;
    }

    /**
     * Graph /me/sendMail returns no id, so a successful send stores ms-pending-*
     * placeholders. A worker that stopped after the provider took the email stores
     * no id at all. Import must attach the provider's ids to that row.
     */
    private function adoptSentEmail(ConnectedAccount $connectedAccount, FetchedEmailData $data): ?Email
    {
        $messageIds = array_values(array_unique(array_filter(
            [$data->reconciliationMessageId, $data->rfcMessageId],
            fn (?string $id): bool => is_string($id) && $id !== '',
        )));

        if ($messageIds === []) {
            return null;
        }

        return DB::transaction(function () use ($connectedAccount, $data, $messageIds): ?Email {
            $pending = Email::query()
                ->where('connected_account_id', $connectedAccount->getKey())
                ->whereIn('rfc_message_id', $messageIds)
                ->get()
                ->first(fn (Email $email): bool => $email->provider_message_id === null
                    ? $data->direction === EmailDirection::OUTBOUND
                    : str_starts_with($email->provider_message_id, MicrosoftGraphMailService::PENDING_MESSAGE_ID_PREFIX));

            if (! $pending instanceof Email) {
                return null;
            }

            $previousThreadId = $pending->thread_id;
            $threadId = $data->threadId !== '' ? $data->threadId : $pending->thread_id;

            resolve(LinkedMail::class)->changing((string) $pending->getKey(), EmailStatus::SENT, fn (): bool => $pending->update([
                'provider_message_id' => $data->providerMessageId,
                'thread_id' => $threadId,
                'rfc_message_id' => $data->rfcMessageId ?? $pending->rfc_message_id,
                'status' => EmailStatus::SENT,
                'sent_at' => $pending->sent_at ?? $data->sentAt,
                'last_error' => null,
                'folder' => $data->folder ?? $pending->folder,
            ]));

            if (is_string($threadId) && $threadId !== '') {
                resolve(SyncEmailThreadAction::class)->execute($connectedAccount, $threadId);
            }

            $this->forgetPendingThread($connectedAccount, $previousThreadId, $threadId);
            resolve(LinkEmailAction::class)->execute($pending->refresh());
            resolve(SyncEmailBatchCountersAction::class)->execute($pending->batch_id);

            // Its conversation has a name only now, so whoever waited for that looks at the email again.
            return tap($pending->refresh(), static fn (Email $email): mixed => event(new EmailSent($email)));
        });
    }

    private function forgetPendingThread(ConnectedAccount $connectedAccount, ?string $previousThreadId, ?string $canonicalThreadId): void
    {
        if (! is_string($previousThreadId) || $previousThreadId === $canonicalThreadId) {
            return;
        }

        if (! str_starts_with($previousThreadId, MicrosoftGraphMailService::PENDING_THREAD_ID_PREFIX)) {
            return;
        }

        $stillUsed = Email::query()
            ->where('connected_account_id', $connectedAccount->getKey())
            ->where('thread_id', $previousThreadId)
            ->exists();

        if ($stillUsed) {
            return;
        }

        EmailThread::query()
            ->where('connected_account_id', $connectedAccount->getKey())
            ->where('thread_id', $previousThreadId)
            ->delete();
    }

    private function bumpInitialImportProgress(ConnectedAccount $connectedAccount): void
    {
        if ($connectedAccount->sync_cursor === null) {
            ConnectedAccount::query()
                ->whereKey($connectedAccount->getKey())
                ->whereNull('sync_cursor')
                ->increment('initial_sync_imported');
        }

        if (MailboxSyncTracker::isEmailSyncing($connectedAccount)) {
            MailboxSyncTracker::bumpEmailProcessed($connectedAccount);
        }
    }
}
