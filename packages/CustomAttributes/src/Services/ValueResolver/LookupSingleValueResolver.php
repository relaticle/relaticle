<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\ValueResolver;

use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class LookupSingleValueResolver implements ValueResolvers
{
    public function __construct(private LookupResolver $lookupResolver) {}

    public function resolve(HasCustomAttributes $record, CustomAttribute $customAttribute, bool $exportable = false): string
    {
        $value = $record->getCustomAttributeValue($customAttribute);
        $lookupValue = $this->lookupResolver->resolveLookupValues([$value], $customAttribute)->first();

        return (string) $lookupValue;
    }
}
