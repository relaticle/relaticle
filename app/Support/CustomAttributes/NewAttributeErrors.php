<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Support\CustomAttributeDefinitionValidator;
use Illuminate\Validation\ClosureValidationRule;
use Illuminate\Validation\ValidationException;

final readonly class NewAttributeErrors
{
    /** @var list<string> */
    private const array SHOWN = ['name', 'type', 'options', 'lookup_type'];

    /**
     * @return array<string, list<string>> the messages by the form field that shows them
     */
    public static function from(ValidationException $exception, string $name): array
    {
        $failed = $exception->validator->failed();
        $errors = [];

        foreach ($exception->errors() as $key => $messages) {
            [$field, $messages] = self::error($key, array_values($messages), $failed, $name);
            $errors[$field] = [...($errors[$field] ?? []), ...$messages];
        }

        return $errors;
    }

    /**
     * @param  list<string>  $messages
     * @param  array<string, array<string, mixed>>  $failed
     * @return array{0: string, 1: list<string>}
     */
    private static function error(string $key, array $messages, array $failed, string $name): array
    {
        return match (true) {
            $key === 'name' && isset($failed['name'][ClosureValidationRule::class]) => ['name', [__('filament/panel.tables.views.attribute_name_taken', ['name' => $name])]],
            $key === 'entity_type' && isset($failed['entity_type'][ClosureValidationRule::class]) => ['name', [__('filament/panel.tables.views.attribute_limit_reached', ['max' => CustomAttributeDefinitionValidator::maxFields()])]],
            isset($failed[$key]['Distinct']) => [$key, [__('filament/panel.tables.views.attribute_option_repeated')]],
            in_array(explode('.', $key)[0], self::SHOWN, true) => [$key, $messages],
            default => ['name', $messages],
        };
    }
}
