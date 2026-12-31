<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Actions\SaveRecordTable;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Requests\RecordTableRequest;
use App\Web\Records\Support\RecordListAddress;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final readonly class RecordTableController
{
    public function update(#[RouteParameter('records')] RecordPage $records, RecordTableRequest $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, SaveRecordTable $save, RecordListAddress $address): RedirectResponse
    {
        if (! $save->execute($user, $workspace, $records->entity(), $request->state(), $request->openViewId())) {
            Inertia::flash('toast', ['status' => 'warning', 'title' => __('filament/panel.tables.views.unavailable')]);
        }

        return redirect()->to($address->of($user, $workspace, $records->entity(), $request->integer('page', 1)));
    }
}
