<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Services\ValueResolver;

use Relaticle\CustomAttributes\Contracts\ValueResolvers;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\CustomAttributes\Models\CustomAttribute;

final readonly class ValueResolver implements ValueResolvers
{
    public function __construct(
        private LookupMultiValueResolver $multiValueResolver,
        private LookupSingleValueResolver $singleValueResolver
    ) {}

    public function resolve(HasCustomAttributes $record, CustomAttribute $customAttribute, bool $exportable = false): mixed
    {
        if (! $customAttribute->isChoiceField()) {
            $value = $record->getCustomAttributeValue($customAttribute);

            if ($exportable && in_array($customAttribute->type, ['checkbox', 'toggle'])) {
                return $value ? 'Yes' : 'No';
            }

            return $value;
        }

        if ($customAttribute->isMultiChoiceField()) {
            return $this->multiValueResolver->resolve($record, $customAttribute);
        }

        return $this->singleValueResolver->resolve($record, $customAttribute);
    }
}
