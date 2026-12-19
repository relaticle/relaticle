<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

enum AutofillMode: string
{
    case Off = 'off';
    case Ai = 'ai';

    public function label(): string
    {
        return match ($this) {
            self::Off => __('enrichment::enrichment.autofill.off'),
            self::Ai => __('enrichment::enrichment.autofill.ai'),
        };
    }
}
