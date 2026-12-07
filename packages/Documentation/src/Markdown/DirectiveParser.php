<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Markdown;

use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

final class DirectiveParser extends AbstractBlockContinueParser
{
    public function __construct(private readonly Directive $block) {}

    public function getBlock(): Directive
    {
        return $this->block;
    }

    public function isContainer(): bool
    {
        return true;
    }

    public function canContain(AbstractBlock $childBlock): bool
    {
        return true;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): BlockContinue
    {
        if (! $activeBlockParser->getBlock() instanceof FencedCode && $this->isClosingLine($cursor)) {
            $this->block->closed = true;

            return BlockContinue::finished();
        }

        return BlockContinue::at($cursor);
    }

    private function isClosingLine(Cursor $cursor): bool
    {
        return ! $cursor->isIndented()
            && preg_match('/\A[ \t]*:{'.$this->block->colons.'}[ \t]*\z/', $cursor->getRemainder()) === 1;
    }
}
