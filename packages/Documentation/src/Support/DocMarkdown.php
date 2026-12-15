<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Parser\MarkdownParser;
use Relaticle\Documentation\Markdown\DirectivesToMarkdown;

final readonly class DocMarkdown
{
    // A code span is matched first so a link inside it stays literal. Group 2 is an inline or
    // angle-bracket target's opener or a reference definition's label; group 3 is the path.
    private const string LINK = '/(`+)(?:(?!\1).)+\1|(\]\(<?|^ {0,3}\[[^\]]+\]:[ \t]*<?)(\/(?!\/)[^\s)>]*)/';

    private const string ROOT_RELATIVE = '/\]\(<?\/(?!\/)|^ {0,3}\[[^\]]+\]:[ \t]*<?\/(?!\/)/m';

    private MarkdownParser $parser;

    public function __construct(
        private DocsRepository $repository,
        private DirectivesToMarkdown $directives,
    ) {
        $environment = new Environment;
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new TableExtension);

        $this->parser = new MarkdownParser($environment);
    }

    public function page(DocPage $page): string
    {
        return $this->document($page->area, $page->title, $page->description, $page->body, $page->updated);
    }

    /** @param  Collection<array-key, DocPage>  $pages */
    public function category(DocCategory $category, Collection $pages): string
    {
        $entries = $pages
            ->map(fn (DocPage $page): string => sprintf('- [%s](%s): %s', $page->title, DocUrl::page($page), $page->description))
            ->implode("\n");

        return $this->document($category->area, $category->title, $category->description, rtrim($category->body)."\n\n".$entries);
    }

    public function agentNote(string $area): string
    {
        $mcpUrl = config('documentation.mcp_url');

        return implode("\n", array_filter([
            '> Documentation index: '.DocUrl::llmsTxt($area),
            is_string($mcpUrl) && $mcpUrl !== '' ? '> Docs MCP server: '.$mcpUrl : '',
        ]));
    }

    private function document(string $area, string $title, string $description, string $body, ?CarbonImmutable $updated = null): string
    {
        $body = trim($this->absoluteLinks(($this->directives)($body)));

        return implode("\n\n", array_filter([
            $this->agentNote($area),
            "# {$title}",
            $description,
            $updated instanceof CarbonImmutable ? 'Updated: '.$updated->toDateString() : '',
            $body,
        ], fn (string $part): bool => $part !== ''))."\n";
    }

    private function absoluteLinks(string $markdown): string
    {
        if (preg_match(self::ROOT_RELATIVE, $markdown) !== 1) {
            return $markdown;
        }

        $lines = explode("\n", $markdown);
        $docUrls = $this->localizedDocUrls();

        foreach ($this->proseLines($markdown) as $index) {
            $lines[$index] = (string) preg_replace_callback(
                self::LINK,
                fn (array $match): string => isset($match[3]) ? $match[2].$this->absolute($match[3], $docUrls) : $match[0],
                $lines[$index],
            );
        }

        return implode("\n", $lines);
    }

    /** @param  array<string, true>  $docUrls */
    private function absolute(string $target, array $docUrls): string
    {
        $path = rtrim((string) strtok($target, '?#'), '/');
        $localized = DocUrl::root().DocUrl::localePrefix().$path;

        return isset($docUrls[$localized])
            ? $localized.substr($target, strlen($path))
            : DocUrl::root().$target;
    }

    // Only a link to a docs page follows the reader's locale; /developers/api, for one, is served in English only.
    /** @return array<string, true> */
    private function localizedDocUrls(): array
    {
        if (DocUrl::localePrefix() === '') {
            return [];
        }

        return array_fill_keys([
            DocUrl::area(DocUrl::HELP),
            DocUrl::area(DocUrl::DOCS),
            ...$this->repository->pages()->map(DocUrl::page(...))->values(),
            ...$this->repository->categories()->map(DocUrl::category(...))->values(),
        ], true);
    }

    /** @return list<int> */
    private function proseLines(string $markdown): array
    {
        $prose = array_keys(explode("\n", $markdown));

        foreach ($this->parser->parse($markdown)->iterator() as $node) {
            if ($node instanceof FencedCode || $node instanceof IndentedCode) {
                $prose = array_diff($prose, range((int) $node->getStartLine() - 1, (int) $node->getEndLine() - 1));
            }
        }

        return array_values($prose);
    }
}
