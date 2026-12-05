<?php

declare(strict_types=1);

use Relaticle\Documentation\Markdown\AlertsToCallouts;
use Relaticle\Documentation\Markdown\Directive;
use Relaticle\Documentation\Markdown\DirectiveExtension;
use Relaticle\Documentation\Markdown\DirectiveParser;
use Relaticle\Documentation\Markdown\DirectiveRenderer;
use Relaticle\Documentation\Markdown\DirectiveStartParser;
use Relaticle\Documentation\Markdown\DirectivesToMarkdown;
use Spatie\LaravelMarkdown\MarkdownRenderer;

mutates(
    AlertsToCallouts::class,
    Directive::class,
    DirectiveExtension::class,
    DirectiveParser::class,
    DirectiveRenderer::class,
    DirectiveStartParser::class,
    DirectivesToMarkdown::class,
);

function directiveHtml(string $markdown): string
{
    return (clone resolve(MarkdownRenderer::class))
        ->cacheStoreName(false)
        ->addExtension(new DirectiveExtension)
        ->toHtml($markdown);
}

function directivesFixture(): string
{
    return <<<'MD'
        :::note
        Read the [guide](/help/start) and run `php artisan about`.
        :::

        :::tip
        Tip body.
        :::

        :::warning
        Warning body.
        :::

        ::::steps
        1. Open settings.
        2. Save.
        ::::

        :::::tabs
        ::::tab{title="Cloud"}
        Cloud body.
        ::::

        ::::tab{title="Self-hosted"}
        :::note
        Needs Docker.
        :::
        ::::
        :::::

        :::code-group
        ```bash title="Install"
        composer install
        ```

        ```php title="Configure"
        config('app.name');
        ```
        :::

        :::card{title="Quickstart" href="/help/getting-started"}
        Set up a workspace.
        :::

        :::card{title="Offline"}
        No link here.
        :::

        :::aside
        Aside body.
        :::
        MD;
}

it('renders each directive to its html structure', function (): void {
    $html = directiveHtml(directivesFixture());

    expect($html)
        ->toContain('<div class="doc-callout doc-callout-note" role="note">')
        ->toContain('<div class="doc-callout doc-callout-tip" role="note">')
        ->toContain('<div class="doc-callout doc-callout-warning" role="note">')
        ->toContain('<p class="doc-callout-label">Note</p>')
        ->toContain('<p class="doc-callout-label">Tip</p>')
        ->toContain('<p class="doc-callout-label">Warning</p>')
        ->toContain("<div class=\"doc-steps\">\n<ol>")
        ->toContain('<div class="doc-tabs">')
        ->toContain("<section class=\"doc-tab\">\n<h4 class=\"doc-tab-title\">Cloud</h4>\n<p>Cloud body.</p>\n</section>")
        ->toContain("<h4 class=\"doc-tab-title\">Self-hosted</h4>\n<div class=\"doc-callout doc-callout-note\" role=\"note\">")
        ->toContain('<div class="doc-code-group">')
        ->toContain("<section class=\"doc-tab\">\n<h4 class=\"doc-tab-title\">Install</h4>\n<pre class=\"phiki")
        ->toContain('<h4 class="doc-tab-title">Configure</h4>')
        ->toContain("<a class=\"doc-card\" href=\"/help/getting-started\">\n<span class=\"doc-card-title\">Quickstart</span>\n<p>Set up a workspace.</p>\n</a>")
        ->toContain("<div class=\"doc-card\">\n<span class=\"doc-card-title\">Offline</span>")
        ->toContain("</div>\n<p>Aside body.</p>")
        ->not->toContain(':::')
        ->not->toContain('aside');
});

it('drops a card link that is not safe', function (): void {
    $html = directiveHtml(":::card{title=\"Bad\" href=\"javascript:alert(1)\"}\nBody.\n:::");

    expect($html)->toContain("<div class=\"doc-card\">\n<span class=\"doc-card-title\">Bad</span>")
        ->not->toContain('javascript:')
        ->and((new DirectivesToMarkdown)(":::card{title=\"Bad\" href=\"javascript:alert(1)\"}\nBody.\n:::"))->toBe('- Bad: Body.');
});

