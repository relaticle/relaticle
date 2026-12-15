<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Management\Schemas;

use Filament\Schemas\Components\Component;

interface FormInterface
{
    /**
     * @return array<int, Component>
     */
    public static function schema(): array;
}
