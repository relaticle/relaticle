<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Support\PlainText;
use Carbon\CarbonInterface;
use Google\Service\Exception as GoogleServiceException;
use Google\Service\Gmail;
use Google\Service\Gmail\Message;
use Google\Service\Gmail\MessagePart;
use Google\Service\Gmail\MessagePartHeader;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailBackfillPage;
use Relaticle\EmailIntegration\Data\MailDeltaResult;
use Relaticle\EmailIntegration\Enums\EmailCategory;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\MailboxImportPass;
use Relaticle\EmailIntegration\Exceptions\MailHistoryExpired;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Support\EmailAddressHeaderParser;
use Relaticle\EmailIntegration\Support\PublicSuffixList;
use Symfony\Component\Mime\Encoder\QpContentEncoder;

final readonly class GmailService implements MailServiceInterface
{
    /** Gmail replaces the Message-ID we stamp and keeps every other header, so this one names the email. */
    private const string RECONCILIATION_HEADER = 'X-Relaticle-Message-ID';

    /** @var list<string> */
    private const array BULK_CATEGORIES = ['promotions', 'social', 'forums', 'updates'];

    public function __construct(private ConnectedAccount $account, private Gmail $gmail) {}

    /**
     * Fetch messages newer than the given cursor (incremental sync).
     * Returns new message IDs and IDs of messages where UNREAD was removed (marked as read).
     *
     * @throws MailHistoryExpired when Gmail invalidates startHistoryId (HTTP 404)
     */
    public function fetchDelta(string $cursor): MailDeltaResult
    {
        /** @var array<int, string> $messageIds */
        $messageIds = [];
        // id => isRead, last-write-wins. UNREAD can be added and removed on the
        // same message across history records in one sync; keying by id keeps
        // the LATEST state so a message never lands in both lists (which the
        // sync job would then apply unread-last, overriding the final state).
        /** @var array<string, bool> $readState */
        $readState = [];

        $newCursor = $cursor;
        $pageToken = null;

        // The History API paginates: a single page may not contain all changes since
        // the cursor. Follow getNextPageToken() until exhausted, otherwise multi-page
        // history is dropped and newCursor jumps ahead of unfetched messages (data loss).
        do {
            $params = [
                'startHistoryId' => $cursor,
                'historyTypes' => ['messageAdded', 'labelRemoved', 'labelAdded'],
            ];

            if ($pageToken !== null) {
                $params['pageToken'] = $pageToken;
            }

            try {
                $history = $this->gmail->users_history->listUsersHistory('me', $params);
            } catch (GoogleServiceException $exception) {
                if ($exception->getCode() === 404) {
                    throw MailHistoryExpired::forAccount((string) $this->account->getKey());
                }

                throw $exception;
            }

            foreach ($history->getHistory() ?? [] as $item) {
                foreach ($item->getMessagesAdded() ?? [] as $added) {
                    $id = $added->getMessage()->getId();
                    if (! in_array($id, $messageIds, strict: true)) {
                        $messageIds[] = $id;
                    }
                }

                // Track messages where the UNREAD label was removed (user read the email)
                foreach ($item->getLabelsRemoved() ?? [] as $change) {
                    if (in_array('UNREAD', $change->getLabelIds() ?? [], strict: true)) {
                        $readState[$change->getMessage()->getId()] = true;
                    }
                }

                // Track messages where the UNREAD label was re-added (marked unread again)
                foreach ($item->getLabelsAdded() ?? [] as $change) {
                    if (in_array('UNREAD', $change->getLabelIds() ?? [], strict: true)) {
                        $readState[$change->getMessage()->getId()] = false;
                    }
                }
            }

            // historyId is the same on every page (= head of history at request time);
            // keep the latest non-null so the cursor advances only past fully-paged history.
            $newCursor = (string) ($history->getHistoryId() ?? $newCursor);

            $pageToken = $history->getNextPageToken();
        } while ($pageToken !== null && $pageToken !== '');

        /** @var array<int, string> $readMessageIds */
        $readMessageIds = [];
        /** @var array<int, string> $unreadMessageIds */
        $unreadMessageIds = [];

        foreach ($readState as $id => $isRead) {
            if ($isRead) {
                $readMessageIds[] = (string) $id;
            } else {
                $unreadMessageIds[] = (string) $id;
            }
        }

        return new MailDeltaResult(
            messageIds: collect($messageIds),
            readMessageIds: collect($readMessageIds),
            newCursor: $newCursor,
            unreadMessageIds: collect($unreadMessageIds),
        );
    }

    /**
     * Fetch full message details by provider message ID and return a typed DTO.
     */
    public function fetchMessage(string $messageId): FetchedEmailData
    {
        $message = $this->gmail->users_messages->get('me', $messageId, ['format' => 'full']);
        $headers = $this->indexHeaders($message->getPayload());

        $payload = $message->getPayload();

        $labelIds = $message->getLabelIds() ?? [];
        $bodyText = $this->extractBody($payload, 'text/plain');
        $bodyHtml = $this->extractBody($payload, 'text/html');
        $referencedContentIds = $this->extractReferencedContentIds(($bodyHtml ?? '').' '.($bodyText ?? ''));
        $attachments = $this->extractAttachments($payload, $referencedContentIds);
        $participants = $this->extractParticipants($headers);
        $status = $this->deliveryStatus($payload);

        return new FetchedEmailData(
            providerMessageId: $message->getId(),
            rfcMessageId: $headers->get('message-id')?->getValue(),
            threadId: $message->getThreadId(),
            inReplyTo: $headers->get('in-reply-to')?->getValue(),
            subject: $headers->get('subject')?->getValue(),
            snippet: mb_substr(PlainText::fromHtml((string) $message->getSnippet()), 0, 255),
            sentAt: now()->setTimestamp((int) ($message->getInternalDate() / 1000)),
            direction: in_array('SENT', $labelIds) ? EmailDirection::OUTBOUND : EmailDirection::INBOUND,
            folder: $this->resolveFolder($labelIds),
            hasAttachments: collect($attachments)->contains(fn (array $attachment): bool => ! $attachment['is_inline']),
            isRead: ! in_array('UNREAD', $labelIds),
            bodyText: $bodyText,
            bodyHtml: $bodyHtml,
            participants: $participants,
            attachments: $attachments,
            providerCategory: in_array('CATEGORY_PERSONAL', $labelIds, true) ? EmailCategory::Personal : null,
            reconciliationMessageId: $headers->get(strtolower(self::RECONCILIATION_HEADER))?->getValue(),
            isBulkMail: $this->isBulkCategory($labelIds) && ! $this->isRelayedForAnotherSender($participants, $headers),
            automatic: FetchedEmailData::automaticFrom(
                $headers->map(fn (MessagePartHeader $header): string => (string) $header->getValue())->all(),
                collect($participants)->firstWhere('role', EmailParticipantRole::FROM->value)['email_address'] ?? '',
            ),
            report: $status === null ? null : DeliveryReport::fromStatus($status),
        );
    }

    /**
     * Fetch one page of message IDs for the initial backfill.
     */
    public function initialBackfill(?int $daysBack = null, ?string $pageToken = null): MailBackfillPage
    {
        $cursor = null;

        if ($pageToken === null) {
            // Capture the cursor before listing so mail that arrives mid-backfill is not missed.
            $profile = $this->gmail->users->getProfile('me');
            $cursor = (string) $profile->getHistoryId();
        }

        $params = [
            'maxResults' => 500,
            // Gmail's messages.list includes drafts unless we exclude them.
            // Drafts have no SENT label, so the store job would treat them as
            // inbound and share unsent mail with the workspace.
            // Contact forms land in Updates and Gmail cannot search Reply-To, so recent
            // Updates mail is listed too and StoreEmailJob drops what is not a form.
            'q' => implode(' ', [
                '-in:drafts',
                ...array_map(fn (string $category): string => "-category:{$category}", array_diff(self::BULK_CATEGORIES, ['updates'])),
                '{-category:updates after:'.now()->subDays(MailboxImportPass::RECENT_DAYS)->timestamp.'}',
            ]),
        ];

        if ($daysBack !== null && $daysBack > 0) {
            $params['q'] .= ' after:'.now()->subDays($daysBack)->timestamp;
        }

        if ($pageToken !== null && $pageToken !== '') {
            $params['pageToken'] = $pageToken;
        }

        $response = $this->gmail->users_messages->listUsersMessages('me', $params);
        $nextPageToken = $response->getNextPageToken();

        $estimate = $pageToken === null ? $response->getResultSizeEstimate() : null;

        return new MailBackfillPage(
            messageIds: $this->pluckMessageIds($response->getMessages())->unique()->values(),
            nextPageToken: ($nextPageToken !== null && $nextPageToken !== '') ? $nextPageToken : null,
            cursor: $cursor,
            estimatedTotal: is_numeric($estimate) ? (int) $estimate : null,
        );
    }

    /**
     * Send a new email or reply to an existing thread.
     * Pass `in_reply_to` to send as a reply. Pass `thread_id` only when it
     * belongs to this mailbox; Gmail rejects a thread id from another account.
     *
     * @param array{
     *     subject: string,
     *     body_html: string,
     *     to: array<int, array{email: string, name: ?string}>,
     *     cc?: array<int, array{email: string, name: ?string}>,
     *     bcc?: array<int, array{email: string, name: ?string}>,
     *     from_name?: string,
     *     in_reply_to?: string,
     *     thread_id?: string,
     *     rfc_message_id?: string,
     *     unsubscribe_url?: string,
     *     attachments?: array<int, array{filename: string, mime_type: string, content: string, is_inline?: bool, content_id?: ?string}>,
     * } $data
     * @return array{provider_message_id: string, thread_id: string, rfc_message_id: string}
     */
    public function sendMessage(array $data): array
    {
        $raw = $this->buildMimeMessage($data, $data['in_reply_to'] ?? null);

        $message = new Message;
        $message->setRaw(rtrim(strtr(base64_encode($raw), '+/', '-_'), '='));

        $threadId = $data['thread_id'] ?? null;

        if (is_string($threadId) && $threadId !== '') {
            $message->setThreadId($threadId);
        }

        $sent = $this->gmail->users_messages->send('me', $message);

        return [
            'provider_message_id' => $sent->getId(),
            'thread_id' => $sent->getThreadId(),
            // An answer must name the Message-ID the recipient got. The email has left by now, so a failed read never fails the send.
            'rfc_message_id' => rescue(fn (): ?string => $this->identityHeaders($sent->getId())->get('message-id')?->getValue())
                ?? $data['rfc_message_id'] ?? '<'.$sent->getId().'@mail.gmail.com>',
        ];
    }

    public function findSentMessage(string $rfcMessageId, string $recipient, CarbonInterface $since): ?array
    {
        $sent = $this->gmail->users_messages->listUsersMessages('me', [
            'labelIds' => ['SENT'],
            'q' => 'to:"'.str_replace('"', '', $recipient).'" after:'.$since->subMinute()->getTimestamp(),
            'maxResults' => 100,
        ])->getMessages() ?? [];

        foreach ($sent as $message) {
            $headers = $this->identityHeaders($message->getId());

            if ($headers->get(strtolower(self::RECONCILIATION_HEADER))?->getValue() === $rfcMessageId) {
                return [
                    'provider_message_id' => $message->getId(),
                    'thread_id' => $message->getThreadId(),
                    'rfc_message_id' => $headers->get('message-id')?->getValue() ?? $rfcMessageId,
                ];
            }
        }

        return null;
    }

    /**
     * @return Collection<string, MessagePartHeader>
     */
    private function identityHeaders(string $messageId): Collection
    {
        return $this->indexHeaders($this->gmail->users_messages->get('me', $messageId, [
            'format' => 'metadata',
            'metadataHeaders' => ['Message-ID', self::RECONCILIATION_HEADER],
        ])->getPayload());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function conversationHeaders(array $data, ?string $inReplyTo): array
    {
        $headers = [];

        if (isset($data['rfc_message_id'])) {
            $headers[] = 'Message-ID: '.$data['rfc_message_id'];
            $headers[] = self::RECONCILIATION_HEADER.': '.$data['rfc_message_id'];
        }

        if ($inReplyTo !== null) {
            $headers[] = 'In-Reply-To: '.$inReplyTo;
            $headers[] = 'References: '.$inReplyTo;
        }

        if (isset($data['unsubscribe_url'])) {
            $headers[] = "List-Unsubscribe: <{$data['unsubscribe_url']}>";
            $headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }

        return $headers;
    }

    /**
     * Build a raw RFC 2822 MIME message string.
     *
     * @param  array<string, mixed>  $data
     */
    private function buildMimeMessage(array $data, ?string $inReplyTo): string
    {
        $fromAddress = $this->account->email_address;
        $fromName = $data['from_name'] ?? $this->account->display_name ?? $fromAddress;

        $headers = [];
        $headers[] = 'From: '.$this->formatAddress($fromName, $fromAddress);
        $headers[] = 'To: '.implode(', ', array_map(
            fn (array $recipient): string => $this->formatAddress($recipient['name'] ?? '', $recipient['email']),
            $data['to'] ?? []
        ));

        if (filled($data['cc'] ?? null)) {
            $headers[] = 'Cc: '.implode(', ', array_map(
                fn (array $recipient): string => $this->formatAddress($recipient['name'] ?? '', $recipient['email']),
                $data['cc']
            ));
        }

        if (filled($data['bcc'] ?? null)) {
            $headers[] = 'Bcc: '.implode(', ', array_map(
                fn (array $recipient): string => $this->formatAddress($recipient['name'] ?? '', $recipient['email']),
                $data['bcc']
            ));
        }

        $attachments = $data['attachments'] ?? [];
        $inlineAttachments = [];
        $fileAttachments = [];

        foreach ($attachments as $attachment) {
            if (($attachment['is_inline'] ?? false) === true && filled($attachment['content_id'] ?? null)) {
                $inlineAttachments[] = $attachment;
            } else {
                $fileAttachments[] = $attachment;
            }
        }

        $headers[] = 'Subject: =?UTF-8?B?'.base64_encode((string) $data['subject']).'?=';
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = $this->rootContentTypeHeader($inlineAttachments !== [], $fileAttachments !== []);
        $headers[] = 'Date: '.now()->toRfc2822String();

        $headers = [...$headers, ...$this->conversationHeaders($data, $inReplyTo)];

        $bodyHtml = $data['body_html'];

        $alternative = "--boundary_relaticle\r\n"
            .$this->quotedPrintablePart('text/plain', PlainText::paragraphsFromHtml($bodyHtml))
            ."--boundary_relaticle\r\n"
            .$this->quotedPrintablePart('text/html', $bodyHtml)
            .'--boundary_relaticle--';

        if ($inlineAttachments === [] && $fileAttachments === []) {
            return implode("\r\n", $headers)."\r\n\r\n".$alternative;
        }

        if ($fileAttachments === []) {
            return implode("\r\n", $headers)."\r\n\r\n".$this->mimeRelatedBody($alternative, $inlineAttachments);
        }

        $raw = implode("\r\n", $headers)."\r\n\r\n";
        $raw .= "--mixed_relaticle\r\n";

        if ($inlineAttachments === []) {
            $raw .= "Content-Type: multipart/alternative; boundary=\"boundary_relaticle\"\r\n\r\n";
            $raw .= $alternative."\r\n\r\n";
        } else {
            $raw .= "Content-Type: multipart/related; boundary=\"related_relaticle\"\r\n\r\n";
            $raw .= $this->mimeRelatedBody($alternative, $inlineAttachments)."\r\n\r\n";
        }

        foreach ($fileAttachments as $attachment) {
            $raw .= $this->mimeAttachmentPart('mixed_relaticle', $attachment, inline: false);
        }

        return $raw.'--mixed_relaticle--';
    }

    // RFC 2045 assumes 7bit without a transfer encoding: ASCII only, lines of 998
    // octets at most. Quoted-printable carries UTF-8 and wraps lines at 76.
    private function quotedPrintablePart(string $mimeType, string $content): string
    {
        return "Content-Type: {$mimeType}; charset=UTF-8\r\n"
            ."Content-Transfer-Encoding: quoted-printable\r\n\r\n"
            .new QpContentEncoder()->encodeString($content)."\r\n\r\n";
    }

    private function rootContentTypeHeader(bool $hasInline, bool $hasFiles): string
    {
        if ($hasFiles) {
            return 'Content-Type: multipart/mixed; boundary="mixed_relaticle"';
        }

        if ($hasInline) {
            return 'Content-Type: multipart/related; boundary="related_relaticle"';
        }

        return 'Content-Type: multipart/alternative; boundary="boundary_relaticle"';
    }

    /**
     * @param  array<int, array{filename: string, mime_type: string, content: string, is_inline?: bool, content_id?: ?string}>  $inlineAttachments
     */
    private function mimeRelatedBody(string $alternative, array $inlineAttachments): string
    {
        $raw = "--related_relaticle\r\n";
        $raw .= "Content-Type: multipart/alternative; boundary=\"boundary_relaticle\"\r\n\r\n";
        $raw .= $alternative."\r\n\r\n";

        foreach ($inlineAttachments as $attachment) {
            $raw .= $this->mimeAttachmentPart('related_relaticle', $attachment, inline: true);
        }

        return $raw.'--related_relaticle--';
    }

    /**
     * @param  array{filename: string, mime_type: string, content: string, is_inline?: bool, content_id?: ?string}  $attachment
     */
    private function mimeAttachmentPart(string $boundary, array $attachment, bool $inline): string
    {
        $filename = $this->sanitizeAttachmentFilename($attachment['filename']);

        $part = "--{$boundary}\r\n";
        $part .= 'Content-Type: '.$attachment['mime_type'].'; name="'.$filename."\"\r\n";
        $part .= "Content-Transfer-Encoding: base64\r\n";

        if ($inline) {
            $contentId = $this->sanitizeContentId((string) ($attachment['content_id'] ?? ''));
            $part .= 'Content-ID: <'.$contentId.">\r\n";
            $part .= 'Content-Disposition: inline; filename="'.$filename."\"\r\n\r\n";
        } else {
            $part .= 'Content-Disposition: attachment; filename="'.$filename."\"\r\n\r\n";
        }

        return $part.chunk_split(base64_encode($attachment['content']))."\r\n";
    }

    /**
     * Strip characters that could break out of the quoted filename and inject
     * MIME headers.
     */
    private function sanitizeAttachmentFilename(string $filename): string
    {
        return str_replace(['"', '\\', "\r", "\n"], '', $filename);
    }

    private function sanitizeContentId(string $contentId): string
    {
        return str_replace(['"', '\\', "\r", "\n", '<', '>'], '', $contentId);
    }

    private function formatAddress(string $name, string $email): string
    {
        $email = $this->sanitizeMailbox($email);
        $name = $this->sanitizeDisplayName($name);

        return filled($name) ? "\"$name\" <$email>" : $email;
    }

    private function sanitizeDisplayName(string $name): string
    {
        return str_replace(['"', '\\', "\r", "\n"], '', $name);
    }

    private function sanitizeMailbox(string $email): string
    {
        return str_replace(["\r", "\n"], '', $email);
    }

    /**
     * @param  array<int, string>  $labelIds
     */
    private function resolveFolder(array $labelIds): EmailFolder
    {
        return match (true) {
            in_array('SENT', $labelIds) => EmailFolder::Sent,
            in_array('DRAFT', $labelIds) => EmailFolder::Drafts,
            in_array('INBOX', $labelIds) => EmailFolder::Inbox,
            default => EmailFolder::Archive,
        };
    }

    /**
     * @param  array<int, string>  $labelIds
     */
    private function isBulkCategory(array $labelIds): bool
    {
        return array_any(self::BULK_CATEGORIES, fn (string $category): bool => in_array('CATEGORY_'.strtoupper($category), $labelIds, true));
    }

    /**
     * @param  array<int, array{email_address: string, name: string|null, role: string}>  $participants
     * @param  Collection<string, MessagePartHeader>  $headers
     */
    private function isRelayedForAnotherSender(array $participants, Collection $headers): bool
    {
        // A form notification names the visitor in Reply-To and has no List-Unsubscribe.
        // A newsletter that replies to another domain still carries one.
        if ($headers->has('list-unsubscribe')) {
            return false;
        }

        $participants = collect($participants);
        $senderDomain = $this->registrableDomainOf($participants->firstWhere('role', EmailParticipantRole::FROM->value)['email_address'] ?? null);

        if ($senderDomain === null) {
            return false;
        }

        return $participants
            ->where('role', EmailParticipantRole::REPLY_TO->value)
            ->contains(function (array $participant) use ($senderDomain): bool {
                $replyDomain = $this->registrableDomainOf($participant['email_address']);

                return $replyDomain !== null && $replyDomain !== $senderDomain;
            });
    }

    private function registrableDomainOf(?string $address): ?string
    {
        if ($address === null || ! str_contains($address, '@')) {
            return null;
        }

        return resolve(PublicSuffixList::class)->registrableDomain(Str::afterLast($address, '@'));
    }

    /**
     * Download an attachment binary from the Gmail API.
     * Returns the raw decoded bytes.
     */
    public function downloadAttachment(string $messageId, string $attachmentId): string
    {
        $part = $this->gmail->users_messages_attachments->get('me', $messageId, $attachmentId);

        return base64_decode(strtr($part->getData(), '-_', '+/'));
    }

    /**
     * Recursively walk MIME parts and collect attachment metadata.
     * The current part is inspected, not only its children, because an
     * attachment-only message puts the file on the root payload.
     * Covers both file attachments (Content-Disposition: attachment) and
     * inline images (Content-Disposition: inline with Content-ID).
     *
     * @param  array<string, true>  $referencedContentIds
     * @return array<int, array{filename: string|null, mime_type: string|null, size: int, content_id: string|null, attachment_id: string|null, inline_data: string|null, is_inline: bool}>
     */
    private function extractAttachments(MessagePart $payload, array $referencedContentIds): array
    {
        $attachments = [];

        $partHeaders = collect($payload->getHeaders())
            ->keyBy(fn (MessagePartHeader $header): string => strtolower((string) $header->getName()));

        $disposition = $partHeaders->get('content-disposition')?->getValue() ?? '';
        $filename = $payload->getFilename();

        $contentId = $partHeaders->get('content-id')?->getValue();
        if ($contentId !== null) {
            $contentId = trim($contentId, '<>');
        }

        $mimeType = (string) $payload->getMimeType();
        $lowerDisposition = strtolower($disposition);
        $isInline = $contentId !== null && (
            str_starts_with($lowerDisposition, 'inline') ||
            isset($referencedContentIds[mb_strtolower($contentId)])
        );

        $isMultipart = str_starts_with(mb_strtolower($mimeType), 'multipart/');

        if (! $isMultipart && (filled($filename) || str_starts_with($lowerDisposition, 'attachment') || $isInline)) {
            $body = $payload->getBody();
            // getAttachmentId() returns empty string when not present (large attachments have it set)
            $gmailAttachmentId = $body->getAttachmentId();
            $attachmentId = filled($gmailAttachmentId) ? $gmailAttachmentId : null;

            $attachments[] = [
                'filename' => filled($filename) ? $filename : null,
                'mime_type' => $mimeType,
                'size' => $body->getSize(),
                'content_id' => $contentId,
                'attachment_id' => $attachmentId,
                // For small attachments (<25 KB) the binary is inlined; large ones have an attachment_id
                'inline_data' => $attachmentId === null ? ($body->getData() ?: null) : null,
                'is_inline' => $isInline,
            ];
        }

        foreach ($payload->getParts() as $part) {
            $attachments = array_merge($attachments, $this->extractAttachments($part, $referencedContentIds));
        }

        return $attachments;
    }

    /**
     * @return array<string, true>
     */
    private function extractReferencedContentIds(string $body): array
    {
        preg_match_all('/cid:([^"\'\s>)]+)/i', $body, $matches);

        $contentIds = [];

        foreach ($matches[1] as $contentId) {
            $contentIds[mb_strtolower(trim(rawurldecode($contentId), '<>'))] = true;
        }

        return $contentIds;
    }

    private function extractBody(MessagePart $payload, string $mimeType): ?string
    {
        if ($payload->getMimeType() === $mimeType) {
            $data = $payload->getBody()->getData();
            if ($data) {
                return base64_decode(strtr($data, '-_', '+/'));
            }
        }

        foreach ($payload->getParts() as $part) {
            $result = $this->extractBody($part, $mimeType);
            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    // Gmail may hand the RFC 3464 fields as the body of the status part, or parsed into the headers and body of its child parts.
    private function deliveryStatus(MessagePart $payload): ?string
    {
        if ($payload->getMimeType() !== 'message/delivery-status') {
            return array_find(
                array_map($this->deliveryStatus(...), $payload->getParts()),
                static fn (?string $status): bool => $status !== null,
            );
        }

        $decode = static fn (MessagePart $part): string => base64_decode(strtr((string) $part->getBody()->getData(), '-_', '+/'));
        $groups = array_map(static fn (MessagePart $part): string => implode("\n", array_map(
            static fn (MessagePartHeader $header): string => $header->getName().': '.$header->getValue(),
            $part->getHeaders(),
        ))."\n\n".$decode($part), $payload->getParts());

        return trim($decode($payload)."\n\n".implode("\n\n", $groups));
    }

    /**
     * @param  Collection<string, MessagePartHeader>  $headers
     * @return array<int, array{email_address: string, name: string|null, role: string}>
     */
    private function extractParticipants(Collection $headers): array
    {
        $parser = new EmailAddressHeaderParser;
        $participants = [];

        foreach (['from' => 'from', 'to' => 'to', 'cc' => 'cc', 'bcc' => 'bcc', 'reply-to' => 'reply_to'] as $header => $role) {
            $value = $headers->get($header)?->getValue();
            if (! $value) {
                continue;
            }

            foreach ($parser->parse($value) as $address) {
                $participants[] = array_merge(['role' => $role], $address);
            }
        }

        return $participants;
    }

    /**
     * @return Collection<string, MessagePartHeader>
     */
    private function indexHeaders(MessagePart $payload): Collection
    {
        /** @var array<int, MessagePartHeader> $headers */
        $headers = $payload->getHeaders();

        return collect($headers)
            ->keyBy(fn (MessagePartHeader $header): string => strtolower((string) $header->getName()));
    }

    /**
     * @param  array<int, Message>|null  $messages
     * @return Collection<int, string>
     */
    private function pluckMessageIds(?array $messages): Collection
    {
        return collect($messages ?? [])
            ->map(fn (Message $message): string => $message->getId());
    }
}
