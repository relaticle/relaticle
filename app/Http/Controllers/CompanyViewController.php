<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Views\DeleteSavedView;
use App\Actions\Views\UpdateSavedView;
use App\Http\Requests\CompanyTableRequest;
use App\Models\SavedView;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final readonly class CompanyViewController
{
    public function __construct(private CompaniesTable $table) {}

    public function store(CompanyTableRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $view = $this->table->createView($user, $this->table->workspace(), $request->string('name')->toString(), $request->state(), $request->openViewId());
        $this->toast('success', 'created', $view);

        return $this->table->redirect($user, $this->table->workspace());
    }

    public function update(Request $request, #[RouteParameter('view')] string $view, UpdateSavedView $update, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $saved = $this->table->views($user, $this->table->workspace())->find($view);

        $saved instanceof SavedView
            ? $this->toast('success', 'renamed', $update->execute($user, $saved, ['name' => $request->string('name')->toString()]))
            : $this->toast('warning', 'unavailable');

        return $this->table->redirect($user, $this->table->workspace());
    }

    public function destroy(CompanyTableRequest $request, #[RouteParameter('view')] string $view, DeleteSavedView $delete, #[CurrentUser] User $user): RedirectResponse
    {
        $saved = $this->table->views($user, $this->table->workspace())->find($view);

        if ($saved instanceof SavedView) {
            $delete->execute($user, $saved);
        }

        if ($request->openViewId() === $view) {
            $this->table->save($user, $this->table->workspace(), $request->state(), null);
        }

        $saved instanceof SavedView ? $this->toast('success', 'deleted', $saved) : $this->toast('warning', 'unavailable');

        return $this->table->redirect($user, $this->table->workspace());
    }

    private function toast(string $status, string $key, ?SavedView $view = null): void
    {
        Inertia::flash('toast', ['status' => $status, 'title' => __("filament/panel.tables.views.{$key}", ['name' => $view?->name])]);
    }
}
