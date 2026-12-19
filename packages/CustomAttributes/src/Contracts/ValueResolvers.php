<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

interface ValueResolvers
{
    public function resolve(HasCustomAttributes $record, CustomAttribute $customAttribute, bool $exportable = false): mixed;
}
