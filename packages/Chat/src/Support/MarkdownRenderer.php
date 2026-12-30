<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;
use League\CommonMark\MarkdownConverter;

final readonly class MarkdownRenderer
{
    private MarkdownConverter $converter;

    public function __construct()
    {
        // GFM with a <br> per soft break is what marked parses with `gfm` and `breaks`
        // in resources/js/chat.js, so a reply reads the same streamed and reloaded.
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br />\n"],
        ]);

        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        // Above the core LinkRenderer (priority 0): a `/r/` citation becomes a
        // record chip, everything else falls through to it untouched.
        $environment->addRenderer(Link::class, new RecordChipRenderer, 10);

        // A reply can quote text an outside sender wrote, and a browser fetches an
        // image URL, with whatever it carries, the moment the reply is painted.
        $environment->addRenderer(Image::class, new ImageAltTextRenderer, 10);
        $environment->addRenderer(TaskListItemMarker::class, new TaskMarkerRenderer, 10);

        $this->converter = new MarkdownConverter($environment);
    }

    public function render(string $markdown): string
    {
        $html = $this->converter->convert($this->normalize($markdown))->getContent();

        return $this->wrapTables($html);
    }

    /** Keep character-identical with wrapTables in resources/js/chat.js. */
    private function wrapTables(string $html): string
    {
        if (! str_contains($html, '<table>')) {
            return $html;
        }

        return str_replace(
            ['<table>', '</table>'],
            ['<div class="chat-md-table overflow-x-auto" tabindex="0" role="region"><table>', '</table></div>'],
            $html,
        );
    }

    /** Keep this normalization aligned with window.renderMarkdown. */
    private function normalize(string $markdown): string
    {
        $markdown = (string) preg_replace('/^[ \t]*(\{\{block:\d+\}\})[ \t]*$/m', "\n$1\n", $markdown);

        $markdown = (string) preg_replace('/\[([^\]]+)\]\(null\)/', '$1', $markdown);

        return (string) preg_replace('/(^|\n\n)([ \t]*\d+)\.[ \t]*(?=\n\n|\n?$)/', '$1$2\\\\.', $markdown);
    }
}