it('escapes titles and drops an unsafe card link', function (): void {
    $html = directiveHtml(<<<'MD'
        :::card{title="<script>x</script>" href="javascript:alert(1)"}
        Body.
        :::

        ::::tabs
        :::tab{title="<b>Tab</b>"}
        Tab body.
        :::
        ::::

        :::code-group
        ```bash title="<b>Code</b>"
        ls
        ```
        :::
        MD);

    expect($html)->toContain("<div class=\"doc-card\">\n<span class=\"doc-card-title\">&lt;script&gt;x&lt;/script&gt;</span>")
        ->toContain('<h4 class="doc-tab-title">&lt;b&gt;Tab&lt;/b&gt;</h4>')
        ->toContain('<h4 class="doc-tab-title">&lt;b&gt;Code&lt;/b&gt;</h4>')
        ->not->toContain('<script>')
        ->not->toContain('<b>')
        ->not->toContain('href=')
        ->not->toContain('<a class="doc-card"');
});

it('renders markdown inside a directive', function (): void {
    $html = directiveHtml(":::note\nRead the [guide](/help/start) and run `php artisan about`.\n:::");

    expect($html)->toContain('<p class="doc-callout-label">Note</p>')
        ->toContain('<a href="/help/start">guide</a>')
        ->toContain('<code>php artisan about</code>');
});

it('labels a callout in the reader\'s language', function (): void {
    app()->setLocale('de');

    expect(directiveHtml(":::warning\nAchtung.\n:::"))->toContain('<p class="doc-callout-label">Warnung</p>')
        ->and((new DirectivesToMarkdown)(":::tip\nKurz.\n:::"))->toBe('> **Tipp:** Kurz.');
});

it('renders a who callout and its plain form', function (): void {
    $markdown = ":::who\nOwners and admins can do this.\n:::";

    expect(directiveHtml($markdown))
        ->toContain("<div class=\"doc-callout doc-callout-who\" role=\"note\">\n<p class=\"doc-callout-label\">Who can use this</p>\n<p>Owners and admins can do this.</p>\n</div>")
        ->and((new DirectivesToMarkdown)($markdown))->toBe('> **Who can use this:** Owners and admins can do this.')
        ->and((new DirectivesToMarkdown)("- :::who\n  Owners only.\n  :::"))->toBe('- > **Who can use this:** Owners only.');
});

it('turns github alerts into callouts', function (): void {
    $markdown = "> [!NOTE]\n> Alert body.\n\n> [!tip]\n> Lower case.\n\n> [!WARNING]\n> - Careful.\n\n> [!CAUTION]\n> Stays a quote.";
    $html = directiveHtml($markdown);

    expect($html)
        ->toContain("<div class=\"doc-callout doc-callout-note\" role=\"note\">\n<p class=\"doc-callout-label\">Note</p>\n<p>Alert body.</p>\n</div>")
        ->toContain("<p class=\"doc-callout-label\">Tip</p>\n<p>Lower case.</p>")
        ->toContain("<p class=\"doc-callout-label\">Warning</p>\n<ul>")
        ->toContain("<blockquote>\n<p>[!CAUTION]")
        ->and((new DirectivesToMarkdown)("> [!NOTE]\nBody."))->toBe('> **Note:** Body.')
        ->and((new DirectivesToMarkdown)("> [!NOTE]\n > Body."))->toBe('> **Note:** Body.')
        ->and($html)
        ->not->toContain('[!NOTE]')
        ->and(substr_count($html, '<blockquote>'))->toBe(1)
        ->and((new DirectivesToMarkdown)($markdown))
        ->toBe("> **Note:** Alert body.\n\n> **Tip:** Lower case.\n\n> **Warning:**\n>\n> - Careful.\n\n> [!CAUTION]\n> Stays a quote.");
});

