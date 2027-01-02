<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final readonly class HtmlSanitizerService
{
    /**
     * Sanitize rich text from users and outside senders (email signatures,
     * meeting descriptions) for inline rendering in the page DOM. Drops scripts,
     * event handlers, styles, classes, and any other element/attribute outside
     * the formatting allowlist.
     */
    public function sanitizeRichText(string $html): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->dropAttribute('id', '*')
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank');

        return new HtmlSanitizer($config)->sanitize($html);
    }
}
