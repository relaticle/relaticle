<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use RuntimeException;

final class UniqueCustomAttributeValueTaken extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly Model $record,
        public readonly CustomAttribute $customAttribute,
        public readonly string $value,
    ) {
        parent::__construct(__('custom-attributes::custom-attributes.validation.unique_value', ['value' => $value]));
    }
}
