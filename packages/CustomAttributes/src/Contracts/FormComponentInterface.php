<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Filament\Forms\Components\Field;
use Relaticle\CustomAttributes\Models\CustomAttribute;

interface FormComponentInterface
{
    public function make(CustomAttribute $customAttribute): Field;
}
