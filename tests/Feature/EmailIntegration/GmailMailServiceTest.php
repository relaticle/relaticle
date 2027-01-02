<?php

declare(strict_types=1);

use Google\Service\Exception as GoogleServiceException;
use Google\Service\Gmail;
use Google\Service\Gmail\History;
use Google\Service\Gmail\HistoryLabelAdded;
use Google\Service\Gmail\HistoryLabelRemoved;
use Google\Service\Gmail\HistoryMessageAdded;
use Google\Service\Gmail\ListHistoryResponse;
use Google\Service\Gmail\ListMessagesResponse;
use Google\Service\Gmail\Message;
use Google\Service\Gmail\MessagePart;
use Google\Service\Gmail\MessagePartBody;
use Google\Service\Gmail\MessagePartHeader;
use Google\Service\Gmail\Profile;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Data\FetchedEmailData;
use Relaticle\EmailIntegration\Data\MailDeltaResult;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Exceptions\MailHistoryExpired;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Services\GmailService;
use Relaticle\EmailIntegration\Support\EmailAddressHeaderParser;

mutates(GmailService::class);
mutates(EmailAddressHeaderParser::class);

/**
 * @param  Closure(Message): void  $capture
 */
function fakeGmail(Closure $capture, string|Throwable $deliveredAs = '<replaced@mail.gmail.com>'): Gmail
{
    $messages = Mockery::mock();
    $messages->shouldReceive('send')
        ->once()
        ->andReturnUsing(function (string $userId, Message $message) use ($capture): Message {
            $capture($message);

            return new Message(['id' => 'gmail-id', 'threadId' => 'gmail-thread']);
        });
    $read = $messages->shouldReceive('get')->with('me', 'gmail-id', Mockery::subset(['format' => 'metadata']));
    $deliveredAs instanceof Throwable ? $read->andThrow($deliveredAs) : $read->andReturn(new Message([
        'payload' => new MessagePart(['headers' => [new MessagePartHeader(['name' => 'Message-Id', 'value' => $deliveredAs])]]),
    ]));

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    return $gmail;
}

function decodeRaw(Message $message): string
{
    return base64_decode(strtr($message->getRaw(), '-_', '+/'));
}

/**
 * @param  array<string, mixed>  $data
 */
function sentRaw(array $data): string
{
    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    new GmailService(ConnectedAccount::factory()->make(['email_address' => 'sender@example.com']), $gmail)->sendMessage($data);

    return decodeRaw($captured);
}

function alternativePart(string $raw, string $mimeType): string
{
    expect($raw)->toMatch($pattern = '/Content-Type: '.preg_quote($mimeType, '/').'; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n(.*?)\r\n\r\n--boundary_relaticle/s');

    preg_match($pattern, $raw, $matches);

    return quoted_printable_decode($matches[1]);
}

/**
 * @param  list<string>  $labelIds
 * @param  array<string, string>  $extraHeaders
 */
function fetchGmailMessageFromHeader(string $from, array $labelIds = ['INBOX'], array $extraHeaders = [], string $snippet = 'Hello'): FetchedEmailData
{
    $account = ConnectedAccount::factory()->make();

    $payload = new MessagePart;
    $payload->setMimeType('text/plain');
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<msg@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Hello']),
        new MessagePartHeader(['name' => 'From', 'value' => $from]),
        new MessagePartHeader(['name' => 'To', 'value' => 'Owner <owner@example.test>']),
        ...array_map(
            fn (string $name, string $value): MessagePartHeader => new MessagePartHeader(['name' => $name, 'value' => $value]),
            array_keys($extraHeaders),
            $extraHeaders,
        ),
    ]);
    $payload->setBody(new MessagePartBody([
        'data' => rtrim(strtr(base64_encode('Hello'), '+/', '-_'), '='),
        'size' => 5,
    ]));

    $message = new Message([
        'id' => 'gmail-msg-from',
        'threadId' => 'gmail-thread-from',
        'internalDate' => (string) (now()->timestamp * 1000),
        'labelIds' => $labelIds,
        'snippet' => $snippet,
    ]);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')
        ->once()
        ->with('me', 'gmail-msg-from', ['format' => 'full'])
        ->andReturn($message);

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    return new GmailService($account, $gmail)->fetchMessage('gmail-msg-from');
}

function fetchGmailReport(MessagePart ...$parts): FetchedEmailData
{
    $payload = new MessagePart(['mimeType' => 'multipart/report']);
    $payload->setBody(new MessagePartBody(['size' => 0]));
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<dsn@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Delivery Status Notification (Failure)']),
        new MessagePartHeader(['name' => 'From', 'value' => 'Mail Delivery Subsystem <mailer-daemon@googlemail.com>']),
        new MessagePartHeader(['name' => 'To', 'value' => 'Owner <owner@example.test>']),
        new MessagePartHeader(['name' => 'Content-Type', 'value' => 'multipart/report; report-type=delivery-status']),
    ]);
    $payload->setParts(array_values($parts));

    $message = new Message(['id' => 'gmail-dsn', 'threadId' => 'gmail-thread-dsn', 'internalDate' => (string) (now()->timestamp * 1000), 'labelIds' => ['INBOX'], 'snippet' => 'Address not found']);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')->once()->with('me', 'gmail-dsn', ['format' => 'full'])->andReturn($message);
    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    return new GmailService(ConnectedAccount::factory()->make(), $gmail)->fetchMessage('gmail-dsn');
}

/**
 * @param  array<string, string>  $headers
 */
function gmailPart(string $mimeType, string $body = '', array $headers = [], MessagePart ...$parts): MessagePart
{
    $part = new MessagePart(['mimeType' => $mimeType]);
    $part->setBody(new MessagePartBody(['data' => rtrim(strtr(base64_encode($body), '+/', '-_'), '='), 'size' => strlen($body)]));
    $part->setHeaders(array_map(
        fn (string $name, string $value): MessagePartHeader => new MessagePartHeader(['name' => $name, 'value' => $value]),
        array_keys($headers),
        $headers,
    ));
    $part->setParts(array_values($parts));

    return $part;
}

