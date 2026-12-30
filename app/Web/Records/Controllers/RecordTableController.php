<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class RecordTableController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, RecordTable $table, #[CurrentUser] User $user): RedirectResponse
    {
        if (! $table->save($records, $user, $table->workspace(), $request->state(), $request->openViewId())) {
            Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);
        }

        return $table->redirect($records, $user, $table->workspace(), $request->integer('page', 1));
    }
}
