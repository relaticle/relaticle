<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Filament\Infolists\Components\Entry;
use Relaticle\CustomAttributes\Models\CustomField;

interface InfolistComponentInterface
{
    public function make(CustomField $customField): Entry;
}