/**
 * @param  Closure(string, array<string, mixed>): ListHistoryResponse  $responder
 */
function fakeGmailHistory(Closure $responder): Gmail
{
    $history = Mockery::mock();
    $history->shouldReceive('listUsersHistory')
        ->atLeast()
        ->once()
        ->andReturnUsing(fn (string $userId, array $params): ListHistoryResponse => $responder($userId, $params));

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_history = $history;

    return $gmail;
}

function gmailHistoryMessageAdded(string $id): HistoryMessageAdded
{
    $added = new HistoryMessageAdded;
    $added->setMessage(new Message(['id' => $id]));

    return $added;
}

/**
 * @param  list<string>  $labelIds
 */
function gmailHistoryLabelRemoved(string $id, array $labelIds): HistoryLabelRemoved
{
    $change = new HistoryLabelRemoved;
    $change->setMessage(new Message(['id' => $id]));
    $change->setLabelIds($labelIds);

    return $change;
}

/**
 * @param  list<string>  $labelIds
 */
function gmailHistoryLabelAdded(string $id, array $labelIds): HistoryLabelAdded
{
    $change = new HistoryLabelAdded;
    $change->setMessage(new Message(['id' => $id]));
    $change->setLabelIds($labelIds);

    return $change;
}

it('wraps the body and attachment in a multipart/mixed MIME message', function (): void {
    $account = ConnectedAccount::factory()->make([
        'email_address' => 'sender@example.com',
        'display_name' => 'Sender',
    ]);

    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    $result = new GmailService($account, $gmail)->sendMessage([
        'subject' => 'Quarterly report',
        'body_html' => '<p>See attached.</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'attachments' => [[
            'filename' => 'report.pdf',
            'mime_type' => 'application/pdf',
            'content' => 'RAW-PDF-BYTES',
        ]],
    ]);

    $raw = decodeRaw($captured);

    expect($raw)->toContain('Content-Type: multipart/mixed; boundary="mixed_relaticle"')
        ->and($raw)->toContain('Content-Type: multipart/alternative; boundary="boundary_relaticle"')
        ->and($raw)->toContain('Content-Disposition: attachment; filename="report.pdf"')
        ->and($raw)->toContain(chunk_split(base64_encode('RAW-PDF-BYTES')));
});

it('embeds inline cid images in a multipart/related MIME part', function (): void {
    $account = ConnectedAccount::factory()->make([
        'email_address' => 'sender@example.com',
        'display_name' => 'Sender',
    ]);

    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    new GmailService($account, $gmail)->sendMessage([
        'subject' => 'Forwarded with logo',
        'body_html' => '<p><img src="cid:logo@example.test"></p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'attachments' => [[
            'filename' => 'logo.png',
            'mime_type' => 'image/png',
            'content' => 'PNG-BYTES',
            'is_inline' => true,
            'content_id' => 'logo@example.test',
        ]],
    ]);

    $raw = decodeRaw($captured);

    expect($raw)->toContain('Content-Type: multipart/related; boundary="related_relaticle"')
        ->and($raw)->not->toContain('multipart/mixed')
        ->and($raw)->toContain('Content-ID: <logo@example.test>')
        ->and($raw)->toContain('Content-Disposition: inline; filename="logo.png"')
        ->and($raw)->toContain('cid:logo@example.test')
        ->and($raw)->toContain(chunk_split(base64_encode('PNG-BYTES')));
});

it('sends a plain multipart/alternative message when there are no attachments', function (): void {
    $account = ConnectedAccount::factory()->make([
        'email_address' => 'sender@example.com',
        'display_name' => 'Sender',
    ]);

    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    new GmailService($account, $gmail)->sendMessage([
        'subject' => 'No attachment',
        'body_html' => '<p>Body</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
    ]);

    $raw = decodeRaw($captured);

    expect($raw)->toContain('Content-Type: multipart/alternative; boundary="boundary_relaticle"')
        ->and($raw)->not->toContain('multipart/mixed');
});

it('offers a one-click unsubscribe only on mail that carries a link for it', function (): void {
    $data = ['subject' => 'Offer', 'body_html' => '<p>Hi</p>', 'to' => [['email' => 'kai@example.com', 'name' => null]]];
    $headers = Str::before(sentRaw([...$data, 'unsubscribe_url' => 'https://relaticle.test/sequences/unsubscribe/token']), "\r\n\r\n");

    expect(explode("\r\n", $headers))->toContain('List-Unsubscribe: <https://relaticle.test/sequences/unsubscribe/token>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click')
        ->and(sentRaw($data))->not->toContain('List-Unsubscribe');
});

it('sends a plain-text part that keeps paragraphs, lists, links and quotes readable', function (): void {
    $raw = sentRaw([
        'subject' => 'Partner program',
        'body_html' => '<p>Hi Kai,</p><p>I&#039;m Manuk &amp; I build Relaticle.<br>Two things:</p>'
            .'<ul><li><p>Pricing</p></li><li><p>The <a href="https://relaticle.com/docs">setup guide</a></p></li></ul>'
            .'<ol><li>Call</li><li>Demo</li></ol><div>On Monday Kai wrote:</div><div>See you</div>'
            .'<p>Manuk</p><blockquote><p>Can we talk?</p><p>Kai</p></blockquote>',
        'to' => [['email' => 'kai@example.com', 'name' => null]],
    ]);

    expect(alternativePart($raw, 'text/plain'))->toBe(implode("\r\n", [
        'Hi Kai,',
        '',
        "I'm Manuk & I build Relaticle.",
        'Two things:',
        '',
        '- Pricing',
        '- The setup guide (https://relaticle.com/docs)',
        '',
        '1. Call',
        '2. Demo',
        '',
        'On Monday Kai wrote:',
        'See you',
        '',
        'Manuk',
        '',
        '> Can we talk?',
        '>',
        '> Kai',
    ]));
});

