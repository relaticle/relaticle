<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Data;

use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use Closure;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

final readonly class AutofillSetting
{
    public const string KEY = 'autofill';

    public const int MAX_PROMPT = 1000;

    public const int MAX_FALLBACK = 100;

    // {{code}}, {{company.domains}} or {{code|fallback}}: the fallback stands in when the record has no value.
    public const string VARIABLE = '/\{\{\s*([A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)?)\s*(?:\|([^{}|]*))?\}\}/';

    public function __construct(
        public ?AutofillType $type = null,
        public ?string $prompt = null,
        public bool $confidence = true,
        public bool $newOptions = false,
        public bool $everyAttribute = false,
    ) {}

    public static function of(CustomAttribute $attribute): self
    {
        return self::fromAdditional($attribute->settings->additional, CustomAttributeType::tryFrom((string) $attribute->type));
    }

    /** @param array<array-key, mixed> $additional */
    public static function fromAdditional(array $additional, ?CustomAttributeType $attributeType = null): self
    {
        $setting = is_array($additional[self::KEY] ?? null) ? $additional[self::KEY] : [];
        $prompt = is_string($setting['prompt'] ?? null) && trim($setting['prompt']) !== '' ? $setting['prompt'] : null;

        if (($setting['mode'] ?? null) === 'ai') {
            return self::converted($attributeType, $prompt, ($setting['web'] ?? false) === true);
        }

        $type = ($setting['enabled'] ?? false) === true && is_string($setting['type'] ?? null) ? AutofillType::tryFrom($setting['type']) : null;

        return $type === null ? new self : new self(
            $type,
            $prompt,
            confidence: ($setting['confidence'] ?? true) !== false,
            newOptions: ($setting['new_options'] ?? false) === true,
            everyAttribute: ($setting['every_attribute'] ?? false) === true && ! preg_match(self::VARIABLE, (string) $prompt),
        );
    }

    public function on(): bool
    {
        return $this->type instanceof AutofillType;
    }

    public function readsEveryAttribute(): bool
    {
        return $this->type?->readsEveryAttribute() === true || $this->everyAttribute;
    }

    public function showsConfidence(): bool
    {
        return $this->type === AutofillType::WebAgent && $this->confidence;
    }

    /** @return list<string> */
    public function variables(): array
    {
        preg_match_all(self::VARIABLE, (string) $this->prompt, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** @return array<string, string> */
    public function fallbacks(): array
    {
        preg_match_all(self::VARIABLE, (string) $this->prompt, $matches, PREG_SET_ORDER);

        $fallbacks = [];
        foreach ($matches as $match) {
            $fallback = mb_substr(trim($match[2] ?? ''), 0, self::MAX_FALLBACK);
            if ($fallback !== '' && ! isset($fallbacks[$match[1]])) {
                $fallbacks[$match[1]] = $fallback;
            }
        }

        return $fallbacks;
    }

    /** @return array{enabled: bool, type?: string, prompt?: string|null, confidence?: bool, new_options?: bool, every_attribute?: true} */
    public function stored(): array
    {
        if (! $this->type instanceof AutofillType) {
            return ['enabled' => false];
        }

        return [
            'enabled' => true,
            'type' => $this->type->value,
            'prompt' => $this->prompt,
            'confidence' => $this->confidence,
            'new_options' => $this->newOptions,
            ...($this->everyAttribute ? ['every_attribute' => true] : []),
        ];
    }

    public function describe(): string
    {
        return $this->type?->label() ?? __('enrichment::enrichment.autofill.off');
    }

    /** @return array<string, array<int, mixed>> */
    public static function settingRules(CustomAttribute $attribute): array
    {
        if (! AttributesAutofill::offers($attribute)) {
            return [];
        }

        return [
            self::KEY => ['array', static function (string $key, mixed $value, Closure $fail) use ($attribute): void {
                $refusal = self::refusal($attribute, is_array($value) ? $value : []);
                if ($refusal !== null) {
                    $fail("{$key}.{$refusal[0]}", $refusal[1]);
                }
            }],
            self::KEY.'.enabled' => ['sometimes', 'boolean'],
            self::KEY.'.type' => ['nullable', 'string'],
            self::KEY.'.prompt' => ['nullable', 'string', 'max:'.self::MAX_PROMPT],
            self::KEY.'.confidence' => ['sometimes', 'boolean'],
            self::KEY.'.new_options' => ['sometimes', 'boolean'],
            self::KEY.'.every_attribute' => ['sometimes', 'nullable', 'boolean'],
            self::KEY.'.mode' => ['prohibited'],
            self::KEY.'.field' => ['prohibited'],
            self::KEY.'.web' => ['prohibited'],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array{string, string}|null
     */
    private static function refusal(CustomAttribute $attribute, array $value): ?array
    {
        if (($value['enabled'] ?? false) === true && ! AutofillType::tryFrom((string) ($value['type'] ?? '')) instanceof AutofillType) {
            return ['type', (string) __('enrichment::enrichment.autofill.type_required')];
        }

        // Switching autofill off needs no entitlement, so a workspace that lost it can still stop the fill.
        $setting = self::fromAdditional([self::KEY => $value], CustomAttributeType::tryFrom((string) $attribute->type));
        if (! $setting->type instanceof AutofillType) {
            return null;
        }

        $offered = AttributesAutofill::allowed((string) $attribute->tenant_id) ? AttributesAutofill::typesFor($attribute) : [];
        $unknown = array_diff($setting->variables(), array_keys(resolve(RecordFactsQuery::class)->variables($attribute)));

        return match (true) {
            ! in_array($setting->type, $offered, true) => ['type', (string) __('enrichment::enrichment.autofill.type_unavailable', [
                'types' => implode(', ', array_map(static fn (AutofillType $type): string => $type->value, $offered)) ?: (string) __('enrichment::enrichment.autofill.off'),
            ])],
            $setting->type->requiresPrompt() && $setting->prompt === null => ['prompt', (string) __('enrichment::enrichment.autofill.prompt_required')],
            $unknown !== [] => ['prompt', (string) __('enrichment::enrichment.autofill.unknown_variable', ['variable' => '{{'.reset($unknown).'}}'])],
            default => null,
        };
    }

    // Settings saved before the four types: a prompt with the web becomes Web agent, a choice Classify record,
    // and any other Prompt completion that still reads every attribute.
    private static function converted(?CustomAttributeType $attributeType, ?string $prompt, bool $web): self
    {
        $types = $attributeType instanceof CustomAttributeType ? AutofillType::for($attributeType) : AutofillType::cases();
        $type = match (true) {
            $attributeType instanceof CustomAttributeType && in_array(AutofillType::Classify, $types, true) => AutofillType::Classify,
            $web && in_array(AutofillType::WebAgent, $types, true) => AutofillType::WebAgent,
            in_array(AutofillType::PromptCompletion, $types, true) => AutofillType::PromptCompletion,
            default => null,
        };

        return $type === null ? new self : new self($type, $prompt, everyAttribute: $type === AutofillType::PromptCompletion);
    }
}
