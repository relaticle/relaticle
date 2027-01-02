<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

final readonly class HtmlSanitizerService
{
    /**
     * Sanitize user-authored rich text (e.g. email signatures) for inline
     * rendering in the page DOM. Drops scripts, event handlers, and any
     * element/attribute outside the formatting allowlist. A `data-id` names an
     * uploaded image by its storage path, and only a caller that resolves it keeps it.
     */
    public function sanitizeRichText(string $html, bool $storedImages = false): string
    {
        $config = (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->forceAttribute('a', 'rel', 'noopener noreferrer nofollow')
            ->forceAttribute('a', 'target', '_blank');

        return new HtmlSanitizer($storedImages ? $config->allowAttribute('data-id', ['img']) : $config)->sanitize($html);
    }
}
