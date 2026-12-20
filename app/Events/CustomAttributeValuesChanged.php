<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\CustomAttribute;
use Illuminate\Foundation\Events\Dispatchable;

final readonly class CustomAttributeValuesChanged
{
    use Dispatchable;

    /** @param list<array{field: CustomAttribute, entity_id: string, old: mixed, new: mixed}> $changes */
    public function __construct(public array $changes) {}
}
