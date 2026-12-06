<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Markdown;

use InvalidArgumentException;
use League\CommonMark\Extension\Attributes\Util\AttributesHelper;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;
use League\Config\ConfigurationAwareInterface;
use League\Config\ConfigurationInterface;

final class DirectiveRenderer implements ConfigurationAwareInterface, NodeRendererInterface
{
    private bool $allowUnsafeLinks = false;

    private ?string $locale = null;

    public function setConfiguration(ConfigurationInterface $configuration): void
    {
        $this->allowUnsafeLinks = (bool) $configuration->get('allow_unsafe_links');
        $locale = $configuration->get('directives/locale');
        $this->locale = is_string($locale) ? $locale : null;
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string|HtmlElement
    {
        throw_unless($node instanceof Directive, InvalidArgumentException::class, 'Incompatible node type: '.$node::class);

        if ($node->name === 'code-group') {
            return $this->element('div', ['class' => 'doc-code-group'], $this->codeGroup($node, $childRenderer));
        }

        $children = $childRenderer->renderNodes($node->children());

        return match (true) {
            $node->isCallout() => $this->element('div', ['class' => "doc-callout doc-callout-{$node->name}", 'role' => 'note'], [
                new HtmlElement('p', ['class' => 'doc-callout-label'], Xml::escape($node->label($this->locale))),
                $children,
            ]),
            $node->name === 'steps' => $this->element('div', ['class' => 'doc-steps'], [$children]),
            $node->name === 'tabs' => $this->element('div', ['class' => 'doc-tabs'], [$children]),
            $node->name === 'tab' => $this->tab($node->attribute('title'), $children),
            $node->name === 'card' => $this->card($node, $children),
            default => $children,
        };
    }

    /**
     * @param  array<string, string>  $attributes
     * @param  list<string|HtmlElement>  $parts
     */
    private function element(string $tag, array $attributes, array $parts): HtmlElement
    {
        $parts = array_filter(array_map(strval(...), $parts), fn (string $part): bool => $part !== '');

        return new HtmlElement($tag, $attributes, "\n".implode("\n", $parts)."\n");
    }

    private function tab(string $title, string $contents): HtmlElement
    {
        return $this->element('section', ['class' => 'doc-tab'], [
            $title === '' ? '' : new HtmlElement('h4', ['class' => 'doc-tab-title'], Xml::escape($title)),
            $contents,
        ]);
    }

    /** @return list<string|HtmlElement> */
    private function codeGroup(Directive $node, ChildNodeRendererInterface $childRenderer): array
    {
        return array_values(array_map(
            function (Node $child) use ($childRenderer): string|HtmlElement {
                $html = $childRenderer->renderNodes([$child]);

                return $child instanceof FencedCode ? $this->tab(Directive::codeTitle($child), $html) : $html;
            },
            [...$node->children()],
        ));
    }

    private function card(Directive $node, string $contents): HtmlElement
    {
        $href = AttributesHelper::filterAttributes(['href' => $node->attribute('href')], [], $this->allowUnsafeLinks)['href'] ?? '';
        $parts = [new HtmlElement('span', ['class' => 'doc-card-title'], Xml::escape($node->attribute('title'))), $contents];

        return is_string($href) && $href !== ''
            ? $this->element('a', ['class' => 'doc-card', 'href' => $href], $parts)
            : $this->element('div', ['class' => 'doc-card'], $parts);
    }
}
