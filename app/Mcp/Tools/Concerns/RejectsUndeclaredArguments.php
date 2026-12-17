<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Concerns;

use App\Rules\ValidCustomAttributes;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;

trait RejectsUndeclaredArguments
{
    /**
     * @throws ValidationException
     */
    private function rejectUndeclaredArguments(Request $request): void
    {
        $declared = array_keys($this->schema(new JsonSchemaTypeFactory));
        $undeclared = array_diff(array_map(strval(...), array_keys($request->all())), [...$declared, ValidCustomAttributes::RETIRED_KEY]);

        if ($undeclared === []) {
            return;
        }

        $accepted = implode(', ', $declared);

        throw ValidationException::withMessages(array_map(
            fn (string $name): array => [__('validation.unknown_argument', ['name' => $name, 'accepted' => $accepted])],
            array_combine($undeclared, $undeclared),
        ));
    }
}
