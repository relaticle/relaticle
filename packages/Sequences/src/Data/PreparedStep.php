<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use DOMDocument;
use Illuminate\Support\Str;

final readonly class PreparedStep
{
    /** Outlook did not name the conversation of the last email in time. */
    public const string NEW_UNNAMED = 'new_unnamed';

    /** The last email left another mailbox or is gone. */
    public const string NEW_UNAVAILABLE = 'new_unavailable';

    /**
     * @param  array<string, array{value: mixed, text: ?string}>  $values
     * @param  array<string, array{field: ?string, approved: ?string, current: ?string, value: mixed}>  $changes
     * @param  list<array{state: string, path: string, field: ?string, number: ?int}>  $reasons
     * @param  list<string>  $pending
     * @param  array<string, array{value: mixed, text: ?string}>  $accepted
     * @param  list<array{path: string, name: string, size: int}>  $attachments
     * @param  list<string>  $unwritten  the instructions of the AI texts that are not written yet
     * @param  string  $ending  the signature and the unsubscribe footer the body closes with
     * @param  array{subject: ?string, body: string}|null  $edit  what the sender wrote for this run in place of the text of the step
     */
    public function __construct(
        public string $stepId,
        public string $subject = '',
        public string $body = '',
        public array $values = [],
        public array $changes = [],
        public array $reasons = [],
        public array $pending = [],
        public ?string $revision = null,
        public array $accepted = [],
        public ?string $preparedAt = null,
        public string $subjectPreview = '',
        public string $bodyPreview = '',
        public ?string $reviewedBy = null,
        public ?string $reviewedAt = null,
        public string $ending = '',
        public ?string $replyTo = null,
        public bool $borrowed = false,
        public ?string $newConversation = null,
        public array $attachments = [],
        public array $unwritten = [],
        public ?array $edit = null,
    ) {}

    /** @param  array<string, array{value: mixed, text: ?string, state: string, field: ?string, number: ?int, protected: bool, fallback: bool}>  $values */
    public static function render(Step $step, array $values): self
    {
        $reasons = $pending = $unwritten = [];
        $fill = static function (string $template, bool $html, bool $marked) use ($values, &$reasons, &$pending, &$unwritten): string {
            return (string) preg_replace_callback(Variable::TOKEN, static function (array $match) use ($values, $html, $marked, &$reasons, &$pending, &$unwritten): string {
                $value = $values[$match[1]] ?? ['text' => null, 'state' => 'removed', 'field' => null, 'number' => null, 'fallback' => true];
                $fallback = $value['fallback'] ? trim($match[2] ?? '') : '';
                $text = $value['text'] === null ? null : self::inserted($value['text'], $html || $marked, $html);
                if ($value['state'] === 'unwritten') {
                    $unwritten[$match[1]] = (string) $value['field'];
                } elseif ($value['state'] === 'future') {
                    $pending[$match[1]] = $match[1];
                } elseif ($text === null && $fallback === '') {
                    $reasons[$match[1]] = ['state' => $value['state'], 'path' => $match[1], 'field' => $value['field'], 'number' => $value['number']];
                }
                $shown = $text ?? $fallback;
                if (! $marked) {
                    return $shown;
                }
                $state = match (true) {
                    in_array($value['state'], ['future', 'unwritten'], true) => $value['state'],
                    $text !== null => 'ok',
                    $fallback !== '' => 'fallback',
                    default => 'missing',
                };

                $label = e(Variable::describe($match[1], $value['field'], $value['number']));

                return '<span class="sequence-value" data-value="'.e($match[1]).'" data-state="'.$state.'" title="'.$label.'">'.($shown !== '' ? $shown : $label).'</span>';
            }, $template);
        };
        $body = static fn (bool $marked): string => implode('', array_map(
            static fn (string $part): string => str_starts_with($part, '<') ? $part : $fill($part, true, $marked),
            preg_split('/(<[^>]*>)/', $step->body, flags: PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [],
        ));
        $protected = array_filter($values, static fn (array $value): bool => $value['protected']);

        return new self(
            $step->id, Str::squish($fill($step->subject, false, false)), $body(false),
            array_map(static fn (array $value): array => ['value' => $value['value'], 'text' => $value['text']], $protected),
            reasons: array_values($reasons), pending: array_values($pending),
            subjectPreview: $fill(e($step->subject), false, true), bodyPreview: $body(true), attachments: $step->attachments, unwritten: array_values($unwritten),
        );
    }

    /** @param  array<string, mixed>  $stored */
    public static function fromArray(string $stepId, array $stored): self
    {
        return new self($stepId, (string) ($stored['subject'] ?? ''), (string) ($stored['body'] ?? ''), $stored['values'] ?? [],
            $stored['changes'] ?? [], $stored['reasons'] ?? [], revision: $stored['revision'] ?? null,
            accepted: $stored['accepted'] ?? [], preparedAt: $stored['prepared_at'] ?? null,
            reviewedBy: $stored['reviewed_by'] ?? null, reviewedAt: $stored['reviewed_at'] ?? null, ending: $stored['ending'] ?? '',
            replyTo: $stored['reply_to'] ?? null, borrowed: ($stored['borrowed'] ?? false) === true, newConversation: $stored['new_conversation'] ?? null, attachments: $stored['attachments'] ?? [], edit: $stored['edit'] ?? null);
    }

    // The unsubscribe link acts for the recipient, so a member who reads the message gets its text without the address.
    public function bodyForMember(): string
    {
        return self::withoutLink($this->body);
    }

    public function endingForMember(): string
    {
        return self::withoutLink($this->ending);
    }

    public function text(): string
    {
        return substr($this->body, 0, strlen($this->body) - strlen($this->ending));
    }

    public function held(): bool
    {
        return $this->changes !== [] || $this->reasons !== [];
    }

    public function blockKey(): string
    {
        return 'blocked:'.($this->changes === [] ? 'values' : 'review').':'.Str::ulid();
    }

    public function newConversationText(): ?string
    {
        return $this->newConversation === null ? null : (string) __("sequences::mail.$this->newConversation");
    }

    /** @return list<string> */
    public function changedPaths(): array
    {
        return array_keys($this->changes);
    }

    /** @return array<string, array{label: string, approved: ?string, current: ?string}> */
    public function changeTexts(): array
    {
        $texts = [];
        foreach ($this->changes as $path => $change) {
            $texts[$path] = ['label' => Variable::describe($path, $change['field']), 'approved' => $change['approved'], 'current' => $change['current']];
        }

        return $texts;
    }

    /** @return list<string> */
    public function reasonTexts(): array
    {
        return array_map(static fn (array $reason): string => __('sequences::variables.'.$reason['state'], [
            'field' => Variable::describe($reason['path'], $reason['field'], $reason['number']),
        ]), $this->reasons);
    }

    // The outbox stores a body with images after one pass through an HTML parser, and an embedded image under a
    // new content id. Everything else in the stored body is the prepared body, character for character.
    public function isBody(string $stored): bool
    {
        return $this->parsed($stored) === $this->parsed($this->body);
    }

    private function parsed(string $html): string
    {
        if (! str_contains($html, '<img')) {
            return $html;
        }
        $document = new DOMDocument;
        $errors = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($errors);
        foreach ($document->getElementsByTagName('img') as $image) {
            if ($image->hasAttribute('data-id') || preg_match('/^(cid:|data:image\/)/i', trim($image->getAttribute('src'))) === 1) {
                $image->removeAttribute('data-id');
                $image->removeAttribute('src');
                $image->setAttribute('src', 'cid:');
            }
        }

        return (string) $document->saveHTML();
    }

    public function digest(): string
    {
        return hash('sha256', json_encode([$this->stepId, $this->subject, $this->body, $this->values, $this->replyTo, ...array_filter([$this->attachments])], JSON_THROW_ON_ERROR));
    }

    public function hold(): ?string
    {
        if (! $this->held()) {
            return null;
        }
        $changes = array_map(static fn (array $change): array => [$change['approved'], $change['current']], $this->changes);
        ksort($changes);

        return hash('sha256', json_encode([$this->stepId, $changes, $this->reasons], JSON_THROW_ON_ERROR));
    }

    public function message(StepFiles $files): string
    {
        $subject = $this->subject === '' ? '' : '<p><strong>'.e(__('sequences::variables.subject')).':</strong> '.self::inserted($this->subject, true, false).'</p>';

        $links = array_map(static fn (array $file): string => '<a href="'.e($files->url($file['path'])).'">'.e($file['name']).'</a>', $this->attachments);
        $attached = $links === [] ? '' : '<p><strong>'.e(__('sequences::mail.files')).':</strong> '.implode(', ', $links).'</p>';

        return $subject.$files->shown($this->body).$attached;
    }

    /**
     * @param  array<string, array{field: ?string, approved: ?string, current: ?string, value: mixed}>  $changes
     * @param  list<array{state: string, path: string, field: ?string, number: ?int}>|null  $reasons
     */
    public function withHold(array $changes, ?array $reasons = null): self
    {
        return clone($this, ['changes' => $changes, 'reasons' => $reasons ?? $this->reasons]);
    }

    /** @param  array<string, array{value: mixed, text: ?string}>  $accepted */
    public function reviewed(array $accepted, ?string $by, ?string $at): self
    {
        return clone($this, ['accepted' => $accepted, 'reviewedBy' => $by, 'reviewedAt' => $at]);
    }

    public function withEnding(string $html): self
    {
        return clone($this, ['body' => $this->body.$html, 'ending' => $html]);
    }

    // The words of the sender stand in for the text of the step, also when the step is prepared again.
    /** @param  array{subject: ?string, body: string}  $edit */
    public function edited(array $edit): self
    {
        return clone($this, ['subject' => $edit['subject'] ?? $this->subject, 'body' => $edit['body'].$this->ending, 'edit' => $edit]);
    }

    // An answer carries the subject of the email it answers, because a mailbox keeps only equal subjects in one conversation.
    public function answering(string $emailId, string $subject): self
    {
        $subject = $subject === '' ? $this->subject : Conversation::reply(Str::squish($subject));

        return clone($this, ['replyTo' => $emailId, 'subject' => $subject, 'borrowed' => $subject !== $this->subject]);
    }

    public function withSubject(string $subject): self
    {
        return clone($this, ['subject' => $subject]);
    }

    public function opening(?string $reason): self
    {
        return clone($this, ['subject' => Conversation::opening($this->subject), 'newConversation' => $reason]);
    }

    public function frozen(string $at): self
    {
        return clone($this, ['revision' => $this->digest(), 'preparedAt' => $at, 'changes' => [], 'reasons' => []]);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'revision' => $this->revision, 'subject' => $this->subject, 'body' => $this->body, 'values' => $this->values,
            'prepared_at' => $this->preparedAt, 'changes' => $this->changes, 'reasons' => $this->reasons,
            'hold' => $this->hold(), 'accepted' => $this->accepted, 'reviewed_by' => $this->reviewedBy, 'reviewed_at' => $this->reviewedAt,
            ...array_filter(['ending' => $this->ending, 'edit' => $this->edit, 'reply_to' => $this->replyTo, 'borrowed' => $this->borrowed, 'new_conversation' => $this->newConversation, 'attachments' => $this->attachments]),
        ];
    }

    private static function withoutLink(string $html): string
    {
        return (string) preg_replace('/(<p data-sequence-unsubscribe><a) href="[^"]*"/', '$1', $html);
    }

    private static function inserted(string $text, bool $escaped, bool $multiline): string
    {
        if (! $escaped) {
            return Str::squish($text);
        }
        $safe = strtr(e($multiline ? $text : Str::squish($text)), ['{' => '&#123;', '}' => '&#125;']);

        return $multiline ? nl2br($safe) : $safe;
    }
}