it('leaves directive and fact syntax inside fenced code literal', function (): void {
    $fence = "```text\n:::note\n{{ fact:api.limits }}\n:::\n```";
    $markdown = "::::note\nOutside.\n\n{$fence}\n::::\n\n{$fence}";
    $html = directiveHtml($markdown);

    expect(substr_count($html, 'doc-callout-note'))->toBe(1)
        ->and(substr_count(strip_tags($html), ':::note'))->toBe(2)
        ->and(substr_count(strip_tags($html), '{{ fact:api.limits }}'))->toBe(2)
        ->and((new DirectivesToMarkdown)($markdown))->toEndWith("\n\n{$fence}")
        ->and((new DirectivesToMarkdown)("Intro.\n\n{$fence}"))->toBe("Intro.\n\n{$fence}");
});

it('closes a three-colon directive only at its real closer when a fence holds a colon line', function (): void {
    $markdown = ":::note\n```text\n:::\n```\nAfter.\n:::\n```text\n:::\n```";
    $html = directiveHtml($markdown);

    expect($html)->toMatch('/<pre class="phiki[^>]*>.*:::.*<\/pre>\s*<p>After\.<\/p>\s*<\/div>\s*<pre/s')
        ->and(substr_count($html, 'doc-callout-note'))->toBe(1)
        ->and((new DirectivesToMarkdown)($markdown))->toBe("> **Note:**\n>\n> ```text\n> :::\n> ```\n> After.\n\n```text\n:::\n```");
});

it('closes an unclosed directive at the end of the document', function (): void {
    $markdown = "Before.\n\n:::warning\nNever closed.\n\n## After";
    $html = directiveHtml($markdown);

    expect($html)->toContain("<p>Before.</p>\n<div class=\"doc-callout doc-callout-warning\" role=\"note\">")
        ->toMatch('/<p>Never closed\.<\/p>\s*<h2[^>]*>.*After<\/h2>\s*<\/div>\s*\z/s')
        ->and((new DirectivesToMarkdown)($markdown))->toBe("Before.\n\n> **Warning:** Never closed.\n>\n> ## After");
});

it('writes every directive in its plain markdown form', function (): void {
    expect((new DirectivesToMarkdown)(directivesFixture()))->toBe(<<<'MD'
        > **Note:** Read the [guide](/help/start) and run `php artisan about`.

        > **Tip:** Tip body.

        > **Warning:** Warning body.

        1. Open settings.
        2. Save.

        #### Cloud

        Cloud body.

        #### Self-hosted

        > **Note:** Needs Docker.

        #### Install

        ```bash title="Install"
        composer install
        ```

        #### Configure

        ```php title="Configure"
        config('app.name');
        ```

        - [Quickstart](/help/getting-started): Set up a workspace.

        - Offline: No link here.

        Aside body.
        MD)
        ->and((new DirectivesToMarkdown)(":::note\nA\n:::\n:::tip\nB\n:::"))->toBe("> **Note:** A\n\n> **Tip:** B")
        ->and((new DirectivesToMarkdown)(":::steps\n1. a\n:::\nNext"))->toBe("1. a\n\nNext");
});

it('keeps a directive opened on a list item inside that item', function (string $markdown, string $expected): void {
    expect((new DirectivesToMarkdown)($markdown))->toBe($expected);
})->with([
    'callout' => ["- :::note\n  Body line.\n  :::\n- next", "- > **Note:** Body line.\n\n- next"],
    'alert' => ["- > [!NOTE]\n  > Body line.\n- next", "- > **Note:** Body line.\n- next"],
    'ordered with two paragraphs' => ["1. :::tip\n   First.\n\n   Second.\n   :::\n2. next", "1. > **Tip:** First.\n   >\n   > Second.\n\n2. next"],
    'steps' => ["- :::steps\n  1. a\n  2. b\n  :::", "- 1. a\n  2. b"],
    'inside a blockquote' => ["> - :::warning\n>   Careful.\n>   :::", '> - > **Warning:** Careful.'],
]);
