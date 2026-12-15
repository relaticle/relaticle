<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\ValueResolver;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Relaticle\CustomAttributes\Exceptions\MissingRecordTitleAttributeException;
use RuntimeException;

/**
 * Resolves the (lookup model instance, title attribute) pair for a given
 * lookup_type, by consulting Filament's registered resource for the model.
 *
 * Centralized here so LookupResolver and LookupPreloader share exactly one
 * source of truth.
 */
final readonly class LookupAttributeResolver
{
    /**
     * @return array{0: Model, 1: string}
     */
    public function resolve(string $lookupType): array
    {
        $lookupModelPath = Relation::getMorphedModel($lookupType) ?? $lookupType;
        $lookupInstance = resolve($lookupModelPath);

        $resourcePath = Filament::getModelResource($lookupModelPath);

        if ($resourcePath === null) {
            throw new RuntimeException(sprintf(
                'No Filament resource is registered for lookup model `%s`.',
                $lookupModelPath,
            ));
        }

        $resourceInstance = resolve($resourcePath);
        $recordTitleAttribute = $resourceInstance->getRecordTitleAttribute();

        throw_if(
            $recordTitleAttribute === null,
            MissingRecordTitleAttributeException::class,
            sprintf(
                'The lookup model `%s` does not have a configured record title attribute on resource `%s`.',
                $lookupModelPath,
                $resourcePath,
            )
        );

        return [$lookupInstance, $recordTitleAttribute];
    }
}
