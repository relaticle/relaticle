<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ListQuery;
use App\Http\Resources\CompanyRowResource;
use App\Models\User;
use App\Queries\Companies\CompaniesQuery;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final readonly class CompaniesController
{
    public function index(Request $request, CompaniesQuery $companies, #[CurrentUser] User $user): Response
    {
        return Inertia::render('Companies/Index', [
            'companies' => CompanyRowResource::collection(
                $companies->paginate($user, new ListQuery(perPage: 25, page: $request->integer('page', 1))),
            ),
        ]);
    }
}
