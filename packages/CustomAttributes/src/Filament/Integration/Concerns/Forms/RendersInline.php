<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Concerns\Forms;

use Closure;

trait RendersInline
{
    protected bool|Closure $isInline = false;

    public function inline(bool|Closure $condition = true): static
    {
        $this->isInline = $condition;

        return $this;
    }

    public function isInline(): bool
    {
        return (bool) $this->evaluate($this->isInline);
    }
}
