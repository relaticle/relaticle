<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use JsonException;
use Relaticle\EmailIntegration\Data\DeliveryReport;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailBackfillPage;
use Relaticle\EmailIntegration\Data\MailDeltaResult;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Exceptions\MailHistoryExpired;
use Relaticle\EmailIntegration\Exceptions\MailMessageUnresolved;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceInterface;
use Relaticle\EmailIntegration\Services\Factories\MicrosoftGraphClientFactory;
use Relaticle\EmailIntegration\Support\EmailAddressHeaderParser;
use RuntimeException;

final class MicrosoftGraphMailService implements MailServiceInterface
{
    /** Well-known folders whose mail never syncs. Their subfolders are skipped with them. */
    private const array EXCLUDED_FOLDERS = ['junkemail', 'deleteditems', 'outbox', 'conversationhistory', 'clutter', 'syncissues'];

    // Graph refuses a standard header by name and has no property for List-Unsubscribe-Post.
    private const string LIST_UNSUBSCRIBE_PROPERTY_ID = 'String 0x1045';

    private const array BULK_PRECEDENCE = ['bulk', 'junk'];

    private const int CURSOR_VERSION = 2;

    public const string PENDING_MESSAGE_ID_PREFIX = 'ms-pending-';

    public const string PENDING_THREAD_ID_PREFIX = 'ms-pending-thread-';

    private const string RECONCILIATION_PROPERTY_ID = 'String {00020329-0000-0000-C000-000000000046} Name RelaticleMessageId';

    /**
     * @var array<string, EmailFolder>
     */
    private const array WELL_KNOWN_FOLDERS = [
        'inbox' => EmailFolder::Inbox,
        'drafts' => EmailFolder::Drafts,
        'sentitems' => EmailFolder::Sent,
    ];

    /**
     * @var array<string, EmailFolder>|null The cached ids as a parentFolderId => EmailFolder map, memoised per instance.
     */
    private ?array $folderCache = null;

    public function __construct(
        private readonly ConnectedAccount $account,
        private readonly MicrosoftGraphClientFactory $clientFactory,
    ) {}

    public function fetchDelta(string $cursor): MailDeltaResult
    {
        $cursors = $this->decodeCursor($cursor);
        $http = $this->clientFactory->make($this->account);

        $messageIds = [];
        // id => isRead, last-write-wins. The same id can appear on several delta pages
        // with isRead flipping; keying by id keeps the LATEST state so a message never
        // lands in both the read and unread lists (which the sync job would then apply
        // in an order-dependent way).
        $readState = [];
        $newCursors = [];

        foreach ($this->syncableFolderIds($http) as $folderId) {
            $delta = $this->drainFolderDelta($http, $cursors[$folderId] ?? $this->folderDeltaUrl($folderId, $this->initialDaysCap()));
            $newCursors[$folderId] = $delta['deltaLink'];

            foreach ($delta['messages'] as $message) {
                $id = (string) $message['id'];
                $messageIds[] = $id;

                if (array_key_exists('isRead', $message)) {
                    $readState[$id] = $message['isRead'] === true;
                }
            }
        }

        return new MailDeltaResult(
            messageIds: collect($messageIds)->unique()->values(),
            readMessageIds: collect(array_keys($readState, true, true))->map(strval(...))->values(),
            newCursor: $this->encodeCursor($newCursors),
            unreadMessageIds: collect(array_keys($readState, false, true))->map(strval(...))->values(),
        );
    }

    /**
     * @return array{messages: list<array<string, mixed>>, deltaLink: string}
     */
    private function drainFolderDelta(PendingRequest $http, string $url): array
    {
        $messages = [];
        $deltaLink = $url;

        do {
            $response = $this->getDeltaPage($http, $url);

            foreach ($response['value'] ?? [] as $message) {
                // Graph delta includes tombstones for deleted messages; they carry no
                // fetchable payload, so dispatching a StoreEmailJob would just 404.
                if (isset($message['@removed'])) {
                    continue;
                }

                $messages[] = $message;
            }

            $nextLink = $response['@odata.nextLink'] ?? null;
            $deltaLink = $response['@odata.deltaLink'] ?? $deltaLink;
            $url = is_string($nextLink) && $nextLink !== '' ? $nextLink : null;
        } while ($url !== null);

        return ['messages' => $messages, 'deltaLink' => (string) $deltaLink];
    }

