<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\ValueResolver;

use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;
use Relaticle\CustomAttributes\Models\CustomField;

final readonly class LookupSingleValueResolver implements ValueResolvers
{
    public function __construct(private LookupResolver $lookupResolver) {}

    public function resolve(HasCustomFields $record, CustomField $customField, bool $exportable = false): string
    {
        $value = $record->getCustomFieldValue($customField);
        $lookupValue = $this->lookupResolver->resolveLookupValues([$value], $customField)->first();

        return (string) $lookupValue;
    }
}
