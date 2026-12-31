<?php

declare(strict_types=1);

namespace App\Support\CustomAttributes;

use App\Support\CustomAttributeDefinitionValidator;
use Illuminate\Support\Arr;
use Illuminate\Validation\ClosureValidationRule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * The validator speaks to the assistant. A form says the same to a member.
 */
final readonly class NewAttributeErrors
{
    /** @var list<string> */
    private const array SHOWN = ['name', 'type', 'options', 'lookup_type'];

    /**
     * @return array<string, list<string>> the messages by the form field that shows them
     */
    public static function from(ValidationException $exception): array
    {
        $errors = [];

        foreach (self::worded($exception) as $key => $messages) {
            $field = in_array(explode('.', $key)[0], self::SHOWN, true) ? $key : 'name';
            $errors[$field] = [...($errors[$field] ?? []), ...$messages];
        }

        return $errors;
    }

    /**
     * @return array<string, list<string>>
     */
    public static function worded(ValidationException $exception): array
    {
        $failed = $exception->validator->failed();
        $data = $exception->validator instanceof Validator ? $exception->validator->getData() : [];

        return Arr::map($exception->errors(), static fn (array $messages, string $key): array => match (true) {
            isset($failed[$key]['Distinct']) => [__('filament/panel.tables.views.attribute_option_repeated')],
            ! isset($failed[$key][ClosureValidationRule::class]) => array_values($messages),
            in_array($key, ['name', 'relationship.paired_field_name'], true) => [__('filament/panel.tables.views.attribute_name_taken', ['name' => data_get($data, $key)])],
            $key === 'entity_type' => [__('filament/panel.tables.views.attribute_limit_reached', ['max' => CustomAttributeDefinitionValidator::maxFields()])],
            default => array_values($messages),
        });
    }
}