it('encodes both alternative parts as quoted-printable within the RFC 5322 line limit', function (): void {
    $paragraph = str_repeat('Grüße aus Görgeshausen, wir melden uns zur Partnerschaft. ', 30);

    $raw = sentRaw([
        'subject' => 'Partnerschaft',
        'body_html' => "<p>{$paragraph}</p>",
        'to' => [['email' => 'kai@example.com', 'name' => null]],
    ]);

    expect(substr_count($raw, "Content-Transfer-Encoding: quoted-printable\r\n"))->toBe(2)
        ->and(max(array_map(strlen(...), explode("\r\n", $raw))))->toBeLessThanOrEqual(76)
        ->and(alternativePart($raw, 'text/html'))->toBe('<p>'.$paragraph.'</p>')
        ->and(alternativePart($raw, 'text/plain'))->toBe(trim($paragraph));
});

it('leaves no unencoded whitespace at the end of an encoded line', function (): void {
    $raw = sentRaw([
        'subject' => 'Trailing space',
        'body_html' => "<p>Hi Kai,</p>\n<p>Thanks</p> ",
        'to' => [['email' => 'kai@example.com', 'name' => null]],
    ]);

    expect($raw)->not->toMatch('/[ \t]\r\n/');
});

it('keeps accented letters in the plain-text part under a UTF-8 locale', function (): void {
    $previousLocale = setlocale(LC_CTYPE, '0');

    if (setlocale(LC_CTYPE, 'en_US.UTF-8', 'C.UTF-8') === false) {
        $this->markTestSkipped('No UTF-8 locale is installed.');
    }

    try {
        $raw = sentRaw([
            'subject' => 'Déjà vu',
            'body_html' => '<p>Voilà, déjà vu à Görgeshausen.</p>',
            'to' => [['email' => 'kai@example.com', 'name' => null]],
        ]);
    } finally {
        setlocale(LC_CTYPE, (string) $previousLocale);
    }

    expect(alternativePart($raw, 'text/plain'))->toBe('Voilà, déjà vu à Görgeshausen.');
});

it('decodes the html entities gmail puts in a message snippet', function (): void {
    $fetched = fetchGmailMessageFromHeader('Kai <kai@example.test>', snippet: 'I&#39;m in &amp; ready, see &lt;agenda&gt;');

    expect($fetched->snippet)->toBe("I'm in & ready, see <agenda>");
});

it('threads a same-mailbox reply with the provider thread id', function (): void {
    $account = ConnectedAccount::factory()->make([
        'email_address' => 'sender@example.com',
        'display_name' => 'Sender',
    ]);

    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    new GmailService($account, $gmail)->sendMessage([
        'subject' => 'Re: Hello',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'in_reply_to' => '<original@example.com>',
        'thread_id' => 'gmail-thread-abc',
    ]);

    expect($captured->getThreadId())->toBe('gmail-thread-abc');
});

it('returns the Message-ID Gmail delivered with, so a later answer names an email the recipient has', function (): void {
    $sent = new GmailService(ConnectedAccount::factory()->make(), fakeGmail(static fn (): null => null))->sendMessage([
        'subject' => 'Quote', 'body_html' => '<p>Hi</p>', 'to' => [['email' => 'recipient@example.com', 'name' => null]], 'rfc_message_id' => '<stamped@example.com>',
    ]);

    expect($sent)->toBe(['provider_message_id' => 'gmail-id', 'thread_id' => 'gmail-thread', 'rfc_message_id' => '<replaced@mail.gmail.com>']);
});

it('keeps an email sent when reading its Message-ID back fails', function (): void {
    $gmail = fakeGmail(static fn (): null => null, new GoogleServiceException('Rate limit exceeded', 429));
    $sent = new GmailService(ConnectedAccount::factory()->make(), $gmail)->sendMessage([
        'subject' => 'Quote', 'body_html' => '<p>Hi</p>', 'to' => [['email' => 'recipient@example.com', 'name' => null]], 'rfc_message_id' => '<stamped@example.com>',
    ]);

    expect($sent)->toBe(['provider_message_id' => 'gmail-id', 'thread_id' => 'gmail-thread', 'rfc_message_id' => '<stamped@example.com>']);
});

it('finds an email it already sent although Gmail replaced its Message-ID', function (): void {
    $this->travelTo('2026-12-25 10:00:00');
    $raw = sentRaw(['subject' => 'Quote', 'body_html' => '<p>Hi</p>', 'to' => [['email' => 'recipient@example.com', 'name' => null]], 'rfc_message_id' => '<stamped@example.com>']);
    $delivered = static fn (string $id, string $headers): Message => new Message(['id' => $id, 'threadId' => "thread-$id", 'payload' => new MessagePart(['headers' => array_map(
        static fn (string $header): MessagePartHeader => new MessagePartHeader(['name' => Str::before($header, ': '), 'value' => Str::after($header, ': ')]),
        ["Message-Id: <$id@mail.gmail.com>", ...array_filter(explode("\r\n", $headers), static fn (string $header): bool => str_starts_with($header, 'X-'))],
    )])]);
    $mailbox = ['by-hand' => $delivered('by-hand', ''), 'later' => $delivered('later', 'X-Relaticle-Message-ID: <other@example.com>'), 'ours' => $delivered('ours', Str::before($raw, "\r\n\r\n"))];
    $messages = Mockery::mock();
    $messages->shouldReceive('listUsersMessages')
        ->with('me', Mockery::subset(['labelIds' => ['SENT'], 'q' => 'to:"recipient@example.com" after:'.now()->subHours(2)->subMinute()->getTimestamp()]))
        ->andReturn(new ListMessagesResponse(['messages' => array_values($mailbox)]));
    $messages->shouldReceive('get')->andReturnUsing(static fn (string $user, string $id): Message => $mailbox[$id]);
    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;
    $service = new GmailService(ConnectedAccount::factory()->make(), $gmail);

    expect($service->findSentMessage('<stamped@example.com>', 'recipient@example.com', now()->subHours(2)))
        ->toBe(['provider_message_id' => 'ours', 'thread_id' => 'thread-ours', 'rfc_message_id' => '<ours@mail.gmail.com>'])
        ->and($service->findSentMessage('<never-sent@example.com>', 'recipient@example.com', now()->subHours(2)))->toBeNull();
});

