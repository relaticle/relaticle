<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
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

    /** Someone who is away longer than this is a question for a person, never a silent wait. */
    private const int RETURN_DAYS = 60;

    /** The return date an English out-of-office reply names. Null without one, or when its dates disagree. */
    public function returnsOn(): ?CarbonImmutable
    {
        $month = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?';
        $day = '(\d{1,2})(?!\d)(?:st|nd|rd|th)?\.?';
        $year = '(?:,?\s(20\d\d)\b)?';
        $date = "(?:(?:mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?,?\s)?(?:the\s)?(?:$month\s$day$year|$day(?:\sof)?\s$month$year|(20\d\d-\d\d-\d\d)\b)";
        // Only words that end an absence count, so the day someone left is never taken for a return.
        $ends = '\b(?:until|till|through|thru)|\bfrom\b.{3,40}?(?:\bto|[-\x{2013}\x{2014}])|\bbetween\b.{3,40}?\band'
            .'|\b(?:back|return(?:ing|s)?|resum(?:e|ing)|again)\b(?:(?!\b(?:until|till|since)\b)[^.\d]){0,60}?';
        preg_match_all("/(?:$ends)\s$date/iu", $this->ownText(), $found, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        $sent = $this->sentAt->toImmutable()->startOfDay();
        $dates = collect($found)->map(static function (array $match) use ($sent): ?CarbonImmutable {
            [$year, $month, $day] = $match[7] !== null ? explode('-', $match[7]) : [$match[3] ?? $match[6], $match[1] ?? $match[5], $match[2] ?? $match[4]];
            $month = is_numeric($month) ? (int) $month : (int) Date::parse("1 $month 2000")->month;
            if (! checkdate($month, (int) $day, (int) ($year ?? $sent->year))) {
                return null;
            }
            $date = $sent->setDate((int) ($year ?? $sent->year), $month, (int) $day);

            return $year === null && $date->isBefore($sent) ? $date->addYear() : $date;
        })->filter(static fn (?CarbonImmutable $date): bool => $date?->greaterThanOrEqualTo($sent) === true)->sort()->values();
        $last = $dates->last();

        return $last !== null && $dates->first()->diffInDays($last) <= 7 && $sent->diffInDays($last) < self::RETURN_DAYS ? $last : null;
    }

    // What the person wrote, on one line and without the email quoted below it, whose dates are ours.
    private function ownText(): string
    {
        $html = Str::before(preg_replace('/<(style|script)\b.*?<\/\1>/is', '', (string) $this->bodyHtml) ?? '', '<blockquote');
        $text = filled($this->bodyText) ? $this->bodyText : html_entity_decode(strip_tags(preg_replace('/<(?:br|\/p|\/div)\b/i', "\n$0", $html) ?? ''));
        $own = preg_split('/^\s*(?:>|On\b[^\n]{5,200}(?:\n[^\n]{0,200})?wrote:|-{2,}\s*(?:Original|Forwarded) Message|From:\s|_{10,})/imu', $text, 2);

        return Str::squish(Str::limit($own[0] ?? '', 5000, ''));
    }
}
