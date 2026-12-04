<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Markdown;

use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Block\AbstractBlock;

final class Directive extends AbstractBlock
{
    public const array CALLOUTS = ['note', 'tip', 'warning', 'who'];

    public bool $closed = false;

    /** @param  array<string, mixed>  $attributes */
    public function __construct(
        public readonly string $name,
        public readonly int $colons = 0,
        public readonly array $attributes = [],
        public readonly bool $alert = false,
    ) {
        parent::__construct();
    }

    public function isCallout(): bool
    {
        return in_array($this->name, self::CALLOUTS, true);
    }

    public function label(?string $locale = null): string
    {
        return __("doc-callouts.{$this->name}", [], $locale);
    }

    public function attribute(string $name): string
    {
        $value = $this->attributes[$name] ?? '';

        return is_string($value) ? $value : '';
    }

    public static function codeTitle(FencedCode $code): string
    {
        if (preg_match('/(?:\A|\s)title="([^"]*)"/', (string) $code->getInfo(), $match) === 1) {
            return $match[1];
        }

        return $code->getInfoWords()[0] ?? '';
    }
}
