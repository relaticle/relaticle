<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Relaticle\CustomAttributes\Data\RecordLinkPayload;
use Relaticle\CustomAttributes\Models\CustomField;
use Relaticle\CustomAttributes\Models\CustomFieldRelationship;
use Relaticle\CustomAttributes\Services\Relationships\CardinalityGuard;

/**
 * Reports what the link writer would refuse, before a form is submitted or an import row
 * is written.
 *
 * @internal
 */
final readonly class CardinalityRule implements ValidationRule
{
    public function __construct(
        private CustomField $customField,
        private string|int|null $recordId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $definition = $this->customField->relationshipDefinition();

        if (! $definition instanceof CustomFieldRelationship) {
            return;
        }

        $payload = RecordLinkPayload::fromValue($value);

        $violations = resolve(CardinalityGuard::class)->violations(
            $definition,
            $definition->writeEnd($this->customField),
            $this->recordId,
            $payload->ids,
            $payload->confirmed,
        );

        foreach ($violations as $violation) {
            $fail($violation);
        }
    }
}
