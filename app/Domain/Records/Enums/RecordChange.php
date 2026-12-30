<?php

declare(strict_types=1);

namespace App\Domain\Records\Enums;

enum RecordChange: string
{
    case Delete = 'delete';
    case Restore = 'restore';
    case ForceDelete = 'force-delete';
}
