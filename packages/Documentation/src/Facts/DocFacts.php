<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Facts;

use Closure;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Number;
use InvalidArgumentException;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Parser\MarkdownParser;
use Relaticle\Documentation\Markdown\DirectiveExtension;

final class DocFacts
{
    public const string TOKEN = '/\{\{[ \t]*fact:([a-z0-9_.]+)[ \t]*\}\}/';

    /** @var array<string, Closure(): string> */
    private array $resolvers = [];

    private ?MarkdownParser $parser = null;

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

    public static function fileSize(int $bytes): string
    {
        $size = Number::fileSize($bytes);
        $space = (int) strrpos($size, ' ');
        $unit = substr($size, $space + 1);
        $key = "formats.file_size_units.{$unit}";

        return substr($size, 0, $space).' '.(Lang::has($key) ? __($key) : $unit);
    }

    public function signature(): string
    {
        $values = collect($this->resolvers)
            ->sortKeys()
            ->map(fn (Closure $resolver, string $key): string => $key."\0".$resolver())
            ->implode("\0\0");

        return hash('sha256', $values);
    }

    // Code blocks are skipped, so a page can show token syntax as an example.
    /**
     * @param  list<string>  $lines
     * @return array<int, string>
     */
    private function proseLines(array $lines): array
    {
        $body = implode("\n", $lines);

        if (preg_match(self::TOKEN, $body) !== 1) {
            return [];
        }

        $prose = $lines;

        foreach ($this->parser()->parse($body)->iterator() as $node) {
            if (! $node instanceof FencedCode && ! $node instanceof IndentedCode) {
                continue;
            }

            for ($line = (int) $node->getStartLine(); $line <= (int) $node->getEndLine(); $line++) {
                unset($prose[$line - 1]);
            }
        }

        return $prose;
    }

    private function parser(): MarkdownParser
    {
        if (! $this->parser instanceof MarkdownParser) {
            $environment = new Environment;
            $environment->addExtension(new CommonMarkCoreExtension);
            $environment->addExtension(new TableExtension);
            $environment->addExtension(new DirectiveExtension);

            $this->parser = new MarkdownParser($environment);
        }

        return $this->parser;
    }
}
