<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Markdown;

use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;

final readonly class AlertsToCallouts
{
    public function __invoke(DocumentParsedEvent $event): void
    {
        $quotes = array_filter(
            iterator_to_array($event->getDocument()->iterator(), false),
            fn (Node $node): bool => $node instanceof BlockQuote,
        );

        foreach ($quotes as $quote) {
            $this->convert($quote);
        }
    }

    private function convert(BlockQuote $quote): void
    {
        $paragraph = $quote->firstChild();

        if (! $paragraph instanceof Paragraph) {
            return;
        }

        [$marker, $text] = $this->markerLine($paragraph);

        if (preg_match('/\A\[!(NOTE|TIP|WARNING)\]\z/i', trim($text), $match) !== 1) {
            return;
        }

        array_walk($marker, fn (Node $node) => $node->detach());

        if ($paragraph->hasChildren()) {
            $paragraph->setStartLine((int) $paragraph->getStartLine() + 1);
        } else {
            $paragraph->detach();
        }

        $callout = new Directive(strtolower($match[1]), alert: true);
        $callout->setStartLine($quote->getStartLine());
        $callout->setEndLine($quote->getEndLine());
        $callout->closed = true;
        $callout->replaceChildren($quote->children());
        $quote->replaceWith($callout);
    }

    /** @return array{list<Node>, string} */
    private function markerLine(Paragraph $paragraph): array
    {
        $nodes = [];
        $text = '';

        foreach ($paragraph->children() as $node) {
            $nodes[] = $node;

            if ($node instanceof Newline) {
                break;
            }

            if (! $node instanceof Text) {
                return [[], ''];
            }

            $text .= $node->getLiteral();
        }

        return [$nodes, $text];
    }
}
