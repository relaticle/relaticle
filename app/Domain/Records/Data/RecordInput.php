<?php

declare(strict_types=1);

namespace App\Domain\Records\Data;

use App\Enums\CrmEntity;

/**
 * What a member filled in for a record, ready to store.
 */
final readonly class RecordInput
{
    /**
     * @param  array<string, mixed>  $values
     * @param  array<array-key, mixed>  $originals  what the form showed before the member changed it
     */
    public function __construct(
        public CrmEntity $entity,
        public array $values,
        public array $originals = [],
    ) {}
}
