<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Views\ReorderViews;
use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\TableViewsQuery;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Support\RecordListAddress;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class RecordTableViewOrderController
{
    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, TableViewsQuery $views, ReorderViews $reorder, RecordListAddress $address): RedirectResponse
    {
        $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        $known = [...$records->entity()->builtInViews(), ...$views->get($user, $workspace, $records->entity())->modelKeys()];
        $reorder->execute($user, $workspace, $records->entity(), array_values(array_intersect($request->array('order'), $known)));

        return redirect()->to($address->of($user, $workspace, $records->entity()));
    }
}
