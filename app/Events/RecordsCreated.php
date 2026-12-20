<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Records a bulk write created, announced once their custom attribute values are stored.
 */
final readonly class RecordsCreated
{
    use Dispatchable;

    /** @param array<string, list<string>> $records ids by entity type */
    public function __construct(public string $workspaceId, public array $records) {}
}
