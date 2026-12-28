<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Views\DuplicateSavedView;
use App\Models\SavedView;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class CompanyViewCopyController
{
    public function store(#[RouteParameter('view')] string $view, CompaniesTable $table, DuplicateSavedView $duplicate, #[CurrentUser] User $user): RedirectResponse
    {
        $saved = $table->views($user, $table->workspace())->find($view);

        Inertia::flash('toast', $saved instanceof SavedView
            ? ['status' => 'success', 'title' => __('filament/panel.tables.views.duplicated', ['name' => $duplicate->execute($user, $saved)->name])]
            : ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);

        return $table->redirect($user, $table->workspace());
    }
}
