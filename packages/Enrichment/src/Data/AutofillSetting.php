<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Data;

use App\Models\CustomAttribute;
use Closure;
use Illuminate\Validation\Rule;
use Relaticle\Enrichment\Enums\AutofillMode;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Spatie\LaravelData\Data;

final class AutofillSetting extends Data
{
    public const string KEY = 'autofill';

    public const int MAX_PROMPT = 1000;

    public function __construct(
        public readonly AutofillMode $mode = AutofillMode::Off,
        public readonly ?string $prompt = null,
        public readonly bool $web = false,
    ) {}

    /** @param array<array-key, mixed> $additional */
    public static function fromAdditional(array $additional): self
    {
        $setting = is_array($additional[self::KEY] ?? null) ? $additional[self::KEY] : [];
        $mode = is_string($setting['mode'] ?? null) ? AutofillMode::tryFrom($setting['mode']) : null;

        return match ($mode) {
            AutofillMode::Ai => new self($mode, prompt: is_string($setting['prompt'] ?? null) ? $setting['prompt'] : null, web: ($setting['web'] ?? false) === true),
            AutofillMode::Off, null => new self,
        };
    }

    /** @return array{mode: string, prompt?: string|null, web?: bool} */
    public function stored(): array
    {
        return match ($this->mode) {
            AutofillMode::Off => ['mode' => $this->mode->value],
            AutofillMode::Ai => ['mode' => $this->mode->value, 'prompt' => $this->prompt, 'web' => $this->web],
        };
    }

    public function describe(): string
    {
        return $this->mode->label();
    }

    /** @return list<string> */
    public static function modesFor(CustomAttribute $attribute): array
    {
        $ai = AttributesAutofill::supports($attribute->entity_type, $attribute->type, $attribute->code) && AttributesAutofill::allowed((string) $attribute->tenant_id);

        $modes = array_filter([AutofillMode::Off, $ai ? AutofillMode::Ai : null]);

        return array_map(static fn (AutofillMode $mode): string => $mode->value, $modes);
    }

    /** @return array<string, array<int, mixed>> */
    public static function settingRules(CustomAttribute $attribute): array
    {
        if (! AttributesAutofill::supports($attribute->entity_type, $attribute->type, $attribute->code)) {
            return [];
        }

        return [
            // A required rule on the mode would also fire when a write leaves the whole setting out.
            self::KEY => ['array', static function (string $key, mixed $value, Closure $fail): void {
                $mode = is_array($value) ? ($value['mode'] ?? null) : AutofillMode::Off->value;
                if (blank($mode)) {
                    $fail(__('enrichment::enrichment.autofill.mode_required'));
                } elseif ($mode === AutofillMode::Ai->value && blank($value['prompt'] ?? null)) {
                    $fail(__('enrichment::enrichment.autofill.prompt_required'));
                }
            }],
            // Without the entitlement a source can still be switched off, so the fill stops applying it.
            self::KEY.'.mode' => ['string', Rule::in(self::modesFor($attribute))],
            self::KEY.'.prompt' => ['nullable', 'string', 'max:'.self::MAX_PROMPT],
            self::KEY.'.web' => ['sometimes', 'boolean'],
        ];
    }
}