it('hands over the id it stamped on an email it sent, so the import finds its own row', function (): void {
    expect(fetchGmailMessageFromHeader('Owner <owner@example.test>', ['SENT'], ['X-Relaticle-Message-ID' => '<stamped@example.com>'])->reconciliationMessageId)->toBe('<stamped@example.com>');
});

it('sends a reply without a provider thread id when the thread belongs to another mailbox', function (): void {
    $account = ConnectedAccount::factory()->make([
        'email_address' => 'sender@example.com',
        'display_name' => 'Sender',
    ]);

    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    new GmailService($account, $gmail)->sendMessage([
        'subject' => 'Re: Hello',
        'body_html' => '<p>Reply from another mailbox</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'in_reply_to' => '<original@example.com>',
    ]);

    $raw = decodeRaw($captured);

    expect($captured->getThreadId())->toBeNull()
        ->and($raw)->toContain('In-Reply-To: <original@example.com>');
});

it('strips quotes and newlines from recipient display names to prevent header injection', function (): void {
    $account = ConnectedAccount::factory()->make([
        'email_address' => 'sender@example.com',
        'display_name' => 'Sender',
    ]);

    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    new GmailService($account, $gmail)->sendMessage([
        'subject' => 'Injection attempt',
        'body_html' => '<p>Body</p>',
        'to' => [[
            'email' => 'recipient@example.com',
            'name' => "evil\"\r\nBcc: attacker@example.com",
        ]],
    ]);

    $raw = decodeRaw($captured);

    expect($raw)->toContain('To: "evilBcc: attacker@example.com" <recipient@example.com>')
        ->and($raw)->not->toContain("\r\nBcc: attacker@example.com");
});

it('strips quotes and newlines from attachment filenames to prevent header injection', function (): void {
    $account = ConnectedAccount::factory()->make([
        'email_address' => 'sender@example.com',
        'display_name' => 'Sender',
    ]);

    $captured = null;
    $gmail = fakeGmail(function (Message $message) use (&$captured): void {
        $captured = $message;
    });

    new GmailService($account, $gmail)->sendMessage([
        'subject' => 'Injection attempt',
        'body_html' => '<p>Body</p>',
        'to' => [['email' => 'recipient@example.com', 'name' => null]],
        'attachments' => [[
            'filename' => "evil\"\r\nBcc: attacker@example.com",
            'mime_type' => 'text/plain',
            'content' => 'x',
        ]],
    ]);

    $raw = decodeRaw($captured);

    expect($raw)->toContain('filename="evilBcc: attacker@example.com"')
        ->and($raw)->not->toContain("\r\nBcc: attacker@example.com");
});

it('marks gmail cid image parts as inline instead of downloadable attachments', function (): void {
    $account = ConnectedAccount::factory()->make();

    $imagePart = new MessagePart;
    $imagePart->setFilename('logo.png');
    $imagePart->setMimeType('image/png');
    $imagePart->setHeaders([
        new MessagePartHeader(['name' => 'Content-ID', 'value' => '<logo@example.test>']),
        new MessagePartHeader(['name' => 'Content-Disposition', 'value' => 'inline; filename="logo.png"']),
    ]);
    $imagePart->setBody(new MessagePartBody([
        'attachmentId' => 'image-attachment-id',
        'size' => 1234,
    ]));

    $htmlPart = new MessagePart;
    $htmlPart->setMimeType('text/html');
    $htmlPart->setBody(new MessagePartBody([
        'data' => rtrim(strtr(base64_encode('<p><img src="cid:logo@example.test"></p>'), '+/', '-_'), '='),
        'size' => 43,
    ]));

    $payload = new MessagePart;
    $payload->setMimeType('multipart/related');
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<msg@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Inline image']),
        new MessagePartHeader(['name' => 'From', 'value' => 'Sender <sender@example.test>']),
        new MessagePartHeader(['name' => 'To', 'value' => 'Owner <owner@example.test>']),
    ]);
    $payload->setParts([$htmlPart, $imagePart]);

    $message = new Message([
        'id' => 'gmail-msg-inline',
        'threadId' => 'gmail-thread-inline',
        'internalDate' => (string) (now()->timestamp * 1000),
        'labelIds' => ['INBOX'],
        'snippet' => 'Inline image',
    ]);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')
        ->once()
        ->with('me', 'gmail-msg-inline', ['format' => 'full'])
        ->andReturn($message);

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    $data = new GmailService($account, $gmail)->fetchMessage('gmail-msg-inline');

    expect($data->hasAttachments)->toBeFalse()
        ->and($data->attachments)->toHaveCount(1)
        ->and($data->attachments[0]['filename'])->toBe('logo.png')
        ->and($data->attachments[0]['content_id'])->toBe('logo@example.test')
        ->and($data->attachments[0]['attachment_id'])->toBe('image-attachment-id')
        ->and($data->attachments[0]['is_inline'])->toBeTrue();
});

