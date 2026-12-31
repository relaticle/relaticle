<?php

declare(strict_types=1);

namespace App\Domain\Records\Enums;

enum RelatedRecordChange: string
{
    case Attach = 'attach';
    case Detach = 'detach';
    case Delete = 'delete';
}
