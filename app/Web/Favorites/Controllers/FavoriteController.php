<?php

declare(strict_types=1);

namespace App\Web\Favorites\Controllers;

use App\Actions\Favorites\MoveFavorite;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class FavoriteController
{
    public function __construct(private CurrentWorkspace $current) {}

    public function update(Request $request, #[RouteParameter('favorite')] string $favorite, #[CurrentUser] User $user, MoveFavorite $move): RedirectResponse
    {
        $neighbour = fn (string $side): ?Favorite => $request->filled($side) ? $this->owned($user)->find($request->string($side)->toString()) : null;
        $folder = $request->filled('folder') ? $this->owned($user)->folders()->findOrFail($request->string('folder')->toString()) : null;

        $move->execute($user, $this->owned($user)->findOrFail($favorite), $folder, $neighbour('after'), $neighbour('before'));

        return back();
    }

    public function destroy(#[RouteParameter('favorite')] string $favorite, #[CurrentUser] User $user, RemoveFavoriteRecord $remove): RedirectResponse
    {
        $record = $this->owned($user)->findOrFail($favorite)->record()->withTrashed()->first();

        abort_unless($record instanceof Company || $record instanceof People || $record instanceof Opportunity, 404);

        $remove->execute($user, $record);

        return back();
    }

    /**
     * @return Builder<Favorite>
     */
    private function owned(User $user): Builder
    {
        $workspace = $this->current->get();
        abort_unless($workspace instanceof Workspace, 404);

        return Favorite::query()->ownedBy($user, $workspace->getKey());
    }
}