it('marks body-referenced gmail attachment-disposition cid images inline', function (): void {
    $account = ConnectedAccount::factory()->make();

    $imagePart = new MessagePart;
    $imagePart->setFilename('photo.png');
    $imagePart->setMimeType('image/png');
    $imagePart->setHeaders([
        new MessagePartHeader(['name' => 'Content-ID', 'value' => '<photo@example.test>']),
        new MessagePartHeader(['name' => 'Content-Disposition', 'value' => 'attachment; filename="photo.png"']),
    ]);
    $imagePart->setBody(new MessagePartBody([
        'attachmentId' => 'photo-attachment-id',
        'size' => 1234,
    ]));

    $htmlPart = new MessagePart;
    $htmlPart->setMimeType('text/html');
    $htmlPart->setBody(new MessagePartBody([
        'data' => rtrim(strtr(base64_encode('<p><img src="cid:photo@example.test"></p>'), '+/', '-_'), '='),
        'size' => 44,
    ]));

    $payload = new MessagePart;
    $payload->setMimeType('multipart/related');
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<msg@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Image attachment']),
        new MessagePartHeader(['name' => 'From', 'value' => 'Sender <sender@example.test>']),
        new MessagePartHeader(['name' => 'To', 'value' => 'Owner <owner@example.test>']),
    ]);
    $payload->setParts([$htmlPart, $imagePart]);

    $message = new Message([
        'id' => 'gmail-msg-attachment-image',
        'threadId' => 'gmail-thread-attachment-image',
        'internalDate' => (string) (now()->timestamp * 1000),
        'labelIds' => ['INBOX'],
        'snippet' => 'Image attachment',
    ]);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')
        ->once()
        ->with('me', 'gmail-msg-attachment-image', ['format' => 'full'])
        ->andReturn($message);

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    $data = new GmailService($account, $gmail)->fetchMessage('gmail-msg-attachment-image');

    expect($data->hasAttachments)->toBeFalse()
        ->and($data->attachments)->toHaveCount(1)
        ->and($data->attachments[0]['filename'])->toBe('photo.png')
        ->and($data->attachments[0]['content_id'])->toBe('photo@example.test')
        ->and($data->attachments[0]['attachment_id'])->toBe('photo-attachment-id')
        ->and($data->attachments[0]['is_inline'])->toBeTrue();
});

it('imports a file when the gmail payload itself is the attachment', function (): void {
    $account = ConnectedAccount::factory()->make();

    $payload = new MessagePart;
    $payload->setMimeType('application/pdf');
    $payload->setFilename('invoice.pdf');
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<msg@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Invoice']),
        new MessagePartHeader(['name' => 'From', 'value' => 'Sender <sender@example.test>']),
        new MessagePartHeader(['name' => 'To', 'value' => 'Owner <owner@example.test>']),
        new MessagePartHeader(['name' => 'Content-Disposition', 'value' => 'attachment; filename="invoice.pdf"']),
    ]);
    $payload->setBody(new MessagePartBody([
        'attachmentId' => 'pdf-attachment-id',
        'size' => 2048,
    ]));

    $message = new Message([
        'id' => 'gmail-msg-root-pdf',
        'threadId' => 'gmail-thread-root-pdf',
        'internalDate' => (string) (now()->timestamp * 1000),
        'labelIds' => ['INBOX'],
        'snippet' => 'Invoice',
    ]);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')
        ->once()
        ->with('me', 'gmail-msg-root-pdf', ['format' => 'full'])
        ->andReturn($message);

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    $data = new GmailService($account, $gmail)->fetchMessage('gmail-msg-root-pdf');

    expect($data->hasAttachments)->toBeTrue()
        ->and($data->attachments)->toHaveCount(1)
        ->and($data->attachments[0]['filename'])->toBe('invoice.pdf')
        ->and($data->attachments[0]['mime_type'])->toBe('application/pdf')
        ->and($data->attachments[0]['size'])->toBe(2048)
        ->and($data->attachments[0]['attachment_id'])->toBe('pdf-attachment-id')
        ->and($data->attachments[0]['is_inline'])->toBeFalse();
});

it('keeps a quoted From display name that contains a comma', function (): void {
    $data = fetchGmailMessageFromHeader('"Pashayan, Ilya" <ilya@example.test>');

    $from = collect($data->participants)->firstWhere('role', 'from');

    expect($from)->not->toBeNull()
        ->and($from['email_address'])->toBe('ilya@example.test')
        ->and($from['name'])->toBe('Pashayan, Ilya');
});

it('decodes an RFC 2047 encoded From display name', function (): void {
    $data = fetchGmailMessageFromHeader('=?UTF-8?Q?Ilya_Pashayan?= <ilya@example.test>');

    $from = collect($data->participants)->firstWhere('role', 'from');

    expect($from)->not->toBeNull()
        ->and($from['email_address'])->toBe('ilya@example.test')
        ->and($from['name'])->toBe('Ilya Pashayan');
});

it('drops a From display name that is only the email address', function (): void {
    $data = fetchGmailMessageFromHeader('support@escrow.com <support@escrow.com>');

    $from = collect($data->participants)->firstWhere('role', 'from');

    expect($from)->not->toBeNull()
        ->and($from['email_address'])->toBe('support@escrow.com')
        ->and($from['name'])->toBeNull();
});

it('does not treat a root text payload as an attachment', function (): void {
    $account = ConnectedAccount::factory()->make();

    $payload = new MessagePart;
    $payload->setMimeType('text/plain');
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<msg@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Hello']),
        new MessagePartHeader(['name' => 'From', 'value' => 'Sender <sender@example.test>']),
        new MessagePartHeader(['name' => 'To', 'value' => 'Owner <owner@example.test>']),
    ]);
    $payload->setBody(new MessagePartBody([
        'data' => rtrim(strtr(base64_encode('Hello'), '+/', '-_'), '='),
        'size' => 5,
    ]));

    $message = new Message([
        'id' => 'gmail-msg-plain',
        'threadId' => 'gmail-thread-plain',
        'internalDate' => (string) (now()->timestamp * 1000),
        'labelIds' => ['INBOX'],
        'snippet' => 'Hello',
    ]);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')
        ->once()
        ->with('me', 'gmail-msg-plain', ['format' => 'full'])
        ->andReturn($message);

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    $data = new GmailService($account, $gmail)->fetchMessage('gmail-msg-plain');

    expect($data->hasAttachments)->toBeFalse()
        ->and($data->attachments)->toBe([])
        ->and($data->bodyText)->toBe('Hello');
});

