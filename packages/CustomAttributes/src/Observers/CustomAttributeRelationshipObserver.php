<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Observers;

use Relaticle\CustomAttributes\Models\CustomAttributeRelationship;
use RuntimeException;

/**
 * @internal
 */
final class CustomAttributeRelationshipObserver
{
    /**
     * Ends and symmetry describe every edge already stored, including its canonical order,
     * so they are fixed once a definition exists. Cardinality stays changeable.
     */
    public function updating(CustomAttributeRelationship $relationship): void
    {
        if (! $relationship->isDirty(['from_entity_type', 'to_entity_type', 'is_symmetric'])) {
            return;
        }

        throw new RuntimeException('Cannot change the entity types or the symmetry of an existing relationship.');
    }
}
