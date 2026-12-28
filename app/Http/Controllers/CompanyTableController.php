<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CompanyTableRequest;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class CompanyTableController
{
    public function update(CompanyTableRequest $request, CompaniesTable $table, #[CurrentUser] User $user): RedirectResponse
    {
        if (! $table->save($user, $table->workspace(), $request->state(), $request->openViewId())) {
            Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);
        }

        return $table->redirect($user, $table->workspace(), $request->integer('page', 1));
    }
}
