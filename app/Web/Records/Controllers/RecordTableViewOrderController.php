<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Views\ReorderViews;
use App\Domain\Records\Support\RecordTable;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class RecordTableViewOrderController
{
    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, RecordTable $table, ReorderViews $reorder, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        $known = [...$records->entity()->builtInViews(), ...$table->views($records, $user, $table->workspace())->modelKeys()];
        $reorder->execute($user, $table->workspace(), $records->entity(), array_values(array_intersect($request->array('order'), $known)));

        return $table->redirect($records, $user, $table->workspace());
    }
}
