<?php

declare(strict_types=1);

namespace App\Web\Favorites\Controllers;

use App\Actions\Favorites\CreateFavoriteFolder;
use App\Actions\Favorites\DeleteFavoriteFolder;
use App\Actions\Favorites\RenameFavoriteFolder;
use App\Models\Favorite;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class FavoriteFolderController
{
    public function __construct(private CurrentWorkspace $current) {}

    public function store(Request $request, #[CurrentUser] User $user, CreateFavoriteFolder $create): RedirectResponse
    {
        $create->execute($user, $this->workspace(), $request->string('name')->toString());

        return back();
    }

    public function update(Request $request, #[RouteParameter('folder')] string $folder, #[CurrentUser] User $user, RenameFavoriteFolder $rename): RedirectResponse
    {
        $rename->execute($user, $this->folder($user, $folder), $request->string('name')->toString());

        return back();
    }

    public function destroy(#[RouteParameter('folder')] string $folder, #[CurrentUser] User $user, DeleteFavoriteFolder $delete): RedirectResponse
    {
        $delete->execute($user, $this->folder($user, $folder));

        return back();
    }

    private function folder(User $user, string $id): Favorite
    {
        return Favorite::query()->ownedBy($user, $this->workspace()->getKey())->folders()->findOrFail($id);
    }

    private function workspace(): Workspace
    {
        $workspace = $this->current->get();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }
}
