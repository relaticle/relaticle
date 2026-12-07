<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Markdown;

use League\CommonMark\Extension\Attributes\Util\AttributesHelper;
use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

final readonly class DirectiveStartParser implements BlockStartParserInterface
{
    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented() || $cursor->getNextNonSpaceCharacter() !== ':') {
            return BlockStart::none();
        }

        $opener = $cursor->match('/\G[ \t]*(:{3,})([a-z][a-z0-9-]*)/');

        if ($opener === null) {
            return BlockStart::none();
        }

        $attributes = AttributesHelper::parseAttributes($cursor);

        if (! $cursor->isBlank()) {
            return BlockStart::none();
        }

        $colons = strspn(ltrim($opener, " \t"), ':');
        $name = substr(ltrim($opener, " \t"), $colons);

        return BlockStart::of(new DirectiveParser(new Directive($name, $colons, $attributes)))->at($cursor);
    }
}
