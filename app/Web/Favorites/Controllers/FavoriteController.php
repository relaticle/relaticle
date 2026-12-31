<?php

declare(strict_types=1);

namespace App\Web\Favorites\Controllers;

use App\Actions\Favorites\MoveFavorite;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Attributes\ActiveWorkspace;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class FavoriteController
{
    public function update(Request $request, #[RouteParameter('favorite')] string $favorite, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, MoveFavorite $move): RedirectResponse
    {
        $neighbour = fn (string $side): ?Favorite => $request->filled($side) ? $this->owned($user, $workspace)->find($request->string($side)->toString()) : null;
        $folder = $request->filled('folder') ? $this->owned($user, $workspace)->folders()->findOrFail($request->string('folder')->toString()) : null;

        $move->execute($user, $this->owned($user, $workspace)->findOrFail($favorite), $folder, $neighbour('after'), $neighbour('before'));

        return back();
    }

    public function destroy(#[RouteParameter('favorite')] string $favorite, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RemoveFavoriteRecord $remove): RedirectResponse
    {
        $record = $this->owned($user, $workspace)->findOrFail($favorite)->record()->withTrashed()->first();

        abort_unless($record instanceof Company || $record instanceof People || $record instanceof Opportunity, 404);

        $remove->execute($user, $record);

        return back();
    }

    /**
     * @return Builder<Favorite>
     */
    private function owned(User $user, Workspace $workspace): Builder
    {
        return Favorite::query()->ownedBy($user, $workspace->getKey());
    }
}
