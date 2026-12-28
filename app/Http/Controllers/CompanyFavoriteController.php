<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Favorites\AddFavoriteRecord;
use App\Actions\Favorites\MoveFavorite;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\User;
use App\Services\Companies\CompaniesTable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class CompanyFavoriteController
{
    public function __construct(private CompaniesTable $table) {}

    /** Puts the company in a folder, or at the top level without one. */
    public function update(Request $request, #[RouteParameter('company')] string $company, #[CurrentUser] User $user, AddFavoriteRecord $add, MoveFavorite $move): RedirectResponse
    {
        $record = $this->company($company);
        $favorite = Favorite::ownedFor($user, $record);
        $folder = $request->filled('folder')
            ? Favorite::query()->ownedBy($user, $record->workspace_id)->folders()->findOrFail($request->string('folder')->toString())
            : null;

        $favorite instanceof Favorite ? $move->execute($user, $favorite, $folder) : $add->execute($user, $record, $folder);

        return back();
    }

    public function destroy(#[RouteParameter('company')] string $company, #[CurrentUser] User $user, RemoveFavoriteRecord $remove): RedirectResponse
    {
        $remove->execute($user, $this->company($company));

        return back();
    }

    private function company(string $id): Company
    {
        return Company::query()->whereBelongsTo($this->table->workspace())->findOrFail($id);
    }
}
