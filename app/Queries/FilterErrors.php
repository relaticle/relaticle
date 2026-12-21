<?php

declare(strict_types=1);

namespace App\Queries;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\QueryBuilder\Exceptions\InvalidIncludeQuery;

final readonly class FilterErrors
{
    public static function at(string $path, string $message): ValidationException
    {
        return ValidationException::withMessages([$path => [$message]]);
    }

    public static function operand(string $name, string $operator, string $expected): ValidationException
    {
        return self::at($operator, __('validation.filter.operand_type', ['name' => "{$name} {$operator}", 'expected' => $expected]));
    }

    public static function sigil(string $path, string $operator): ValidationException
    {
        return self::at($path, __('validation.filter.operator_sigil', ['operator' => '$'.$operator]));
    }

    /** @param  list<string>  $available */
    public static function unknownName(string $path, string $name, array $available): ValidationException
    {
        $suggestion = self::closestName($name, $available);
        $replace = ['name' => $name, 'available' => implode(', ', $available), 'suggestion' => $suggestion];

        return self::at($path, $suggestion === null
            ? __('validation.filter.unknown_name', $replace)
            : __('validation.filter.unknown_name_suggestion', $replace));
    }

    /** @param  array<array-key, mixed>  $names */
    public static function closestName(string $name, array $names): ?string
    {
        return array_find(
            [Str::plural($name), Str::singular($name)],
            static fn (string $candidate): bool => $candidate !== $name && in_array($candidate, $names, true),
        );
    }

    public static function includeMessage(InvalidIncludeQuery $exception): string
    {
        $allowed = $exception->allowedIncludes->all();
        $suggestions = $exception->unknownIncludes
            ->map(fn (string $include): ?string => self::closestName($include, $allowed))
            ->filter()
            ->map(fn (string $name): string => "Did you mean `{$name}`?")
            ->implode(' ');

        return trim("{$exception->getMessage()} {$suggestions}");
    }

    public static function located(ValidationException $exception): string
    {
        $lines = [];

        foreach ($exception->errors() as $key => $messages) {
            foreach ($messages as $message) {
                $lines[] = str_starts_with((string) $key, 'filter.') ? "{$key}: {$message}" : $message;
            }
        }

        return implode(' ', $lines);
    }

    public static function prefix(ValidationException $exception, string|int $segment): ValidationException
    {
        $messages = [];

        foreach ($exception->errors() as $key => $errors) {
            $messages[$key === '' ? (string) $segment : "{$segment}.{$key}"] = $errors;
        }

        return ValidationException::withMessages($messages);
    }
}
