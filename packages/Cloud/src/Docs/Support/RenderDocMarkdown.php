<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use League\CommonMark\Extension\Attributes\AttributesExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Markdown\DirectiveExtension;
use Spatie\LaravelMarkdown\MarkdownRenderer;

final readonly class RenderDocMarkdown
{
    private MarkdownRenderer $renderer;

    /** @var array<string, mixed> */
    private array $options;

    public function __construct(MarkdownRenderer $renderer)
    {
        $this->options = [
            ...config('markdown.commonmark_options'),
            'attributes' => ['allow' => ['id']],
            'default_attributes' => ['attributes' => [Image::class => ['loading' => 'lazy', 'decoding' => 'async']]],
        ];

        $this->renderer = (clone $renderer)
            ->addExtension(new AttributesExtension)
            ->addExtension(new DefaultAttributesExtension)
            ->addExtension(new DirectiveExtension)
            ->addBlockRenderer(Heading::class, new DocHeadingRenderer, priority: 1);
    }

    // The locale and the table label join the options because spatie's cache key holds them, and both follow the body's language.
    public function __invoke(string $body, bool $staleTranslation = false): string
    {
        $locale = $staleTranslation ? LocalizedUrl::DEFAULT_LOCALE : app()->getLocale();
        $renderer = (clone $this->renderer)->commonmarkOptions([
            ...$this->options,
            'directives' => ['version' => 1, 'locale' => $locale],
            'table' => ['wrap' => ['enabled' => true, 'tag' => 'div', 'attributes' => [
                'class' => 'doc-table',
                'role' => 'region',
                'tabindex' => '0',
                'aria-label' => __('cloud::docs.table_scrolls', [], $locale),
            ]]],
        ]);

        return LocalizedUrl::localizeLinks($renderer->toHtml($body));
    }
}
