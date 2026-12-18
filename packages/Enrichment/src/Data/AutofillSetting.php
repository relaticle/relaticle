<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Data;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use Closure;
use Illuminate\Validation\Rule;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\AutofillMode;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Spatie\LaravelData\Data;

final class AutofillSetting extends Data
{
    public const string KEY = 'autofill';

    public const int MAX_PROMPT = 1000;

    public function __construct(
        public readonly AutofillMode $mode = AutofillMode::Off,
        public readonly ?EnrichmentField $field = null,
        public readonly ?string $prompt = null,
        public readonly bool $web = false,
    ) {}

    /** @param array<array-key, mixed> $additional */
    public static function fromAdditional(array $additional): self
    {
        $setting = is_array($additional[self::KEY] ?? null) ? $additional[self::KEY] : [];
        $mode = is_string($setting['mode'] ?? null) ? AutofillMode::tryFrom($setting['mode']) : null;
        $field = is_string($setting['field'] ?? null) ? EnrichmentField::tryFrom($setting['field']) : null;

        return match ($mode) {
            AutofillMode::Enrichment => $field instanceof EnrichmentField ? new self($mode, $field) : new self,
            AutofillMode::Ai => new self($mode, prompt: is_string($setting['prompt'] ?? null) ? $setting['prompt'] : null, web: ($setting['web'] ?? false) === true),
            AutofillMode::Off, null => new self,
        };
    }

    /** @return array{mode: string, field?: string, prompt?: string|null, web?: bool} */
    public function stored(): array
    {
        return match ($this->mode) {
            AutofillMode::Off => ['mode' => $this->mode->value],
            AutofillMode::Enrichment => ['mode' => $this->mode->value, 'field' => (string) $this->field?->value],
            AutofillMode::Ai => ['mode' => $this->mode->value, 'prompt' => $this->prompt, 'web' => $this->web],
        };
    }

    public function enrichedFrom(): ?EnrichmentField
    {
        return $this->mode === AutofillMode::Enrichment ? $this->field : null;
    }

    public function describe(): string
    {
        $field = $this->enrichedFrom();

        return $field instanceof EnrichmentField
            ? __('enrichment::enrichment.autofill.from', ['field' => $field->label()])
            : $this->mode->label();
    }

    /** @return list<EnrichmentField> */
    public static function fieldsFor(?string $entityType, ?string $type, ?string $code = null): array
    {
        $kind = EnrichmentKind::forEntityType((string) $entityType);
        $type = CustomAttributeType::tryFrom((string) $type);
        if (! $kind instanceof EnrichmentKind || ! $type instanceof CustomAttributeType || in_array($code, EnrichmentKind::targets(), true)) {
            return [];
        }

        return array_values(array_filter(EnrichmentField::of($kind), static fn (EnrichmentField $field): bool => in_array($type, $field->attributeTypes(), true)));
    }

    /** @return list<string> */
    public static function modesFor(CustomAttribute $attribute): array
    {
        $tenant = (string) $attribute->tenant_id;
        $mapped = self::fieldsFor($attribute->entity_type, $attribute->type, $attribute->code) !== [] && EnrichmentGate::allowance($tenant) > 0;
        $ai = AttributesAutofill::supports($attribute->entity_type, $attribute->type, $attribute->code) && AttributesAutofill::allowed($tenant);

        $modes = array_filter([AutofillMode::Off, $mapped ? AutofillMode::Enrichment : null, $ai ? AutofillMode::Ai : null]);

        return array_values(array_map(static fn (AutofillMode $mode): string => $mode->value, $modes));
    }

    /** @return array<string, array<int, mixed>> */
    public static function settingRules(CustomAttribute $attribute): array
    {
        $fields = self::fieldsFor($attribute->entity_type, $attribute->type, $attribute->code);
        if ($fields === [] && ! AttributesAutofill::supports($attribute->entity_type, $attribute->type, $attribute->code)) {
            return [];
        }

        return [
            // A required rule on the mode would also fire when a write leaves the whole setting out.
            self::KEY => ['array', static function (string $key, mixed $value, Closure $fail): void {
                $mode = is_array($value) ? ($value['mode'] ?? null) : AutofillMode::Off->value;
                if (blank($mode)) {
                    $fail(__('enrichment::enrichment.autofill.mode_required'));
                } elseif ($mode === AutofillMode::Enrichment->value && blank($value['field'] ?? null)) {
                    $fail(__('enrichment::enrichment.autofill.field_required'));
                } elseif ($mode === AutofillMode::Ai->value && blank($value['prompt'] ?? null)) {
                    $fail(__('enrichment::enrichment.autofill.prompt_required'));
                }
            }],
            // Without an allowance or the entitlement a source can still be switched off, so the fill stops applying it.
            self::KEY.'.mode' => ['string', Rule::in(self::modesFor($attribute))],
            self::KEY.'.field' => ['nullable', 'string', Rule::in(array_column($fields, 'value'))],
            self::KEY.'.prompt' => ['nullable', 'string', 'max:'.self::MAX_PROMPT],
            self::KEY.'.web' => ['sometimes', 'boolean'],
        ];
    }
}
