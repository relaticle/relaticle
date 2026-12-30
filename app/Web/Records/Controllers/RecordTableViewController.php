<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Views\DeleteSavedView;
use App\Actions\Views\UpdateSavedView;
use App\Domain\Records\Support\RecordTable;
use App\Models\SavedView;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final readonly class RecordTableViewController
{
    public function __construct(private RecordTable $table) {}

    public function store(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $view = $this->table->createView($records, $user, $this->table->workspace(), $request->string('name')->toString(), $request->state(), $request->openViewId());
        $this->toast('success', 'created', $view);

        return $this->table->redirect($records, $user, $this->table->workspace());
    }

    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('view')] string $view, UpdateSavedView $update, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:255']]);

        $saved = $this->table->views($records, $user, $this->table->workspace())->find($view);

        $saved instanceof SavedView
            ? $this->toast('success', 'renamed', $update->execute($user, $saved, ['name' => $request->string('name')->toString()]))
            : $this->toast('warning', 'unavailable');

        return $this->table->redirect($records, $user, $this->table->workspace());
    }

    public function destroy(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[RouteParameter('view')] string $view, DeleteSavedView $delete, #[CurrentUser] User $user): RedirectResponse
    {
        $saved = $this->table->views($records, $user, $this->table->workspace())->find($view);

        if ($saved instanceof SavedView) {
            $delete->execute($user, $saved);
        }

        if ($request->openViewId() === $view) {
            $this->table->save($records, $user, $this->table->workspace(), $request->state(), null);
        }

        $saved instanceof SavedView ? $this->toast('success', 'deleted', $saved) : $this->toast('warning', 'unavailable');

        return $this->table->redirect($records, $user, $this->table->workspace());
    }

    private function toast(string $status, string $key, ?SavedView $view = null): void
    {
        Inertia::flash('toast', ['status' => $status, 'title' => __("filament/panel.tables.views.{$key}", ['name' => $view?->name])]);
    }
}
