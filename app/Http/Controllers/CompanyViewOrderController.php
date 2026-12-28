<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Views\ReorderViews;
use App\Enums\CrmEntity;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class CompanyViewOrderController
{
    public function update(Request $request, CompaniesTable $table, ReorderViews $reorder, #[CurrentUser] User $user): RedirectResponse
    {
        $request->validate(['order' => ['required', 'array'], 'order.*' => ['string']]);

        $known = [...CrmEntity::Company->builtInViews(), ...$table->views($user, $table->workspace())->modelKeys()];
        $reorder->execute($user, $table->workspace(), CrmEntity::Company, array_values(array_intersect($request->array('order'), $known)));

        return $table->redirect($user, $table->workspace());
    }
}
