<?php

declare(strict_types=1);

namespace App\Web\Favorites\Controllers;

use App\Actions\Favorites\CreateFavoriteFolder;
use App\Actions\Favorites\DeleteFavoriteFolder;
use App\Actions\Favorites\RenameFavoriteFolder;
use App\Attributes\ActiveWorkspace;
use App\Models\Favorite;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class FavoriteFolderController
{
    public function store(Request $request, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, CreateFavoriteFolder $create): RedirectResponse
    {
        $create->execute($user, $workspace, $request->string('name')->toString());

        return back();
    }

    public function update(Request $request, #[RouteParameter('folder')] string $folder, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RenameFavoriteFolder $rename): RedirectResponse
    {
        $rename->execute($user, $this->folder($user, $workspace, $folder), $request->string('name')->toString());

        return back();
    }

    public function destroy(#[RouteParameter('folder')] string $folder, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, DeleteFavoriteFolder $delete): RedirectResponse
    {
        $delete->execute($user, $this->folder($user, $workspace, $folder));

        return back();
    }

    private function folder(User $user, Workspace $workspace, string $id): Favorite
    {
        return Favorite::query()->ownedBy($user, $workspace->getKey())->folders()->findOrFail($id);
    }
}
