<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\Relationships;

use Relaticle\CustomAttributes\Exceptions\RelationshipDefinitionDoesNotExistException;
use Relaticle\CustomAttributes\Models\CustomAttribute;

/**
 * A record field that cannot resolve its definition renders nothing rather than taking the
 * page down with it, so the log is the only place the problem shows. Once per field per
 * request: a table asks its columns for every row.
 *
 * @internal
 */
final class MissingRelationshipDefinitions
{
    /** @var array<string, true> */
    private array $reported = [];

    public function report(CustomAttribute $field): void
    {
        $key = (string) $field->getKey();

        if (isset($this->reported[$key])) {
            return;
        }

        $this->reported[$key] = true;

        report(RelationshipDefinitionDoesNotExistException::forField($field->code));
    }
}
