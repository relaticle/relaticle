<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Filament\Tables\FilterBar\FilterField;
use App\Models\Company;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class CompanyFilterOptionController
{
    public function index(Request $request, CompaniesTable $table, #[CurrentUser] User $user): JsonResponse
    {
        abort_unless($user->can('viewAny', Company::class), 403);

        $field = $table->catalog($user, $table->workspace(), [])[$request->string('field')->toString()] ?? null;

        return response()->json($field instanceof FilterField ? $field->searchedOptions($user, $request->string('search')->toString()) : []);
    }
}
