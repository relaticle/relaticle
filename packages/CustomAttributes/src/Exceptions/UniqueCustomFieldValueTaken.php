<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Database\Eloquent\Model;
use Relaticle\CustomAttributes\Models\CustomField;
use RuntimeException;

final class UniqueCustomFieldValueTaken extends RuntimeException implements ShouldntReport
{
    public function __construct(
        public readonly Model $record,
        public readonly CustomField $customField,
        public readonly string $value,
    ) {
        parent::__construct(__('custom-fields::custom-fields.validation.unique_value', ['value' => $value]));
    }
}
