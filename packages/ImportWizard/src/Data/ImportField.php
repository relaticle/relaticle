<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Data;

use DateTimeZone;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Spatie\LaravelData\Data;

/**
 * Defines a single importable field.
 *
 * ImportField is immutable - all builder methods return new instances.
 */
final class ImportField extends Data
{
    /**
     * @param  string  $key  The field key (database column or custom attribute key)
     * @param  string  $label  Display label
     * @param  bool  $required  Whether the field is required
     * @param  array<string>  $rules  Laravel validation rules
     * @param  array<string>  $guesses  Column name aliases for auto-mapping
     * @param  string|null  $example  Example value for display
     * @param  bool  $isCustomAttribute  Whether this is a custom attribute
     * @param  FieldDataType|null  $type  The data type
     * @param  string|null  $icon  The display icon name
     * @param  int|null  $sortOrder  Display order for custom attributes
     * @param  bool  $acceptsArbitraryValues  Whether field accepts arbitrary values (email, phone, tags)
     * @param  array<int, array{label: string, value: string}>|null  $options  Choice options for select fields
     * @param  int|null  $maxValues  How many values a multi-value field (email, phone, link, domain) holds
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly array $rules = [],
        public readonly array $guesses = [],
        public readonly ?string $example = null,
        public readonly bool $isCustomAttribute = false,
        public readonly ?FieldDataType $type = null,
        public readonly ?string $icon = null,
        public readonly ?int $sortOrder = null,
        public readonly bool $acceptsArbitraryValues = false,
        public readonly ?array $options = null,
        public readonly ?int $maxValues = null,
    ) {}

    /**
     * Create a new ImportField.
     */
    public static function make(string $key): self
    {
        return new self(
            key: $key,
            label: ucfirst(str_replace('_', ' ', $key)),
        );
    }

    /**
     * Create a pre-configured ID field for record matching.
     */
    public static function id(): self
    {
        return new self(
            key: 'id',
            label: __('import-wizard-new::fields.record_id'),
            required: false,
            rules: ['nullable', 'ulid'],
            guesses: ['id', 'record_id', 'ulid', 'record id'],
            example: '01KCCFMZ52QWZSQZWVG0AP704V',
            icon: 'lucide-fingerprint-pattern',
        );
    }

    /**
     * Set the display label.
     */
    public function label(string $label): self
    {
        return $this->cloneWith(['label' => $label]);
    }

    /**
     * Set whether the field is required.
     */
    public function required(bool $required = true): self
    {
        return $this->cloneWith(['required' => $required]);
    }

    /**
     * Set validation rules.
     *
     * @param  array<string>  $rules
     */
    public function rules(array $rules): self
    {
        return $this->cloneWith(['rules' => $rules]);
    }

    /**
     * Set column name aliases for auto-mapping.
     *
     * @param  array<string>  $aliases
     */
    public function guess(array $aliases): self
    {
        return $this->cloneWith(['guesses' => $aliases]);
    }

    /**
     * Set an example value.
     */
    public function example(string $example): self
    {
        return $this->cloneWith(['example' => $example]);
    }

    /**
     * Mark as a custom attribute.
     */
    public function asCustomAttribute(bool $isCustomAttribute = true): self
    {
        return $this->cloneWith(['isCustomAttribute' => $isCustomAttribute]);
    }

    /**
     * Set the data type.
     */
    public function type(?FieldDataType $type): self
    {
        return $this->cloneWith(['type' => $type]);
    }

    /**
     * Set the display icon.
     */
    public function icon(?string $icon): self
    {
        return $this->cloneWith(['icon' => $icon]);
    }

    /**
     * Set the sort order.
     */
    public function sortOrder(?int $sortOrder): self
    {
        return $this->cloneWith(['sortOrder' => $sortOrder]);
    }

    /**
     * Mark field as accepting arbitrary values (email, phone, tags).
     */
    public function acceptsArbitraryValues(bool $accepts = true): self
    {
        return $this->cloneWith(['acceptsArbitraryValues' => $accepts]);
    }

    /**
     * Set choice options for select fields.
     *
     * @param  array<int, array{label: string, value: string}>|null  $options
     */
    public function options(?array $options): self
    {
        return $this->cloneWith(['options' => $options]);
    }

    public function maxValues(?int $maxValues): self
    {
        return $this->cloneWith(['maxValues' => $maxValues]);
    }

    /**
     * Create a new instance with specified property overrides.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function cloneWith(array $overrides): self
    {
        return new self(
            key: $overrides['key'] ?? $this->key,
            label: $overrides['label'] ?? $this->label,
            required: $overrides['required'] ?? $this->required,
            rules: $overrides['rules'] ?? $this->rules,
            guesses: $overrides['guesses'] ?? $this->guesses,
            example: $overrides['example'] ?? $this->example,
            isCustomAttribute: $overrides['isCustomAttribute'] ?? $this->isCustomAttribute,
            type: $overrides['type'] ?? $this->type,
            icon: $overrides['icon'] ?? $this->icon,
            sortOrder: $overrides['sortOrder'] ?? $this->sortOrder,
            acceptsArbitraryValues: $overrides['acceptsArbitraryValues'] ?? $this->acceptsArbitraryValues,
            options: $overrides['options'] ?? $this->options,
            maxValues: $overrides['maxValues'] ?? $this->maxValues,
        );
    }

    /** @var array<string, true>|null */
    private static ?array $sanitizedTimezones = null;

    /**
     * Check if this field matches a given column header.
     *
     * Normalizes spaces, dashes, and underscores as interchangeable (Filament convention).
     */
    public function matchesHeader(string $header): bool
    {
        $normalized = $this->normalizeHeader($header);
        $withoutTimezone = $this->stripTimezoneSuffix($header);
        $normalizedWithoutTimezone = $withoutTimezone !== null ? $this->normalizeHeader($withoutTimezone) : null;

        $candidates = array_merge([$this->key, $this->label], $this->guesses);

        return array_any($candidates, function (string $candidate) use ($normalized, $normalizedWithoutTimezone): bool {
            $normalizedCandidate = $this->normalizeHeader($candidate);

            return $normalizedCandidate === $normalized
                || ($normalizedWithoutTimezone !== null && $normalizedCandidate === $normalizedWithoutTimezone);
        });
    }

    private function stripTimezoneSuffix(string $header): ?string
    {
        if (preg_match('/^(.+?)\s+\(([^()]+)\)\s*$/', $header, $matches) === 1
            && in_array($matches[2], DateTimeZone::listIdentifiers(), true)) {
            return $matches[1];
        }

        if (preg_match('/^(.+?)\s+([a-zA-Z0-9_\-]+)\s*$/', $header, $matches) === 1
            && isset(self::sanitizedTimezones()[$matches[2]])) {
            return $matches[1];
        }

        return null;
    }

    /**
     * @return array<string, true>
     */
    private static function sanitizedTimezones(): array
    {
        if (self::$sanitizedTimezones === null) {
            $zones = [];

            foreach (DateTimeZone::listIdentifiers() as $identifier) {
                $sanitized = (string) preg_replace('/[^a-zA-Z0-9_ \-]/', '', $identifier);
                $zones[$sanitized] = true;
            }

            self::$sanitizedTimezones = $zones;
        }

        return self::$sanitizedTimezones;
    }

    private function normalizeHeader(string $value): string
    {
        return str($value)->lower()->replace(['-', '_'], ' ')->squish()->toString();
    }
}
