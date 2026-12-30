<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Services\RecordValues;

final readonly class RecordValueController
{
    public function __construct(private RecordValues $values) {}

    public function show(#[RouteParameter('record')] string $record, #[RouteParameter('attribute')] string $attribute, #[CurrentUser] User $user): JsonResponse
    {
        return response()->json($this->values->history($record, $attribute, $user->effectiveTimezone()));
    }

    public function update(Request $request, #[RouteParameter('record')] string $record, #[RouteParameter('attribute')] string $attribute): JsonResponse
    {
        $request->validate(['value' => ['present', 'nullable', 'string']]);

        return $this->write($record, $attribute, $request->input('value'));
    }

    public function destroy(#[RouteParameter('record')] string $record, #[RouteParameter('attribute')] string $attribute): JsonResponse
    {
        return $this->write($record, $attribute, null);
    }

    private function write(string $record, string $attribute, ?string $value): JsonResponse
    {
        $refusal = $this->values->write($record, $attribute, $value);

        throw_if($refusal !== null, ValidationException::withMessages(['value' => $refusal]));

        return response()->json([]);
    }
}
