<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Filament\Tables\Filters\BaseFilter;
use Relaticle\CustomAttributes\Models\CustomField;

interface TableFilterInterface
{
    public function make(CustomField $customField): BaseFilter;
}
