<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Enums\EmailCategory;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;

final readonly class FetchedEmailData
{
    /**
     * @param  array<int, array{email_address: string, name: string|null, role: string}>  $participants
     * @param  array<int, array{filename: string|null, mime_type: string|null, size: int, content_id: string|null, attachment_id: string|null, inline_data: string|null, is_inline?: bool}>  $attachments
     */
    public function __construct(
        public string $providerMessageId,
        public ?string $rfcMessageId,
        public string $threadId,
        public ?string $inReplyTo,
        public ?string $subject,
        public ?string $snippet,
        public CarbonInterface $sentAt,
        public EmailDirection $direction,
        public ?EmailFolder $folder,
        public bool $hasAttachments,
        public bool $isRead,
        public ?string $bodyText,
        public ?string $bodyHtml,
        public array $participants,
        public array $attachments,
        /**
         * Provider-native category, mapped to our vocabulary during fetch.
         * When set, the email is already classified and AI classification is
         * skipped. Null means the provider gave no confident hint, so fall
         * back to AI.
         */
        public ?EmailCategory $providerCategory = null,
        public ?string $reconciliationMessageId = null,
        public bool $isBulkMail = false,
        /** @var self::AUTOMATIC_*|null */
        public ?string $automatic = null,
        public ?DeliveryReport $report = null,
    ) {}

    public const string AUTOMATIC_REPLY = 'reply';

    public const string AUTOMATIC_REPORT = 'report';

    /**
     * RFC 3834 marks an automatic answer with Auto-Submitted, and RFC 3464 a delivery report with multipart/report.
     *
     * @param  array<string, string>  $headers  keyed by lowercase name
     * @return self::AUTOMATIC_*|null
     */
    public static function automaticFrom(array $headers, string $sender): ?string
    {
        $local = Str::lower(Str::before($sender, '@'));
        if (in_array($local, ['mailer-daemon', 'postmaster'], true) || isset($headers['x-failed-recipients'])
            || str_contains(Str::lower($headers['content-type'] ?? ''), 'multipart/report')) {
            return self::AUTOMATIC_REPORT;
        }

        $submitted = Str::lower(trim(Str::before($headers['auto-submitted'] ?? 'no', ';')));
        $automatic = $submitted !== 'no' || isset($headers['x-autoreply']) || isset($headers['x-autorespond'])
            || Str::lower(trim($headers['precedence'] ?? '')) === 'auto_reply';

        return $automatic ? self::AUTOMATIC_REPLY : null;
    }
}
