<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Base;

use Filament\Infolists\Components\Entry;
use Relaticle\CustomAttributes\Contracts\InfolistComponentInterface;
use Relaticle\CustomAttributes\Models\CustomAttribute;

abstract class AbstractInfolistEntry implements InfolistComponentInterface
{
    /**
     * Create and configure an infolist entry.
     */
    abstract public function make(CustomAttribute $customAttribute): Entry;
}