    public function fetchMessage(string $providerMessageId): FetchedEmailData
    {
        $message = $this->getMessageJson($providerMessageId, [
            '$select' => 'id,internetMessageId,internetMessageHeaders,conversationId,subject,bodyPreview,receivedDateTime,sentDateTime,isRead,hasAttachments,parentFolderId,from,toRecipients,ccRecipients,bccRecipients,replyTo,body',
            // Pull attachment metadata (not bytes) alongside the message so has-attachment
            // rows expose a downloadable list; bytes are fetched on demand via downloadAttachment().
            // contentId lives on fileAttachment; Graph answers 400 when it is selected on the base type.
            '$expand' => 'attachments($select=id,name,contentType,size,isInline,microsoft.graph.fileAttachment/contentId),'.$this->reconciliationPropertiesExpand(),
        ]);

        $participants = [
            ...$this->mapAddresses('from', [$message['from']['emailAddress'] ?? null]),
            ...$this->mapAddresses('to', array_column($message['toRecipients'] ?? [], 'emailAddress')),
            ...$this->mapAddresses('cc', array_column($message['ccRecipients'] ?? [], 'emailAddress')),
            ...$this->mapAddresses('bcc', array_column($message['bccRecipients'] ?? [], 'emailAddress')),
            ...$this->mapAddresses('reply_to', array_column($message['replyTo'] ?? [], 'emailAddress')),
        ];

        $sentAt = Date::parse((string) ($message['receivedDateTime'] ?? $message['sentDateTime'] ?? now()->toIso8601String()));
        $folder = $this->resolveFolder((string) ($message['parentFolderId'] ?? ''));
        $isOutbound = $folder === EmailFolder::Sent
            || ($folder === EmailFolder::Archive && $this->isFromAccount($message));

        $bodyHtml = (($message['body']['contentType'] ?? '') === 'html') ? (string) ($message['body']['content'] ?? '') : null;
        $bodyText = (($message['body']['contentType'] ?? '') === 'text') ? (string) ($message['body']['content'] ?? '') : null;
        $automatic = $isOutbound ? null : FetchedEmailData::automaticFrom(
            array_change_key_case(array_column($message['internetMessageHeaders'] ?? [], 'value', 'name')),
            (string) ($message['from']['emailAddress']['address'] ?? ''),
        );

        return new FetchedEmailData(
            providerMessageId: (string) $message['id'],
            rfcMessageId: $message['internetMessageId'] ?? null,
            threadId: (string) ($message['conversationId'] ?? ''),
            inReplyTo: null,
            subject: $message['subject'] ?? null,
            snippet: mb_substr(Str::squish((string) ($message['bodyPreview'] ?? '')), 0, 255),
            sentAt: $sentAt,
            direction: $isOutbound ? EmailDirection::OUTBOUND : EmailDirection::INBOUND,
            folder: $folder,
            hasAttachments: (bool) ($message['hasAttachments'] ?? false),
            isRead: (bool) ($message['isRead'] ?? false),
            bodyText: $bodyText,
            bodyHtml: $bodyHtml,
            participants: $participants,
            attachments: $this->mapInboundAttachments($message['attachments'] ?? []),
            reconciliationMessageId: $this->reconciliationMessageId($message),
            isBulkMail: ! $isOutbound && $this->hasBulkMailHeaders($message),
            automatic: $automatic,
            report: $automatic === FetchedEmailData::AUTOMATIC_REPORT ? $this->deliveryReport((string) $message['id']) : null,
        );
    }

