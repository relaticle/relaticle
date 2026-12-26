<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Illuminate\Support\Str;

final readonly class DeliveryReport
{
    /** @param  list<array{recipient: string, action: string, status: string}>  $recipients */
    public function __construct(public array $recipients) {}

    // RFC 3464 section 2: per-recipient field groups follow the per-message group, each separated by a blank line.
    public static function fromStatus(string $deliveryStatus): ?self
    {
        $recipients = [];
        foreach (preg_split('/\R[ \t]*\R/', trim(str_replace("\r\n", "\n", $deliveryStatus))) ?: [] as $group) {
            $fields = [];
            foreach (preg_split('/\n(?![ \t])/', $group) ?: [] as $line) {
                if (str_contains($line, ':')) {
                    $fields[Str::lower(trim(Str::before($line, ':')))] = trim((string) preg_replace('/\s+/', ' ', Str::after($line, ':')));
                }
            }
            $recipient = $fields['final-recipient'] ?? $fields['original-recipient'] ?? null;
            $status = preg_match('/^[245]\.\d{1,3}\.\d{1,3}/', $fields['status'] ?? '', $match) === 1 ? $match[0] : null;
            if ($recipient === null || $status === null || ! isset($fields['action'])) {
                continue;
            }
            $address = trim(Str::contains($recipient, ';') ? Str::after($recipient, ';') : $recipient, " \t<>");
            if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
                $recipients[] = ['recipient' => Str::lower($address), 'action' => Str::lower(Str::before($fields['action'], ' ')), 'status' => $status];
            }
        }

        return $recipients === [] ? null : new self($recipients);
    }

    public static function fromMime(string $mime): ?self
    {
        $mime = str_replace("\r\n", "\n", $mime);
        if (preg_match('/^content-type:[ \t]*message\/delivery-status/im', $mime, $found, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $at = $found[0][1];
        $headersEnd = strpos($mime, "\n\n", $at);
        if ($headersEnd === false) {
            return null;
        }
        $start = strrpos(substr($mime, 0, $at), "\n--");
        $headers = substr($mime, $start === false ? 0 : $start, $headersEnd - ($start === false ? 0 : $start));
        $rest = substr($mime, $headersEnd + 2);
        $content = preg_match('/^--\S/m', $rest, $boundary, PREG_OFFSET_CAPTURE) === 1 ? substr($rest, 0, $boundary[0][1]) : $rest;
        $body = match (true) {
            preg_match('/^content-transfer-encoding:[ \t]*base64/im', $headers) === 1 => (string) base64_decode($content, true),
            preg_match('/^content-transfer-encoding:[ \t]*quoted-printable/im', $headers) === 1 => quoted_printable_decode($content),
            default => $content,
        };

        return self::fromStatus($body);
    }
}
