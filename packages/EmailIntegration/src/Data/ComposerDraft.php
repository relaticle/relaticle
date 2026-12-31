<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Enums\EmailCreationSource;
use Relaticle\EmailIntegration\Services\ComposerRecipients;
use Spatie\LaravelData\Data;

/**
 * One email while it is written. It comes back from the browser, so every reader checks an id in it against the
 * member's own mailboxes, drafts and records.
 *
 * @phpstan-import-type MassRecipient from ComposerRecipients
 *
 * @phpstan-type SavedFile array{id: string, filename: string, size: int}
 */
final class ComposerDraft extends Data
{
    public const array REPLY_MODES = ['reply', 'reply_all', 'forward'];

    /**
     * @param  list<string>  $to
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  list<MassRecipient>  $massRecipients
     * @param  list<SavedFile>  $savedAttachments
     * @param  list<string>  $prefilledTo
     */
    public function __construct(
        public ?string $draftId = null,
        public ?string $accountId = null,
        public ?string $signatureId = null,
        public ?string $sourceEmailId = null,
        public ?string $replyMode = null,
        public ?string $linkRecordType = null,
        public ?string $linkRecordId = null,
        public array $to = [],
        public array $cc = [],
        public array $bcc = [],
        public bool $isMassSend = false,
        public array $massRecipients = [],
        public ?string $subject = null,
        public string $bodyHtml = '',
        public array $savedAttachments = [],
        public array $prefilledTo = [],
        public ?string $prefilledSubject = null,
    ) {}

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $texts = array_fill_keys(['to.*', 'cc.*', 'bcc.*', 'prefilledTo.*', 'massRecipients.*.personId', 'massRecipients.*.email', 'massRecipients.*.name', 'savedAttachments.*.id', 'savedAttachments.*.filename'], ['required', 'string', 'max:320']);

        return [
            ...array_fill_keys(['to', 'cc', 'bcc', 'massRecipients', 'savedAttachments', 'prefilledTo'], ['list']),
            ...$texts,
            'savedAttachments.*.size' => ['required', 'integer', 'min:0'],
            'replyMode' => ['nullable', Rule::in(self::REPLY_MODES)],
            'bodyHtml' => ['nullable', 'string'],
        ];
    }

    public function creationSource(): EmailCreationSource
    {
        if ($this->isMassSend) {
            return EmailCreationSource::MASS_SEND;
        }

        return match ($this->replyMode) {
            'reply' => EmailCreationSource::REPLY,
            'reply_all' => EmailCreationSource::REPLY_ALL,
            'forward' => EmailCreationSource::FORWARD,
            default => EmailCreationSource::COMPOSE,
        };
    }

    public function savedBytes(): int
    {
        return array_sum(array_column($this->savedAttachments, 'size'));
    }

    /**
     * @return list<string>
     */
    public function massAddresses(): array
    {
        return array_column($this->massRecipients, 'email');
    }

    /**
     * @return list<string>
     */
    public function savedFileIds(): array
    {
        return array_column($this->savedAttachments, 'id');
    }
}
