<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

final readonly class Variable
{
    public const string TOKEN = '/\{\{\s*([a-z]+(?:\.[\pL\pM\pN_-]+){1,2})\s*(?:\|([^{}|<>]*))?\}\}/u';

    public const string BRACED = '/\{\{[^{}]*\}\}/';

    public const int FALLBACK_MAX_LENGTH = 100;

    public const string AI_MARK = '✦';

    /** @var list<string> */
    public const array SCOPES = ['recipient', 'record', 'company', 'opportunity', 'sender', 'assignee', 'workspace', 'date', 'step', 'ai'];

    public function __construct(
        public string $path,
        public string $label,
        public bool $protected = false,
        public ?string $attributeId = null,
        public ?string $detail = null,
        public bool $fallback = true,
    ) {}

    public static function describe(string $path, ?string $field = null, ?int $number = null): string
    {
        [$scope, , $part] = [...explode('.', $path), null];
        $name = match (true) {
            $field !== null => $field,
            $scope === 'step' => $number === null ? null : __('sequences::variables.step.'.$part, ['number' => $number]),
            default => __('sequences::variables.'.$path),
        };

        if ($scope === 'ai' && $field !== null) {
            return self::AI_MARK.' '.$field;
        }

        return is_string($name) && $name !== 'sequences::variables.'.$path
            ? __('sequences::variables.scopes.'.$scope).' › '.$name
            : '{{'.$path.'}}';
    }

    public function scope(): string
    {
        return strstr($this->path, '.', before_needle: true) ?: $this->path;
    }

    public function withDetail(string $detail): self
    {
        return clone($this, ['detail' => $detail]);
    }

    /** @return list<array{path: string, fallback: string}> */
    public static function tokens(string $text): array
    {
        preg_match_all(self::TOKEN, $text, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $match): array => ['path' => $match[1], 'fallback' => trim($match[2] ?? '')], $matches);
    }

    /** @param  callable(string): string  $name */
    public static function chips(string $html, callable $name): string
    {
        return (string) preg_replace_callback('/<[^>]*>(*SKIP)(*FAIL)|'.substr(self::TOKEN, 1), static function (array $match) use ($name): string {
            $fallback = trim($match[2] ?? '');

            return '<span class="chat-chip sequence-variable'.(str_starts_with($match[1], 'ai.') ? ' sequence-ai' : '').'">'.e($name($match[1])).($fallback === '' ? '' : ' | '.$fallback).'</span>';
        }, $html);
    }

    /** @return list<string> */
    public static function paths(Step $step): array
    {
        return array_values(array_unique(array_column([...self::tokens($step->subject), ...self::tokens($step->body)], 'path')));
    }

    /** @return array{path: string, label: string, scope: string, protected: bool, detail: ?string, fallback: bool} */
    public function toArray(): array
    {
        return ['path' => $this->path, 'label' => $this->label, 'scope' => $this->scope(), 'protected' => $this->protected, 'detail' => $this->detail, 'fallback' => $this->fallback];
    }
}
