<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CompaniesController;
use App\Http\Controllers\Api\V1\CompaniesUpsertController;
use App\Http\Controllers\Api\V1\CustomAttributesController;
use App\Http\Controllers\Api\V1\NotesController;
use App\Http\Controllers\Api\V1\OpportunitiesController;
use App\Http\Controllers\Api\V1\PeopleController;
use App\Http\Controllers\Api\V1\PeopleUpsertController;
use App\Http\Controllers\Api\V1\TasksController;
use App\Http\Middleware\EnsureHostedWorkspaceAccess;
use App\Http\Middleware\EnsureTokenHasAbility;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleIdempotencyKey;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Http\Middleware\SetCurrentSource;
use App\Http\Resources\V1\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Group;

Route::prefix('v1')
    ->middleware([ForceJsonResponse::class, 'auth:sanctum,api', SetApiWorkspaceContext::class, 'throttle:api', EnsureTokenHasAbility::class, SetCurrentSource::class.':api', EnsureHostedWorkspaceAccess::class, HandleIdempotencyKey::class])
    ->group(function (): void {
        Route::get('user', #[Group('Authentication', 'Check which member an access token acts as.')] #[Endpoint('Get the member a token acts as', 'Returns the member the token acts as. Use it to test a new token.')] function (Request $request): UserResource {
            return new UserResource($request->user());
        });

        // Registered before the resource routes so `upsert` is never read as a record key.
        Route::post('companies/upsert', CompaniesUpsertController::class)
            ->middleware(EnsureTokenHasAbility::class.':create,update')
            ->name('companies.upsert');

        Route::post('people/upsert', PeopleUpsertController::class)
            ->middleware(EnsureTokenHasAbility::class.':create,update')
            ->name('people.upsert');

        foreach (['companies' => CompaniesController::class, 'people' => PeopleController::class, 'opportunities' => OpportunitiesController::class, 'tasks' => TasksController::class, 'notes' => NotesController::class] as $resource => $controller) {
            Route::post("{$resource}/query", [$controller, 'index'])->name("{$resource}.query");
            Route::apiResource($resource, $controller);
        }

        Route::get('custom-attributes', [CustomAttributesController::class, 'index'])->name('custom-attributes.index');
    });
