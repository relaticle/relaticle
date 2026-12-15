<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Filament\Tables\Columns\Column;
use Relaticle\CustomAttributes\Models\CustomAttribute;

interface TableColumnInterface
{
    public function make(CustomAttribute $customAttribute): Column;
}
