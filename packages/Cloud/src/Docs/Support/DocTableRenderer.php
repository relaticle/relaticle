<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Support;

use InvalidArgumentException;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableRenderer;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

final readonly class DocTableRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        throw_unless($node instanceof Table, InvalidArgumentException::class, 'Incompatible node type: '.$node::class);

        return new HtmlElement('div', ['class' => 'doc-table', 'tabindex' => '0'], (new TableRenderer)->render($node, $childRenderer));
    }
}
