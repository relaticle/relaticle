<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Filament\Infolists\Components\Entry;
use Relaticle\CustomAttributes\Models\CustomAttribute;

interface InfolistComponentInterface
{
    public function make(CustomAttribute $customAttribute): Entry;
}