it('keeps unreferenced gmail attachment-disposition cid images downloadable', function (): void {
    $account = ConnectedAccount::factory()->make();

    $imagePart = new MessagePart;
    $imagePart->setFilename('photo.png');
    $imagePart->setMimeType('image/png');
    $imagePart->setHeaders([
        new MessagePartHeader(['name' => 'Content-ID', 'value' => '<photo@example.test>']),
        new MessagePartHeader(['name' => 'Content-Disposition', 'value' => 'attachment; filename="photo.png"']),
    ]);
    $imagePart->setBody(new MessagePartBody([
        'attachmentId' => 'photo-attachment-id',
        'size' => 1234,
    ]));

    $payload = new MessagePart;
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<msg@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Image attachment']),
        new MessagePartHeader(['name' => 'From', 'value' => 'Sender <sender@example.test>']),
        new MessagePartHeader(['name' => 'To', 'value' => 'Owner <owner@example.test>']),
    ]);
    $payload->setParts([$imagePart]);

    $message = new Message([
        'id' => 'gmail-msg-downloadable-image',
        'threadId' => 'gmail-thread-downloadable-image',
        'internalDate' => (string) (now()->timestamp * 1000),
        'labelIds' => ['INBOX'],
        'snippet' => 'Image attachment',
    ]);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')
        ->once()
        ->with('me', 'gmail-msg-downloadable-image', ['format' => 'full'])
        ->andReturn($message);

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    $data = new GmailService($account, $gmail)->fetchMessage('gmail-msg-downloadable-image');

    expect($data->hasAttachments)->toBeTrue()
        ->and($data->attachments)->toHaveCount(1)
        ->and($data->attachments[0]['filename'])->toBe('photo.png')
        ->and($data->attachments[0]['content_id'])->toBe('photo@example.test')
        ->and($data->attachments[0]['attachment_id'])->toBe('photo-attachment-id')
        ->and($data->attachments[0]['is_inline'])->toBeFalse();
});

it('requests gmail history with singular history type enums', function (): void {
    $account = ConnectedAccount::factory()->make();
    $captured = [];

    $history = new History;
    $history->setMessagesAdded([gmailHistoryMessageAdded('msg-new')]);

    $response = new ListHistoryResponse;
    $response->setHistoryId('4000');
    $response->setHistory([$history]);

    $gmail = fakeGmailHistory(function (string $userId, array $params) use (&$captured, $response): ListHistoryResponse {
        $captured[] = ['userId' => $userId, 'params' => $params];

        return $response;
    });

    new GmailService($account, $gmail)->fetchDelta('3891');

    expect($captured)->toHaveCount(1)
        ->and($captured[0]['userId'])->toBe('me')
        ->and($captured[0]['params'])->toBe([
            'startHistoryId' => '3891',
            'historyTypes' => ['messageAdded', 'labelRemoved', 'labelAdded'],
        ]);
});

it('surfaces new, read, and unread message ids from gmail history', function (): void {
    $account = ConnectedAccount::factory()->make();

    $history = new History;
    $history->setMessagesAdded([gmailHistoryMessageAdded('msg-new')]);
    $history->setLabelsRemoved([
        gmailHistoryLabelRemoved('msg-read', ['UNREAD']),
        gmailHistoryLabelRemoved('msg-starred', ['STARRED']),
    ]);
    $history->setLabelsAdded([
        gmailHistoryLabelAdded('msg-unread', ['UNREAD']),
        gmailHistoryLabelAdded('msg-important', ['IMPORTANT']),
    ]);

    $response = new ListHistoryResponse;
    $response->setHistoryId('4000');
    $response->setHistory([$history]);

    $gmail = fakeGmailHistory(fn (): ListHistoryResponse => $response);

    $delta = new GmailService($account, $gmail)->fetchDelta('3891');

    expect($delta->messageIds->all())->toBe(['msg-new'])
        ->and($delta->readMessageIds->all())->toBe(['msg-read'])
        ->and($delta->unreadMessageIds?->all())->toBe(['msg-unread'])
        ->and($delta->newCursor)->toBe('4000');
});

it('keeps only the last unread-label change when a message is marked unread then read in one sync', function (): void {
    $account = ConnectedAccount::factory()->make();

    $markedUnread = new History;
    $markedUnread->setLabelsAdded([gmailHistoryLabelAdded('msg-flip', ['UNREAD'])]);

    $markedRead = new History;
    $markedRead->setLabelsRemoved([gmailHistoryLabelRemoved('msg-flip', ['UNREAD'])]);

    $response = new ListHistoryResponse;
    $response->setHistoryId('4000');
    $response->setHistory([$markedUnread, $markedRead]);

    $gmail = fakeGmailHistory(fn (): ListHistoryResponse => $response);

    $delta = new GmailService($account, $gmail)->fetchDelta('3891');

    expect($delta->readMessageIds->all())->toBe(['msg-flip'])
        ->and($delta->unreadMessageIds?->all())->toBe([]);
});

it('keeps only the last unread-label change when a message is marked read then unread in one sync', function (): void {
    $account = ConnectedAccount::factory()->make();

    $markedRead = new History;
    $markedRead->setLabelsRemoved([gmailHistoryLabelRemoved('msg-flip', ['UNREAD'])]);

    $markedUnread = new History;
    $markedUnread->setLabelsAdded([gmailHistoryLabelAdded('msg-flip', ['UNREAD'])]);

    $response = new ListHistoryResponse;
    $response->setHistoryId('4000');
    $response->setHistory([$markedRead, $markedUnread]);

    $gmail = fakeGmailHistory(fn (): ListHistoryResponse => $response);

    $delta = new GmailService($account, $gmail)->fetchDelta('3891');

    expect($delta->unreadMessageIds?->all())->toBe(['msg-flip'])
        ->and($delta->readMessageIds->all())->toBe([]);
});

