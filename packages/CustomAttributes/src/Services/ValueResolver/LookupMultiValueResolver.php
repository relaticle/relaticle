<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\ValueResolver;

use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Throwable;

final readonly class LookupMultiValueResolver implements ValueResolvers
{
    public function __construct(private LookupResolver $lookupResolver) {}

    /**
     * @return array<int, mixed>
     *
     * @throws Throwable
     */
    public function resolve(HasCustomAttributes $record, CustomAttribute $customAttribute, bool $exportable = false): array
    {
        $value = $record->getCustomAttributeValue($customAttribute) ?? [];
        $lookupValues = $this->lookupResolver->resolveLookupValues($value, $customAttribute);

        return $lookupValues->isNotEmpty() ? $lookupValues->toArray() : [];
    }
}
