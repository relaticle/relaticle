<?php

declare(strict_types=1);

namespace App\Web\Records\Controllers;

use App\Actions\Favorites\AddFavoriteRecord;
use App\Actions\Favorites\MoveFavorite;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Attributes\ActiveWorkspace;
use App\Domain\Records\Queries\RecordsQuery;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class RecordFavoriteController
{
    public function __construct(private RecordsQuery $query) {}

    public function update(#[RouteParameter('records')] RecordPage $records, Request $request, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, AddFavoriteRecord $add, MoveFavorite $move): RedirectResponse
    {
        $found = $this->record($workspace, $records, $record);
        $favorite = Favorite::ownedFor($user, $found);
        $folder = $request->filled('folder')
            ? Favorite::query()->ownedBy($user, $found->workspace_id)->folders()->findOrFail($request->string('folder')->toString())
            : null;

        $favorite instanceof Favorite ? $move->execute($user, $favorite, $folder) : $add->execute($user, $found, $folder);

        return back();
    }

    public function destroy(#[RouteParameter('records')] RecordPage $records, #[RouteParameter('record')] string $record, #[CurrentUser] User $user, #[ActiveWorkspace] Workspace $workspace, RemoveFavoriteRecord $remove): RedirectResponse
    {
        $remove->execute($user, $this->record($workspace, $records, $record));

        return back();
    }

    private function record(Workspace $workspace, RecordPage $records, string $id): Company|People|Opportunity
    {
        $record = $this->query->find($workspace, $records->entity(), $id);
        abort_if($record->trashed(), 404);

        return $record;
    }
}
