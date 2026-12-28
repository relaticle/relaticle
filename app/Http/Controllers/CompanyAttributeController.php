<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Support\CustomAttributes\NewAttributeErrors;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final readonly class CompanyAttributeController
{
    public function __construct(private CreateCustomAttribute $create) {}

    public function store(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        try {
            $attribute = $this->create->execute($user, [
                ...$request->only(['name', 'type', 'options', 'lookup_type']),
                'entity_type' => CrmEntity::Company->value,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(NewAttributeErrors::from($exception, $request->string('name')->toString()));
        }

        return response()->json(['status' => 'success', 'title' => __('filament/panel.tables.views.attribute_added', ['name' => e($attribute->name)])]);
    }
}
