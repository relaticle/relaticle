<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Data;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use RuntimeException;
use Spatie\LaravelData\Data;

final class DocFrontMatter extends Data
{
    private const array KEYS = ['title', 'description', 'order', 'related', 'updated', 'feature', 'source'];

    /**
     * @param  list<string>  $related
     * @param  class-string|null  $feature
     */
    public function __construct(
        public readonly string $title,
        public readonly string $description,
        public readonly int $order,
        public readonly array $related = [],
        public readonly ?CarbonImmutable $updated = null,
        public readonly ?string $feature = null,
        public readonly ?string $source = null,
    ) {}

    /** @param array<array-key, mixed> $meta */
    public static function fromYaml(array $meta, string $path): self
    {
        foreach (array_keys($meta) as $key) {
            throw_unless(in_array($key, self::KEYS, true), RuntimeException::class, "Content file [{$path}.md] has unknown front-matter key \"{$key}\".");
        }

        return new self(
            title: self::requiredString($meta, 'title', $path),
            description: self::requiredString($meta, 'description', $path),
            order: self::requiredInt($meta, 'order', $path),
            related: self::related($meta, $path),
            updated: self::updated($meta['updated'] ?? null),
            feature: self::feature($meta['feature'] ?? null, $path),
            source: self::optionalString($meta, 'source', $path),
        );
    }

    /** @param array<array-key, mixed> $meta */
    private static function requiredString(array $meta, string $key, string $path): string
    {
        $value = $meta[$key] ?? null;

        throw_if(! is_string($value) || $value === '', RuntimeException::class, "Content file [{$path}.md] is missing required front-matter key \"{$key}\".");

        return $value;
    }

    /** @param array<array-key, mixed> $meta */
    private static function requiredInt(array $meta, string $key, string $path): int
    {
        $value = $meta[$key] ?? null;

        throw_unless(is_int($value), RuntimeException::class, "Content file [{$path}.md] is missing required front-matter key \"{$key}\".");

        return $value;
    }

    /** @param array<array-key, mixed> $meta */
    private static function optionalString(array $meta, string $key, string $path): ?string
    {
        $value = $meta[$key] ?? null;

        throw_if($value !== null && ! is_string($value), RuntimeException::class, "Content file [{$path}.md] has an invalid front-matter key \"{$key}\".");

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $meta
     * @return list<string>
     */
    private static function related(array $meta, string $path): array
    {
        $related = $meta['related'] ?? [];

        $valid = is_array($related) && array_is_list($related)
            && array_all($related, fn (mixed $value): bool => is_string($value) && $value !== '');

        throw_unless($valid, RuntimeException::class, "Content file [{$path}.md] has an invalid front-matter key \"related\".");

        /** @var list<string> $related */
        return $related;
    }

    // An unquoted YAML date parses to a Unix timestamp, not a string.
    private static function updated(mixed $value): ?CarbonImmutable
    {
        return match (true) {
            $value instanceof DateTimeInterface => CarbonImmutable::instance($value),
            is_int($value) => CarbonImmutable::createFromTimestamp($value),
            is_string($value) && $value !== '' => CarbonImmutable::parse($value),
            default => null,
        };
    }

    /** @return class-string|null */
    private static function feature(mixed $name, string $path): ?string
    {
        if ($name === null) {
            return null;
        }

        $feature = is_string($name) ? "App\\Features\\{$name}" : '';

        throw_unless(class_exists($feature), RuntimeException::class, "Content file [{$path}.md] gates on an unknown feature.");

        return $feature;
    }
}
