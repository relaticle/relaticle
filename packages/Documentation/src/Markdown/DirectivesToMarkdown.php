<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Attributes\Util\AttributesHelper;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Node;
use League\CommonMark\Parser\MarkdownParser;

final readonly class DirectivesToMarkdown
{
    private MarkdownParser $parser;

    public function __construct()
    {
        $environment = new Environment;
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);
        $environment->addExtension(new DirectiveExtension);

        $this->parser = new MarkdownParser($environment);
    }

    public function __invoke(string $markdown): string
    {
        if (! str_contains($markdown, ':::') && stripos($markdown, '[!') === false) {
            return $markdown;
        }

        $lines = array_map(fn (string $line): array => [$line], explode("\n", $markdown));

        $directives = array_filter(
            iterator_to_array($this->parser->parse($markdown)->iterator(), false),
            fn (Node $node): bool => $node instanceof Directive,
        );

        // Innermost first, so an outer callout quotes the lines its children already rewrote.
        foreach (array_reverse($directives) as $directive) {
            $this->rewrite($directive, $lines);
        }

        return implode("\n", array_merge(...$lines));
    }

    /** @param  list<list<string>>  $lines */
    private function rewrite(Directive $node, array &$lines): void
    {
        $start = (int) $node->getStartLine() - 1;
        $outer = (string) strstr($lines[$start][0], ':', true);

        if ($node->isCallout()) {
            $this->callout($node, $lines);

            return;
        }

        $opener = match ($node->name) {
            'tab' => $this->heading($outer, $node->attribute('title')),
            'card' => $this->card($node, $outer, $lines),
            default => [],
        };
        $lines[$start] = $opener;

        if ($node->name === 'code-group') {
            $this->codeGroup($node, $outer, $lines);
        }

        $this->removeCloser($node, $lines);
    }

    /** @param  list<list<string>>  $lines */
    private function callout(Directive $node, array &$lines): void
    {
        $start = (int) $node->getStartLine() - 1;
        $outer = (string) strstr($lines[$start][0], $node->alert ? '[' : ':', true);
        $quote = $node->alert ? $outer : $outer.'> ';

        if (! $node->alert) {
            for ($index = $start + 1; $index <= $this->lastContentLine($node); $index++) {
                $lines[$index] = array_map(fn (string $line): string => $this->quoted($line, $outer), $lines[$index]);
            }

            $this->removeCloser($node, $lines);
        }

        $label = '**'.$node->label().':**';
        $first = $node->firstChild();

        if (! $first instanceof Paragraph) {
            $lines[$start] = [$quote.$label, rtrim($quote)];

            return;
        }

        $index = (int) $first->getStartLine() - 1;
        $lines[$index][0] = $quote.$label.' '.ltrim(substr($lines[$index][0], strlen(rtrim($quote))));
        $lines[$start] = [];
    }

    private function quoted(string $line, string $outer): string
    {
        $rest = substr($line, strlen($outer));

        return $rest === '' ? rtrim($outer.'> ') : substr($line, 0, strlen($outer)).'> '.$rest;
    }

    /** @return list<string> */
    private function heading(string $outer, string $title): array
    {
        return $title === '' ? [] : ["{$outer}#### {$title}", rtrim($outer)];
    }

    /** @param  list<list<string>>  $lines */
    private function codeGroup(Directive $node, string $outer, array &$lines): void
    {
        foreach ($node->children() as $child) {
            if ($child instanceof FencedCode) {
                $index = (int) $child->getStartLine() - 1;
                $lines[$index] = [...$this->heading($outer, Directive::codeTitle($child)), ...$lines[$index]];
            }
        }
    }

    /**
     * @param  list<list<string>>  $lines
     * @return list<string>
     */
    private function card(Directive $node, string $outer, array &$lines): array
    {
        $title = str_replace(['[', ']'], ['\[', '\]'], $node->attribute('title'));
        $href = AttributesHelper::filterAttributes(['href' => $node->attribute('href')], [], false)['href'] ?? '';
        $item = $outer.(is_string($href) && $href !== '' ? "- [{$title}]({$href})" : "- {$title}");
        $children = [...$node->children()];

        if ($children === [] || array_filter($children, fn (Node $child): bool => ! $child instanceof Paragraph) !== []) {
            return [$item];
        }

        $text = [];

        for ($index = (int) $node->getStartLine(); $index <= $this->lastContentLine($node); $index++) {
            $text = [...$text, ...array_map(trim(...), $lines[$index])];
            $lines[$index] = [];
        }

        return [$item.': '.implode(' ', array_filter($text, fn (string $line): bool => $line !== ''))];
    }

    private function lastContentLine(Directive $node): int
    {
        return (int) $node->getEndLine() - ($node->closed ? 2 : 1);
    }

    /** @param  list<list<string>>  $lines */
    private function removeCloser(Directive $node, array &$lines): void
    {
        if ($node->closed && ! $node->alert) {
            $lines[(int) $node->getEndLine() - 1] = [];
        }
    }
}
