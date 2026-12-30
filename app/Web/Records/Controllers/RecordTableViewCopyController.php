<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Views\DuplicateSavedView;
use App\Domain\Records\Support\RecordTable;
use App\Models\SavedView;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class RecordTableViewCopyController
{
    public function store(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('view')] string $view, RecordTable $table, DuplicateSavedView $duplicate, #[CurrentUser] User $user): RedirectResponse
    {
        $saved = $table->views($records, $user, $table->workspace())->find($view);

        Inertia::flash('toast', $saved instanceof SavedView
            ? ['status' => 'success', 'title' => __('filament/panel.tables.views.duplicated', ['name' => $duplicate->execute($user, $saved)->name])]
            : ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);

        return $table->redirect($records, $user, $table->workspace());
    }
}
