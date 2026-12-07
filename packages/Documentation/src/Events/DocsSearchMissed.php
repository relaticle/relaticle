<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Events;

final readonly class DocsSearchMissed
{
    public function __construct(public string $query, public string $source, public string $locale) {}
}
