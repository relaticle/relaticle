<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use Relaticle\Sequences\Models\Enrollment;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapName(SnakeCaseMapper::class)]
final class Step extends Data
{
    public const array ICONS = [
        'email' => 'lucide-mail', 'task' => 'lucide-square-check',
        'note' => 'lucide-sticky-note', 'update' => 'lucide-square-pen',
    ];

    /** @var list<string> */
    public const array RECORD_KINDS = ['note', 'update'];

    /** @var list<string> */
    public const array ENTITIES = ['company', 'people', 'opportunity'];

    public const array POLICIES = ['expire', 'ask', 'required'];

    public const array UNITS = ['calendar', 'business'];

    public const array MODES = ['reminder', 'draft', 'automatic'];

    public const int BODY_MAX_LENGTH = 20000;

    /**
     * @param  list<array{path: string, id: string}>  $variables
     * @param  array{name?: string, custom_attributes?: array<string, mixed>}  $changes
     * @param  list<array{path: string, name: string, size: int}>  $attachments
     * @param  list<array{id: string, instruction: string, length: string}>  $prompts
     */
    public function __construct(
        public readonly string $id,
        public readonly string $kind,
        public readonly string $title,
        public readonly int $gap = 0,
        public readonly string $unit = 'calendar',
        public readonly string $mode = 'reminder',
        public readonly string $policy = 'expire',
        public readonly ?string $assigneeId = null,
        public readonly string $notes = '',
        public readonly string $subject = '',
        public readonly string $body = '',
        public readonly array $variables = [],
        public readonly ?string $entity = null,
        public readonly array $changes = [],
        public readonly array $attachments = [],
        public readonly array $prompts = [],
    ) {}

    public static function writesRecord(?string $kind): bool
    {
        return in_array($kind, self::RECORD_KINDS, true);
    }

    public function isRecordStep(): bool
    {
        return self::writesRecord($this->kind);
    }

    /** @return list<string> */
    public function changedFields(): array
    {
        $codes = array_keys($this->changes['custom_attributes'] ?? []);

        return [...(array_key_exists('name', $this->changes) ? ['name'] : []), ...array_map(static fn (string|int $code): string => "custom_attributes.$code", $codes)];
    }

    public function isUnattended(): bool
    {
        return $this->mode !== 'reminder';
    }

    public function label(): string
    {
        return self::describe($this->kind, $this->mode);
    }

    public static function describe(string $kind, string $mode = 'reminder'): string
    {
        return match (true) {
            self::writesRecord($kind) => __("sequences::editor.{$kind}_step"),
            $mode === 'reminder' => __("sequences::editor.{$kind}_reminder"),
            default => __("sequences::authority.email_$mode"),
        };
    }

    // What happens to a step nobody did depends on the step after it: null when it is the last one. Only a reminder can close.
    public static function describePolicy(string $policy, string $mode, ?string $nextMode): string
    {
        return __('sequences::editor.'.match (true) {
            $policy !== 'expire' => $policy,
            $mode !== 'reminder', $nextMode === 'automatic' => 'expire_waits',
            $nextMode === null => 'expire_last',
            default => 'expire',
        }, ['days' => Enrollment::LISTEN_DAYS]);
    }

    public static function describeWait(int $gap, string $unit): string
    {
        return $gap === 0
            ? __('sequences::editor.starts').' '.__('sequences::editor.right_away')
            : __('sequences::editor.wait').' '.$gap.' '.trans_choice("sequences::editor.$unit", $gap);
    }

    /**
     * @param  array<string, string>  $texts
     * @return list<array{id: string, instruction: string, length: string}> the AI blocks of the text that nothing is written for yet
     */
    public function unwritten(array $texts): array
    {
        $paths = Variable::paths($this);

        return array_values(array_filter($this->prompts, static fn (array $prompt): bool => ! isset($texts[$prompt['id']]) && in_array("ai.{$prompt['id']}", $paths, true)));
    }

    public function canExpire(): bool
    {
        return $this->mode === 'reminder' && $this->policy === 'expire';
    }

    /** @return list<string> */
    public function outcomes(): array
    {
        if ($this->mode !== 'reminder') {
            return [];
        }

        $choices = match ($this->kind) {
            'email' => ['sent'],
            'task' => ['completed'],
            default => [],
        };

        return ! $choices || $this->policy === 'required' ? $choices : [...$choices, 'skipped'];
    }
}
