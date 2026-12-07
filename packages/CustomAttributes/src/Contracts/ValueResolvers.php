<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

interface ValueResolvers
{
    public function resolve(HasCustomFields $record, CustomField $customField, bool $exportable = false): mixed;
}
