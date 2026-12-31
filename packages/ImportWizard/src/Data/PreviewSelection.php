<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

/**
 * Which rows of the preview a member looks at: every row, or the records one link of the file leads to.
 */
final readonly class PreviewSelection
{
    public function __construct(public ?string $link = null, public int $page = 1) {}
}
