<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Enums;

use App\Enums\CustomAttributeType;

enum AutofillType: string
{
    case WebAgent = 'web_agent';
    case PromptCompletion = 'prompt_completion';
    case Summarize = 'summarize';
    case Classify = 'classify';

    public const int WEB_CREDITS = 10;

    public const int CREDITS = 1;

    public function label(): string
    {
        return __("enrichment::enrichment.autofill.types.{$this->value}.label");
    }

    public function description(): string
    {
        return __("enrichment::enrichment.autofill.types.{$this->value}.description");
    }

    public function icon(): string
    {
        return match ($this) {
            self::WebAgent => 'lucide-globe',
            self::PromptCompletion => 'lucide-message-square-text',
            self::Summarize => 'lucide-scroll-text',
            self::Classify => 'lucide-tags',
        };
    }

    public function placeholder(): string
    {
        return __("enrichment::enrichment.autofill.types.{$this->value}.placeholder");
    }

    public function help(): string
    {
        return $this->readsEveryAttribute()
            ? __('enrichment::enrichment.autofill.reads_every_attribute')
            : __('enrichment::enrichment.autofill.reads_variables');
    }

    /** @return list<CustomAttributeType> */
    public function attributeTypes(): array
    {
        return match ($this) {
            self::WebAgent, self::PromptCompletion => [CustomAttributeType::TEXT, CustomAttributeType::TEXTAREA, CustomAttributeType::NUMBER, CustomAttributeType::CURRENCY],
            self::Summarize => [CustomAttributeType::TEXT, CustomAttributeType::TEXTAREA],
            self::Classify => [CustomAttributeType::SELECT, CustomAttributeType::MULTI_SELECT],
        };
    }

    public function requiresPrompt(): bool
    {
        return in_array($this, [self::WebAgent, self::PromptCompletion], true);
    }

    public function readsEveryAttribute(): bool
    {
        return $this !== self::PromptCompletion;
    }

    public function credits(): int
    {
        return $this === self::WebAgent ? self::WEB_CREDITS : self::CREDITS;
    }

    // Every answer costs its credits, written or not, except a text answer that came back blank.
    public static function charges(CustomAttributeType $attributeType, mixed $answer): bool
    {
        return ! in_array($attributeType, [CustomAttributeType::TEXT, CustomAttributeType::TEXTAREA], true)
            || (is_string($answer) && trim($answer) !== '');
    }

    /** @return list<self> */
    public static function for(?CustomAttributeType $type): array
    {
        return array_values(array_filter(self::cases(), static fn (self $case): bool => in_array($type, $case->attributeTypes(), true)));
    }

    /** @return list<CustomAttributeType> */
    public static function attributeTypesWithAny(): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (self $case): array => $case->attributeTypes(), self::cases())), SORT_REGULAR));
    }
}
