<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Facts;

use Closure;
use InvalidArgumentException;

final class DocFacts
{
    public const string TOKEN = '/\{\{\s*fact:([a-z0-9_.]+)\s*\}\}/';

    /** @var array<string, Closure(): string> */
    private array $resolvers = [];

    /** @param  Closure(): string  $resolver */
    public function define(string $key, Closure $resolver): void
    {
        throw_unless(preg_match('/\A[a-z0-9_.]+\z/', $key) === 1, InvalidArgumentException::class, "Fact key [{$key}] can never appear in a token.");

        $this->resolvers[$key] = $resolver;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->resolvers);
    }

    public function expand(string $body): string
    {
        $lines = explode("\n", $body);

        foreach ($this->proseLines($lines) as $index => $line) {
            $lines[$index] = (string) preg_replace_callback(
                self::TOKEN,
                fn (array $match): string => isset($this->resolvers[$match[1]]) ? ($this->resolvers[$match[1]])() : $match[0],
                $line,
            );
        }

        return implode("\n", $lines);
    }

    /** @return list<string> */
    public function unknownIn(string $body): array
    {
        preg_match_all(self::TOKEN, implode("\n", $this->proseLines(explode("\n", $body))), $matches);

        return array_values(array_unique(array_diff($matches[1], $this->keys())));
    }

    /**
     * @param  list<string>  $header
     * @param  list<list<string>>  $rows
     */
    public static function table(array $header, array $rows): string
    {
        $line = fn (array $cells): string => '|'.implode('|', array_map(
            fn (string $cell): string => $cell === '' ? ' ' : ' '.str_replace('|', '\|', $cell).' ',
            $cells,
        )).'|';

        return implode("\n", [
            $line($header),
            '|'.implode('|', array_fill(0, count($header), '---')).'|',
            ...array_map($line, $rows),
        ]);
    }

    public function signature(): string
    {
        $values = collect($this->resolvers)
            ->sortKeys()
            ->map(fn (Closure $resolver, string $key): string => $key."\0".$resolver())
            ->implode("\0\0");

        return hash('sha256', $values);
    }

    // Fenced code is skipped, so a page can show token syntax as an example.
    /**
     * @param  list<string>  $lines
     * @return array<int, string>
     */
    private function proseLines(array $lines): array
    {
        $prose = [];
        $fence = null;

        foreach ($lines as $index => $line) {
            if ($fence === null && preg_match('/\A {0,3}(`{3,}|~{3,})/', $line, $opening) === 1) {
                $fence = $opening[1];

                continue;
            }

            if ($fence !== null) {
                if (preg_match('/\A {0,3}'.preg_quote($fence[0], '/').'{'.strlen($fence).',}\s*\z/', $line) === 1) {
                    $fence = null;
                }

                continue;
            }

            $prose[$index] = $line;
        }

        return $prose;
    }
}
