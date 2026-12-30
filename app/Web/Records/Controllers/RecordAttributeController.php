<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CustomAttributeType;
use App\Models\User;
use App\Support\CustomAttributes\NewAttributeErrors;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class RecordAttributeController
{
    public function __construct(private CreateCustomAttribute $create) {}

    public function store(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        try {
            $attribute = $this->create->execute($user, [
                ...$request->only(['name', 'type', 'options', 'lookup_type']),
                'entity_type' => $records->entity()->value,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(NewAttributeErrors::from($exception, $request->string('name')->toString()));
        }

        return response()->json([
            'code' => $attribute->code,
            'fitsOnCards' => CustomAttributeType::from($attribute->type)->fitsOnCard(),
            'status' => 'success',
            'title' => __('filament/panel.tables.views.attribute_added', ['name' => $attribute->name]),
        ]);
    }
}