it('keeps only the last unread-label change when the flip spans history pages', function (): void {
    $account = ConnectedAccount::factory()->make();

    $firstHistory = new History;
    $firstHistory->setLabelsAdded([gmailHistoryLabelAdded('msg-flip', ['UNREAD'])]);

    $firstPage = new ListHistoryResponse;
    $firstPage->setHistoryId('4100');
    $firstPage->setNextPageToken('page-2');
    $firstPage->setHistory([$firstHistory]);

    $secondHistory = new History;
    $secondHistory->setLabelsRemoved([gmailHistoryLabelRemoved('msg-flip', ['UNREAD'])]);

    $secondPage = new ListHistoryResponse;
    $secondPage->setHistoryId('4100');
    $secondPage->setHistory([$secondHistory]);

    $gmail = fakeGmailHistory(function (string $userId, array $params) use ($firstPage, $secondPage): ListHistoryResponse {
        return isset($params['pageToken']) ? $secondPage : $firstPage;
    });

    $delta = new GmailService($account, $gmail)->fetchDelta('3891');

    expect($delta->readMessageIds->all())->toBe(['msg-flip'])
        ->and($delta->unreadMessageIds?->all())->toBe([]);
});

it('follows gmail history pages until the token is exhausted', function (): void {
    $account = ConnectedAccount::factory()->make();
    $captured = [];

    $firstHistory = new History;
    $firstHistory->setMessagesAdded([gmailHistoryMessageAdded('msg-page-1')]);

    $firstPage = new ListHistoryResponse;
    $firstPage->setHistoryId('4100');
    $firstPage->setNextPageToken('page-2');
    $firstPage->setHistory([$firstHistory]);

    $secondHistory = new History;
    $secondHistory->setMessagesAdded([gmailHistoryMessageAdded('msg-page-2')]);

    $secondPage = new ListHistoryResponse;
    $secondPage->setHistoryId('4100');
    $secondPage->setHistory([$secondHistory]);

    $gmail = fakeGmailHistory(function (string $userId, array $params) use (&$captured, $firstPage, $secondPage): ListHistoryResponse {
        $captured[] = $params;

        return isset($params['pageToken']) ? $secondPage : $firstPage;
    });

    $delta = new GmailService($account, $gmail)->fetchDelta('3891');

    expect($captured)->toHaveCount(2)
        ->and($captured[0])->toBe([
            'startHistoryId' => '3891',
            'historyTypes' => ['messageAdded', 'labelRemoved', 'labelAdded'],
        ])
        ->and($captured[1])->toBe([
            'startHistoryId' => '3891',
            'historyTypes' => ['messageAdded', 'labelRemoved', 'labelAdded'],
            'pageToken' => 'page-2',
        ])
        ->and($delta->messageIds->all())->toBe(['msg-page-1', 'msg-page-2'])
        ->and($delta->newCursor)->toBe('4100');
});

it('requires a full mailbox resync when Gmail history returns 404 for a stale cursor', function (): void {
    $account = ConnectedAccount::factory()->make();

    $history = Mockery::mock();
    $history->shouldReceive('listUsersHistory')
        ->once()
        ->andThrow(new GoogleServiceException('Requested entity was not found.', 404));

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_history = $history;

    expect(fn (): MailDeltaResult => new GmailService($account, $gmail)->fetchDelta('stale-history'))
        ->toThrow(MailHistoryExpired::class);
});

it('does not treat other Gmail history HTTP errors as an expired cursor', function (): void {
    $account = ConnectedAccount::factory()->make();

    $history = Mockery::mock();
    $history->shouldReceive('listUsersHistory')
        ->once()
        ->andThrow(new GoogleServiceException('Backend Error', 500));

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_history = $history;

    expect(fn (): MailDeltaResult => new GmailService($account, $gmail)->fetchDelta('history-1'))
        ->toThrow(GoogleServiceException::class);
});

it('classifies a DRAFT-labeled message as an inbound draft', function (): void {
    $account = ConnectedAccount::factory()->make();

    $payload = new MessagePart;
    $payload->setHeaders([
        new MessagePartHeader(['name' => 'Message-ID', 'value' => '<draft@example.test>']),
        new MessagePartHeader(['name' => 'Subject', 'value' => 'Unsent']),
        new MessagePartHeader(['name' => 'From', 'value' => 'Owner <owner@example.test>']),
        new MessagePartHeader(['name' => 'To', 'value' => 'Prospect <prospect@example.test>']),
    ]);
    $payload->setParts([]);

    $message = new Message([
        'id' => 'gmail-draft-1',
        'threadId' => 'gmail-thread-draft',
        'internalDate' => (string) (now()->timestamp * 1000),
        'labelIds' => ['DRAFT'],
        'snippet' => 'Unsent',
    ]);
    $message->setPayload($payload);

    $messages = Mockery::mock();
    $messages->shouldReceive('get')
        ->once()
        ->with('me', 'gmail-draft-1', ['format' => 'full'])
        ->andReturn($message);

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users_messages = $messages;

    $data = new GmailService($account, $gmail)->fetchMessage('gmail-draft-1');

    expect($data->direction)->toBe(EmailDirection::INBOUND)
        ->and($data->folder)->toBe(EmailFolder::Drafts);
});

it('lists the whole mailbox without drafts and bulk mail, but keeps the last 90 days of Updates where contact forms land', function (): void {
    $this->travelTo('2026-09-09 12:00:00');

    $account = ConnectedAccount::factory()->make();
    $captured = [];

    $profile = new Profile;
    $profile->setHistoryId('1000');

    $users = Mockery::mock();
    $users->shouldReceive('getProfile')->once()->with('me')->andReturn($profile);

    $messages = Mockery::mock();
    $messages->shouldReceive('listUsersMessages')
        ->once()
        ->andReturnUsing(function (string $userId, array $params) use (&$captured): ListMessagesResponse {
            $captured = ['userId' => $userId, 'params' => $params];

            return new ListMessagesResponse;
        });

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users = $users;
    $gmail->users_messages = $messages;

    new GmailService($account, $gmail)->initialBackfill();

    expect($captured['userId'])->toBe('me')
        ->and($captured['params']['q'])->toBe('-in:drafts -category:promotions -category:social -category:forums {-category:updates after:1781179200}');
});

