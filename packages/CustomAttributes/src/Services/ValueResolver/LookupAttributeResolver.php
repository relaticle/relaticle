<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\ValueResolver;

use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Data\EntityData;
use Relaticle\CustomAttributes\Support\Entities;
use RuntimeException;

/**
 * The model a lookup type names and the attribute that titles its records. LookupResolver and
 * LookupPreloader both ask here, so they share one source of truth.
 */
final readonly class LookupAttributeResolver
{
    /**
     * @return array{0: Model, 1: string}
     */
    public function resolve(string $lookupType): array
    {
        $entity = Entities::find($lookupType);

        throw_unless($entity instanceof EntityData, RuntimeException::class, "No record type is configured for the lookup type `{$lookupType}`.");

        return [new $entity->model, $entity->titleAttribute];
    }
}
