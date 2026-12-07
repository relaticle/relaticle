<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Events;

use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Data\WriteContext;
use Relaticle\CustomAttributes\Models\CustomFieldLink;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;

final readonly class RelationshipLinkCreated
{
    /**
     * @param  Model|null  $record  the record whose write made the change, null for a change to the definition itself
     */
    public function __construct(
        public CustomFieldLink $link,
        public CustomFieldRelationship $definition,
        public ?Model $record,
        public WriteContext $context,
    ) {}
}