    // Graph exposes the RFC 3464 status part only in the MIME content. A report that cannot be read, also after
    // a throttled, failed or timed-out request, stays a report without a status, which the run owner is asked about.
    private function deliveryReport(string $providerMessageId): ?DeliveryReport
    {
        try {
            $response = $this->clientFactory->make($this->account)->get('/me/messages/'.rawurlencode($providerMessageId).'/$value');
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? DeliveryReport::fromMime($response->body()) : null;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function hasBulkMailHeaders(array $message): bool
    {
        return array_any(
            $message['internetMessageHeaders'] ?? [],
            fn (array $header): bool => match (Str::lower((string) ($header['name'] ?? ''))) {
                'list-unsubscribe' => true,
                'precedence' => in_array(Str::lower(trim((string) ($header['value'] ?? ''))), self::BULK_PRECEDENCE, true),
                default => false,
            },
        );
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function getMessageJson(string $providerMessageId, array $query): array
    {
        $message = $this->withResolvedMessageId(
            $providerMessageId,
            fn (string $resolvedId): mixed => $this->clientFactory->make($this->account)
                ->get('/me/messages/'.rawurlencode($resolvedId), $query)
                ->throw()
                ->json(),
        );

        throw_unless(is_array($message), RuntimeException::class, 'Microsoft Graph message payload was not an object.');

        return $message;
    }

    /**
     * @template TReturn
     *
     * @param  callable(string): TReturn  $callback
     * @return TReturn
     */
    private function withResolvedMessageId(string $providerMessageId, callable $callback): mixed
    {
        try {
            return $callback($providerMessageId);
        } catch (RequestException $exception) {
            throw_if($exception->response->status() !== 404, $exception);

            $immutableId = $this->translateToImmutableId($providerMessageId);

            throw_if($immutableId === null, MailMessageUnresolved::forMessage((string) $this->account->getKey(), $exception));
            throw_if($immutableId === $providerMessageId, $exception);

            return $callback($immutableId);
        }
    }

    private function translateToImmutableId(string $providerMessageId): ?string
    {
        $payload = $this->clientFactory->make($this->account)
            ->post('/me/translateExchangeIds', [
                'inputIds' => [$providerMessageId],
                'sourceIdType' => 'restId',
                'targetIdType' => 'restImmutableEntryId',
            ]);

        if (! $payload->successful()) {
            return null;
        }

        $target = $payload->json('value.0.targetId');

        if (! is_string($target) || $target === '') {
            return null;
        }

        return $target;
    }

    private function reconciliationPropertiesExpand(): string
    {
        return 'singleValueExtendedProperties($filter=id eq \''.self::RECONCILIATION_PROPERTY_ID.'\')';
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function reconciliationMessageId(array $message): ?string
    {
        $properties = $message['singleValueExtendedProperties'] ?? [];

        if (! is_array($properties)) {
            return null;
        }

        foreach ($properties as $property) {
            if (! is_array($property)) {
                continue;
            }

            // Graph echoes the property id back with a lowercase GUID.
            if (strcasecmp((string) ($property['id'] ?? ''), self::RECONCILIATION_PROPERTY_ID) !== 0) {
                continue;
            }

            $value = $property['value'] ?? null;

            if (! is_string($value) || $value === '') {
                return null;
            }

            return $value;
        }

        return null;
    }

    /**
     * Map Graph attachment metadata to our attachment shape. Bytes are intentionally
     * not fetched here; provider_attachment_id lets downloadAttachment() pull them
     * on demand, mirroring how large Gmail attachments are handled.
     *
     * @param  array<int, array<string, mixed>>  $attachments
     * @return array<int, array{filename: string|null, mime_type: string|null, size: int, content_id: string|null, attachment_id: string|null, inline_data: string|null, is_inline: bool}>
     */
    private function mapInboundAttachments(array $attachments): array
    {
        return array_map(fn (array $attachment): array => [
            'filename' => isset($attachment['name']) ? (string) $attachment['name'] : null,
            'mime_type' => isset($attachment['contentType']) ? (string) $attachment['contentType'] : null,
            'size' => (int) ($attachment['size'] ?? 0),
            'content_id' => isset($attachment['contentId']) ? (string) $attachment['contentId'] : null,
            'attachment_id' => isset($attachment['id']) ? (string) $attachment['id'] : null,
            'inline_data' => null,
            'is_inline' => ($attachment['isInline'] ?? false) === true,
        ], $attachments);
    }

    public function initialBackfill(?int $daysBack = null, ?string $pageToken = null): MailBackfillPage
    {
        $http = $this->clientFactory->make($this->account);
        $state = $this->backfillState($http, $pageToken, $daysBack);
        $response = $this->getDeltaPage($http, $state['url']);

        $messageIds = [];

        foreach ($response['value'] ?? [] as $message) {
            if (isset($message['@removed'])) {
                continue;
            }

            $messageIds[] = (string) $message['id'];
        }

        $ids = collect($messageIds)->unique()->values();
        $nextLink = $response['@odata.nextLink'] ?? null;
        $deltaLink = $response['@odata.deltaLink'] ?? null;

        if (is_string($nextLink) && $nextLink !== '') {
            return new MailBackfillPage(
                messageIds: $ids,
                nextPageToken: $this->encodeBackfillState([...$state, 'url' => $nextLink]),
                cursor: null,
            );
        }

        throw_unless(
            is_string($deltaLink) && $deltaLink !== '',
            RuntimeException::class,
            'Microsoft Graph delta page included neither nextLink nor deltaLink.',
        );

        $remainingFolders = array_slice($state['folders'], 1);
        $cursors = [...$state['cursors'], $state['folders'][0] => $deltaLink];

        if ($remainingFolders !== []) {
            return new MailBackfillPage(
                messageIds: $ids,
                nextPageToken: $this->encodeBackfillState([
                    'folders' => $remainingFolders,
                    'url' => $this->folderDeltaUrl($remainingFolders[0], $state['daysBack']),
                    'cursors' => $cursors,
                    'daysBack' => $state['daysBack'],
                ]),
                cursor: null,
            );
        }

        return new MailBackfillPage(
            messageIds: $ids,
            nextPageToken: null,
            cursor: $this->encodeCursor($cursors),
        );
    }

    /**
     * Send a new email, or reply when `in_reply_to` / `thread_id` resolve to a
     * message in this mailbox. Graph conversation ids are mailbox-local.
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
        $message = $this->graphMessagePayload($data);
        $http = $this->clientFactory->make($this->account);
        $replyTo = $this->resolveReplyTarget($data);
        $synthetic = (string) Str::ulid();
        $threadId = self::PENDING_THREAD_ID_PREFIX.$synthetic;

        if ($replyTo === null) {
            $http->post('/me/sendMail', ['message' => $message, 'saveToSentItems' => true])
                ->throw();
        } else {
            // /reply stamps In-Reply-To, References, and conversationId. sendMail cannot.
            $http->post('/me/messages/'.rawurlencode($replyTo['id']).'/reply', ['message' => $message])
                ->throw();

            $threadId = $replyTo['conversationId'] !== ''
                ? $replyTo['conversationId']
                : $threadId;
        }

        // Graph send/reply returns 202 with no body. Synthesize the message id;
        // the next delta sync adopts the SENT row and writes the canonical Graph ids.
        return [
            'provider_message_id' => self::PENDING_MESSAGE_ID_PREFIX.$synthetic,
            'thread_id' => $threadId,
            'rfc_message_id' => $data['rfc_message_id'] ?? "<{$synthetic}@graph.microsoft.com>",
        ];
    }

    /**
     * @param array{
     *     subject: string,
     *     body_html: string,
     *     to: array<int, array{email: string, name: ?string}>,
     *     cc?: array<int, array{email: string, name: ?string}>,
     *     bcc?: array<int, array{email: string, name: ?string}>,
     *     rfc_message_id?: string,
     *     unsubscribe_url?: string,
     *     attachments?: array<int, array{filename: string, mime_type: string, content: string, is_inline?: bool, content_id?: ?string}>,
     * } $data
     * @return array<string, mixed>
     */
    private function graphMessagePayload(array $data): array
    {
        $message = [
            'subject' => $data['subject'],
            'body' => [
                'contentType' => 'HTML',
                'content' => $data['body_html'],
            ],
            'toRecipients' => $this->formatRecipients($data['to']),
            'ccRecipients' => $this->formatRecipients($data['cc'] ?? []),
            'bccRecipients' => $this->formatRecipients($data['bcc'] ?? []),
        ];

        if (($data['attachments'] ?? []) !== []) {
            $message['attachments'] = array_map(function (array $attachment): array {
                $payload = [
                    '@odata.type' => '#microsoft.graph.fileAttachment',
                    'name' => $attachment['filename'],
                    'contentType' => $attachment['mime_type'],
                    'contentBytes' => base64_encode($attachment['content']),
                ];

                if (($attachment['is_inline'] ?? false) === true) {
                    $payload['isInline'] = true;

                    if (filled($attachment['content_id'] ?? null)) {
                        $payload['contentId'] = $attachment['content_id'];
                    }
                }

                return $payload;
            }, $data['attachments']);
        }

        if (isset($data['rfc_message_id'])) {
            $message['singleValueExtendedProperties'][] = [
                'id' => self::RECONCILIATION_PROPERTY_ID,
                'value' => $data['rfc_message_id'],
            ];
        }

        if (isset($data['unsubscribe_url'])) {
            $message['singleValueExtendedProperties'][] = [
                'id' => self::LIST_UNSUBSCRIBE_PROPERTY_ID,
                'value' => "<{$data['unsubscribe_url']}>",
            ];
        }

        return $message;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{id: string, conversationId: string}|null
     */
    private function resolveReplyTarget(array $data): ?array
    {
        $inReplyTo = $data['in_reply_to'] ?? null;

        if (is_string($inReplyTo) && $inReplyTo !== '') {
            $match = $this->findMessageByFilter("internetMessageId eq '{$this->escapeODataString($inReplyTo)}'");

            if ($match !== null) {
                return $match;
            }
        }

        $threadId = $data['thread_id'] ?? null;

        if (! is_string($threadId) || $threadId === '' || str_starts_with($threadId, self::PENDING_MESSAGE_ID_PREFIX)) {
            return null;
        }

        return $this->findMessageByFilter("conversationId eq '{$this->escapeODataString($threadId)}'");
    }

    /**
     * @return array{id: string, conversationId: string}|null
     */
    private function findMessageByFilter(string $filter): ?array
    {
        $message = $this->clientFactory->make($this->account)
            ->get('/me/messages', [
                '$filter' => $filter,
                '$select' => 'id,conversationId',
                '$top' => 1,
            ])
            ->throw()
            ->json('value.0');

        if (! is_array($message) || ! isset($message['id'])) {
            return null;
        }

        return [
            'id' => (string) $message['id'],
            'conversationId' => (string) ($message['conversationId'] ?? ''),
        ];
    }

    private function escapeODataString(string $value): string
    {
        return str_replace("'", "''", $value);
    }

    public function findSentMessage(string $rfcMessageId, string $recipient, CarbonInterface $since): ?array
    {
        $escaped = $this->escapeODataString($rfcMessageId);

        $message = $this->clientFactory->make($this->account)
            ->get('/me/messages', [
                '$filter' => "singleValueExtendedProperties/Any(ep: ep/id eq '".self::RECONCILIATION_PROPERTY_ID."' and ep/value eq '{$escaped}')",
                '$select' => 'id,conversationId,internetMessageId',
                '$top' => 1,
            ])
            ->throw()
            ->json('value.0');

        if (! is_array($message) || ! isset($message['id'])) {
            return null;
        }

        return [
            'provider_message_id' => (string) $message['id'],
            'thread_id' => (string) ($message['conversationId'] ?? ''),
            'rfc_message_id' => (string) ($message['internetMessageId'] ?? $rfcMessageId),
        ];
    }

    public function downloadAttachment(string $providerMessageId, string $providerAttachmentId): string
    {
        $attachment = $this->withResolvedMessageId(
            $providerMessageId,
            fn (string $resolvedId): mixed => $this->clientFactory->make($this->account)
                ->get('/me/messages/'.rawurlencode($resolvedId).'/attachments/'.rawurlencode($providerAttachmentId))
                ->throw()
                ->json(),
        );

        throw_unless(is_array($attachment), RuntimeException::class, 'Attachment is not available for download.');

        // Only fileAttachment carries inline bytes; itemAttachment / referenceAttachment
        // have no contentBytes and cannot be streamed as a binary download.
        $contentBytes = $attachment['contentBytes'] ?? null;

        throw_if(! is_string($contentBytes) || $contentBytes === '', RuntimeException::class, 'Attachment is not available for download.');

        return (string) base64_decode($contentBytes, strict: true);
    }

    /**
     * @param  array<int, array{email: string, name: string|null}>  $recipients
     * @return array<int, array{emailAddress: array<string, string>}>
     */
    private function formatRecipients(array $recipients): array
    {
        return array_map(static fn (array $r): array => [
            'emailAddress' => array_filter([
                'address' => $r['email'],
                'name' => $r['name'] ?? null,
            ], static fn (?string $v): bool => $v !== null && $v !== ''),
        ], $recipients);
    }

    /**
     * @param  array<int, array{address?: string|null, name?: string|null}|null>  $addresses
     * @return array<int, array{email_address: string, name: string|null, role: string}>
     */
    private function mapAddresses(string $role, array $addresses): array
    {
        $parser = new EmailAddressHeaderParser;
        $out = [];

        foreach ($addresses as $address) {
            if ($address === null) {
                continue;
            }
            $email = $address['address'] ?? null;
            if (blank($email)) {
                continue;
            }

            $normalized = $parser->normalize($address['name'] ?? null, $email);

            if ($normalized === null) {
                continue;
            }

            $out[] = [
                'role' => $role,
                ...$normalized,
            ];
        }

        return $out;
    }

    private function resolveFolder(string $parentFolderId): EmailFolder
    {
        return $this->wellKnownFolderIds()[$parentFolderId] ?? EmailFolder::Archive;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function isFromAccount(array $message): bool
    {
        $from = $message['from']['emailAddress']['address'] ?? null;

        return is_string($from) && Str::lower($from) === Str::lower($this->account->email_address);
    }

    /**
     * @return array<string, EmailFolder>
     */
    private function wellKnownFolderIds(): array
    {
        if ($this->folderCache !== null) {
            return $this->folderCache;
        }

        // Graph displayName is localized (Entwürfe). Well-known path names are not.
        $resolved = $this->rememberFolderIds('well-known', fn (PendingRequest $http): array => $this->resolveFolderIds($http, array_keys(self::WELL_KNOWN_FOLDERS), tolerateMissing: false));
        $ids = [];

        foreach (self::WELL_KNOWN_FOLDERS as $wellKnownName => $folder) {
            if (is_string($resolved[$wellKnownName] ?? null)) {
                $ids[$resolved[$wellKnownName]] = $folder;
            }
        }

        return $this->folderCache = $ids;
    }

    /**
     * @param  callable(PendingRequest): array<string, string|null>  $resolve
     * @return array<string, string|null>
     */
    private function rememberFolderIds(string $group, callable $resolve): array
    {
        $key = sprintf('email-integration:graph-folders:%s:%s:%s', $this->account->getKey(), $this->account->provider_account_id, $group);

        return Cache::remember($key, now()->addDay(), fn (): array => $resolve($this->clientFactory->make($this->account)));
    }

    /**
     * @param  list<string>  $wellKnownNames
     * @return array<string, string|null>
     */
    private function resolveFolderIds(PendingRequest $http, array $wellKnownNames, bool $tolerateMissing): array
    {
        $ids = [];

        foreach ($wellKnownNames as $wellKnownName) {
            $response = $http->get("/me/mailFolders/{$wellKnownName}", ['$select' => 'id']);

            if ($tolerateMissing && $response->status() === 404) {
                $ids[$wellKnownName] = null;

                continue;
            }

            $id = $response->throw()->json('id');
            $ids[$wellKnownName] = is_string($id) && $id !== '' ? $id : null;
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function syncableFolderIds(PendingRequest $http): array
    {
        $wellKnown = $this->wellKnownFolderIds();
        $excluded = [
            ...array_keys($wellKnown, EmailFolder::Drafts, true),
            ...$this->excludedFolderIds(),
        ];

        $ids = $this->listFolderIds($http, '/me/mailFolders', $excluded);
        // Inbox and Sent Items go first: the first import shows recent conversations before old filing folders.
        $first = array_values(array_intersect(
            [...array_keys($wellKnown, EmailFolder::Inbox, true), ...array_keys($wellKnown, EmailFolder::Sent, true)],
            $ids,
        ));

        return [...$first, ...array_values(array_diff($ids, $first))];
    }

    /**
     * @return list<string>
     */
    private function excludedFolderIds(): array
    {
        $resolved = $this->rememberFolderIds('excluded', fn (PendingRequest $http): array => $this->resolveFolderIds($http, self::EXCLUDED_FOLDERS, tolerateMissing: true));

        return array_values(array_filter($resolved, is_string(...)));
    }

    /**
     * @param  list<string>  $excluded
     * @return list<string>
     */
    private function listFolderIds(PendingRequest $http, string $path, array $excluded): array
    {
        $ids = [];
        $response = $http->get($path, ['$select' => 'id,childFolderCount', '$top' => 100])->throw()->json();

        while (is_array($response)) {
            foreach ($response['value'] ?? [] as $folder) {
                $id = (string) ($folder['id'] ?? '');

                if ($id === '' || in_array($id, $excluded, true)) {
                    continue;
                }

                $ids[] = $id;

                if (($folder['childFolderCount'] ?? 0) > 0) {
                    $ids = [...$ids, ...$this->listFolderIds($http, '/me/mailFolders/'.rawurlencode($id).'/childFolders', $excluded)];
                }
            }

            $nextLink = $response['@odata.nextLink'] ?? null;
            $response = is_string($nextLink) && $nextLink !== '' ? $http->get($nextLink)->throw()->json() : null;
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function getDeltaPage(PendingRequest $http, string $url): array
    {
        try {
            $response = $http->get($url)->throw()->json();
        } catch (RequestException $e) {
            if ($e->response->status() === 410) {
                throw MailHistoryExpired::forAccount((string) $this->account->getKey());
            }

            throw $e;
        }

        return is_array($response) ? $response : [];
    }

    /**
     * @return array{folders: non-empty-list<string>, url: string, cursors: array<string, string>, daysBack: int|null}
     */
    private function backfillState(PendingRequest $http, ?string $pageToken, ?int $daysBack): array
    {
        if ($pageToken === null || $pageToken === '') {
            $folders = $this->syncableFolderIds($http);

            throw_if($folders === [], RuntimeException::class, 'Microsoft Graph listed no mail folder to import.');

            return [
                'folders' => $folders,
                'url' => $this->folderDeltaUrl($folders[0], $daysBack),
                'cursors' => [],
                'daysBack' => $daysBack,
            ];
        }

        try {
            $decoded = json_decode($pageToken, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException('Microsoft Graph mail backfill page token is invalid.', previous: $e);
        }

        $folders = is_array($decoded) ? $this->stringList($decoded['folders'] ?? null) : null;
        $cursors = is_array($decoded) ? $this->stringMap($decoded['cursors'] ?? null) : null;
        $url = $decoded['url'] ?? null;
        $tokenDaysBack = $decoded['daysBack'] ?? null;

        throw_if($folders === null || $folders === [] || $cursors === null, RuntimeException::class, 'Microsoft Graph mail backfill page token is invalid.');
        throw_if(! is_string($url) || $url === '', RuntimeException::class, 'Microsoft Graph mail backfill page token is invalid.');
        throw_if($tokenDaysBack !== null && ! is_int($tokenDaysBack), RuntimeException::class, 'Microsoft Graph mail backfill page token is invalid.');

        return [
            'folders' => $folders,
            'url' => $url,
            'cursors' => $cursors,
            'daysBack' => $tokenDaysBack,
        ];
    }

    /**
     * @return list<string>|null
     */
    private function stringList(mixed $value): ?array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            return null;
        }

        foreach ($value as $item) {
            if (! is_string($item) || $item === '') {
                return null;
            }
        }

        return $value;
    }

    /**
     * @return array<string, string>|null
     */
    private function stringMap(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $map = [];

        foreach ($value as $key => $item) {
            if (! is_string($item) || $item === '') {
                return null;
            }

            $map[(string) $key] = $item;
        }

        return $map;
    }

    /**
     * @param  array{folders: list<string>, url: string, cursors: array<string, string>, daysBack: int|null}  $state
     */
    private function encodeBackfillState(array $state): string
    {
        return json_encode([
            'v' => self::CURSOR_VERSION,
            ...$state,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, string>  $cursors
     */
    private function encodeCursor(array $cursors): string
    {
        throw_if($cursors === [], RuntimeException::class, 'Microsoft Graph mail sync finished without a delta cursor for any folder.');

        return json_encode([
            'v' => self::CURSOR_VERSION,
            'cursors' => $cursors,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, string>
     */
    private function decodeCursor(string $cursor): array
    {
        try {
            $decoded = json_decode($cursor, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw MailHistoryExpired::forAccount((string) $this->account->getKey());
        }

        $cursors = is_array($decoded) && ($decoded['v'] ?? null) === self::CURSOR_VERSION
            ? $this->stringMap($decoded['cursors'] ?? null)
            : null;

        if ($cursors === null || $cursors === []) {
            throw MailHistoryExpired::forAccount((string) $this->account->getKey());
        }

        return $cursors;
    }

    private function folderDeltaUrl(string $folderId, ?int $daysBack): string
    {
        // Graph keeps this $select in every later link, so a sync page never carries message bodies.
        $path = '/me/mailFolders/'.rawurlencode($folderId).'/messages/delta?$select=id,isRead';

        if ($daysBack === null || $daysBack <= 0) {
            return $path;
        }

        $afterIso = now()->subDays($daysBack)->toIso8601String();

        return $path.'&$filter='.rawurlencode("receivedDateTime ge {$afterIso}");
    }

    private function initialDaysCap(): ?int
    {
        $days = config('email-integration.sync.initial_days');

        return is_numeric($days) && (int) $days > 0 ? (int) $days : null;
    }
}