it('keeps the draft exclusion when the initial backfill is date-capped', function (): void {
    $this->travelTo('2026-09-09 12:00:00');

    $account = ConnectedAccount::factory()->make();
    $captured = [];

    $profile = new Profile;
    $profile->setHistoryId('1000');

    $users = Mockery::mock();
    $users->shouldReceive('getProfile')->once()->with('me')->andReturn($profile);

    $messages = Mockery::mock();
    $messages->shouldReceive('listUsersMessages')
        ->once()
        ->andReturnUsing(function (string $userId, array $params) use (&$captured): ListMessagesResponse {
            $captured = $params;

            return new ListMessagesResponse;
        });

    $gmail = Mockery::mock(Gmail::class);
    $gmail->users = $users;
    $gmail->users_messages = $messages;

    new GmailService($account, $gmail)->initialBackfill(30);

    expect($captured['q'])->toBe('-in:drafts -category:promotions -category:social -category:forums {-category:updates after:1781179200} after:1786363200');
});

it('flags mail Gmail filed under a bulk category', function (string $label): void {
    $data = fetchGmailMessageFromHeader('News <news@brand.example>', ['INBOX', $label, 'UNREAD']);

    expect($data->isBulkMail)->toBeTrue();
})->with(['CATEGORY_PROMOTIONS', 'CATEGORY_SOCIAL', 'CATEGORY_FORUMS', 'CATEGORY_UPDATES']);

it('does not flag mail in the primary tab as bulk', function (): void {
    $data = fetchGmailMessageFromHeader('Prospect <prospect@acme.example>', ['INBOX', 'CATEGORY_PERSONAL']);

    expect($data->isBulkMail)->toBeFalse();
});

it('lists every Reply-To address as a reply_to participant', function (): void {
    $data = fetchGmailMessageFromHeader('Forms <noreply@forms.example>', extraHeaders: [
        'Reply-To' => 'support@forms.example, Polly Hammond <polly@5forests.example>',
    ]);

    expect(collect($data->participants)->where('role', 'reply_to')->pluck('email_address')->all())
        ->toBe(['support@forms.example', 'polly@5forests.example']);
});

it('keeps a form notification Gmail filed under a bulk category', function (string $label): void {
    $data = fetchGmailMessageFromHeader('Relaticle <noreply@notifications.relaticle.example>', ['INBOX', $label], [
        'Reply-To' => 'support@relaticle.example, polly@5forests.example',
    ]);

    expect($data->isBulkMail)->toBeFalse();
})->with(['CATEGORY_UPDATES', 'CATEGORY_PROMOTIONS']);

it('flags bulk mail whose Reply-To stays on the sender organisation', function (): void {
    $data = fetchGmailMessageFromHeader('Brand <news@mail.brand.co.uk>', ['INBOX', 'CATEGORY_UPDATES'], [
        'Reply-To' => 'help@brand.co.uk',
    ]);

    expect($data->isBulkMail)->toBeTrue();
});

it('flags a newsletter with a List-Unsubscribe header even when it replies to another domain', function (): void {
    $data = fetchGmailMessageFromHeader('Author <author@newsletters.example>', ['INBOX', 'CATEGORY_UPDATES'], [
        'Reply-To' => 'author@gmail.example',
        'List-Unsubscribe' => '<https://newsletters.example/unsubscribe>',
    ]);

    expect($data->isBulkMail)->toBeTrue();
});

it('hands over the delivery status of a report in either shape the Gmail API returns it', function (Closure $status): void {
    $email = fetchGmailReport(gmailPart('text/plain', 'Address not found'), $status());

    expect($email->automatic)->toBe('report')
        ->and($email->report?->recipients)->toBe([['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.1']]);
})->with([
    'as the body of the status part' => [fn (): MessagePart => gmailPart(
        'message/delivery-status',
        "Reporting-MTA: dns; googlemail.com\r\nArrival-Date: Mon, 04 Jan 2027 09:00:00 +0000\r\n\r\nFinal-Recipient: rfc822; Lee@Northwind.test\r\nAction: failed\r\nStatus: 5.1.1\r\nDiagnostic-Code: smtp; 550-5.1.1 The email account that you tried to reach does not exist.\r\n 550 5.1.1 Check the address.\r\n",
    )],
    'parsed into the headers and body of a child part' => [fn (): MessagePart => gmailPart('message/delivery-status', '', [], gmailPart(
        'text/plain',
        "Final-Recipient: rfc822; Lee@Northwind.test\nAction: failed\nStatus: 5.1.1\n",
        ['Reporting-MTA' => 'dns; googlemail.com', 'Arrival-Date' => 'Mon, 04 Jan 2027 09:00:00 +0000'],
    ))],
    'parsed into the headers of two child parts' => [fn (): MessagePart => gmailPart(
        'message/delivery-status', '', [],
        gmailPart('text/plain', '', ['Reporting-MTA' => 'dns; googlemail.com']),
        gmailPart('text/plain', '', ['Final-Recipient' => 'rfc822; Lee@Northwind.test', 'Action' => 'failed', 'Status' => '5.1.1 (Bad destination mailbox address)']),
    )],
]);

it('hands over no delivery status for a notice that carries none it can read', function (Closure $parts): void {
    $email = fetchGmailReport(...$parts());

    expect($email->automatic)->toBe('report')->and($email->report)->toBeNull();
})->with([
    'no status part' => [fn (): array => [gmailPart('text/plain', 'Address not found')]],
    'a status part without a recipient' => [fn (): array => [gmailPart('message/delivery-status', "Reporting-MTA: dns; googlemail.com\n\nAction: failed\nStatus: 5.0.0\n")]],
    'a status part without a status code' => [fn (): array => [gmailPart('message/delivery-status', "Reporting-MTA: dns; googlemail.com\n\nFinal-Recipient: rfc822; lee@northwind.test\nAction: failed\n")]],
]);
