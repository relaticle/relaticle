<?php

declare(strict_types=1);
use App\Support\Markdown\ClearLetterlessFenceLanguage;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\Table\TableExtension;
use Phiki\Adapters\CommonMark\PhikiExtension;
use Spatie\LaravelMarkdown\MarkdownRenderer;

return [
    'code_highlighting' => [
        // Shiki runs a Node process per code block and silently skips highlighting without Node.
        // PhikiExtension below highlights in PHP instead.
        'enabled' => false,

        'theme' => 'github-dark',
    ],

    /*
     * When enabled, anchor links will be added to all titles
     */
    'add_anchors_to_headings' => false,

    /**
     * When enabled, anchors will be rendered as links.
     */
    'render_anchors_as_links' => false,

    /*
     * These options will be passed to the league/commonmark package which is
     * used under the hood to render markdown.
     *
     * More info: https://spatie.be/docs/laravel-markdown/v1/using-the-blade-component/passing-options-to-commonmark
     */
    'commonmark_options' => [
        /*
         * Blog posts are authored through the panel and stored in the database, so
         * their markdown is untrusted input. Escaping raw HTML stops a stored
         * <script> (or an <img onerror>) from executing on the public marketing site.
         */
        'html_input' => 'escape',
        'allow_unsafe_links' => false,

        'heading_permalink' => [
            'html_class' => 'heading-permalink',
            'id_prefix' => '',
            'fragment_prefix' => '',
            'insert' => 'before',
            'min_heading_level' => 2,
            'max_heading_level' => 6,
            'title' => 'Permalink',
            'symbol' => '',
            'aria_hidden' => true,
        ],

        'phiki' => [
            'theme' => ['light' => 'github-light', 'dark' => 'github-dark'],
        ],
    ],

    /*
     * Rendering markdown to HTML can be resource intensive. By default
     * we'll cache the results.
     *
     * You can specify the name of a cache store here. When set to `null`
     * the default cache store will be used. If you do not want to use
     * caching set this value to `false`.
     */
    'cache_store' => null,

    /*
     * When cache_store is enabled, this value will be used to determine
     * how long the cache will be valid. If you set this to `null` the
     * cache will never expire.
     *
     */
    'cache_duration' => null,

    /*
     * This class will convert markdown to HTML
     *
     * You can change this to a class of your own to greatly
     * customize the rendering process
     *
     * More info: https://spatie.be/docs/laravel-markdown/v1/advanced-usage/customizing-the-rendering-process
     */
    'renderer_class' => MarkdownRenderer::class,

    /*
     * These extensions should be added to the markdown environment. A valid
     * extension implements League\CommonMark\Extension\ExtensionInterface
     *
     * More info: https://commonmark.thephpleague.com/2.4/extensions/overview/
     */
    'extensions' => [
        HeadingPermalinkExtension::class,
        TableExtension::class,
        ClearLetterlessFenceLanguage::class,
        PhikiExtension::class,
    ],

    /*
     * These block renderers should be added to the markdown environment. A valid
     * renderer implements League\CommonMark\Renderer\NodeRendererInterface;
     *
     * More info: https://commonmark.thephpleague.com/2.4/customization/rendering/
     */
    'block_renderers' => [
        // ['class' => FencedCode::class, 'renderer' => MyCustomCodeRenderer::class, 'priority' => 0]
    ],

    /*
     * These inline renderers should be added to the markdown environment. A valid
     * renderer implements League\CommonMark\Renderer\NodeRendererInterface;
     *
     * More info: https://commonmark.thephpleague.com/2.4/customization/rendering/
     */
    'inline_renderers' => [
        // ['class' => FencedCode::class, 'renderer' => MyCustomCodeRenderer::class, 'priority' => 0]
    ],

    /*
     * These inline parsers should be added to the markdown environment. A valid
     * parser implements League\CommonMark\Renderer\InlineParserInterface;
     *
     * More info: https://commonmark.thephpleague.com/2.4/customization/inline-parsing/
     */
    'inline_parsers' => [
        // ['parser' => MyCustomInlineParser::class, 'priority' => 0]
    ],
];
