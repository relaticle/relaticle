<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Data;

final readonly class ComposerResult
{
    /**
     * @param  list<ComposerNotice>  $notices
     */
    public function __construct(public ComposerDraft $draft, public array $notices = []) {}
}
