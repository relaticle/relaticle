<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;
use Relaticle\CustomAttributes\Models\CustomAttribute;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;

final readonly class FitsDecimalPlaces implements ValidationRule
{
    public function __construct(
        private CustomAttribute $customAttribute,
        private string|int|null $entityId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $decimalPlaces = $this->customAttribute->getDecimalPlaces();
        $rule = $decimalPlaces === 0 ? 'integer' : "decimal:0,{$decimalPlaces}";

        if (Validator::make(['value' => $value], ['value' => $rule])->passes()) {
            return;
        }

        if ($this->isStoredAmount($value)) {
            return;
        }

        $decimalPlaces === 0
            ? $fail('validation.integer')->translate()
            : $fail('validation.decimal')->translate(['decimal' => "0-{$decimalPlaces}"]);
    }

    private function isStoredAmount(mixed $value): bool
    {
        if ($this->entityId === null || ! is_numeric($value)) {
            return false;
        }

        $stored = $this->customAttribute->values()
            ->withoutGlobalScope(TenantScope::class)
            ->where('entity_id', $this->entityId)
            ->value('float_value');

        return $stored !== null && (float) $stored === (float) $value;
    }
}
