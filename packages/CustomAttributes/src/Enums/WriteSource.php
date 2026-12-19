<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Enums;

enum WriteSource: string
{
    case User = 'user';
    case Import = 'import';
    case Migration = 'migration';
    case Ai = 'ai_inferred';
    case Enrichment = 'enrichment';

    public function automatic(): bool
    {
        return $this === self::Ai || $this === self::Enrichment;
    }
}
