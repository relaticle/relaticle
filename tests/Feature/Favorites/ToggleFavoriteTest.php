<?php

declare(strict_types=1);

use App\Actions\Favorites\AddFavoriteRecord;
use App\Actions\Favorites\MoveFavorite;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Controllers\RecordFavoriteController;
use App\Web\Records\Presenters\RecordPageProps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    AddFavoriteRecord::class,
    RemoveFavoriteRecord::class,
    RecordFavoriteController::class,
    RecordPageProps::class,
    MoveFavorite::class,
    Favorite::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

dataset('favoritable pages', [
    'company' => ['companies', fn (User $user, Workspace $workspace): Company => Company::factory()->recycle([$user, $workspace])->create()],
    'person' => ['people', fn (User $user, Workspace $workspace): People => People::factory()->recycle([$user, $workspace])->create()],
    'opportunity' => ['opportunities', fn (User $user, Workspace $workspace): Opportunity => Opportunity::factory()->recycle([$user, $workspace])->create()],
]);

function starRecord(string $records, Model $record, ?Favorite $folder = null): TestResponse
{
    return test()->put(route('app.records.favorite.update', ['workspace' => test()->workspace, 'records' => $records, 'record' => $record]), ['folder' => $folder?->getKey()]);
}

function unstarRecord(string $records, Model $record): TestResponse
{
    return test()->delete(route('app.records.favorite.destroy', ['workspace' => test()->workspace, 'records' => $records, 'record' => $record]));
}

/** @return array{isStarred: bool, folder: ?string, folders: list<array{id: string, name: string}>} */
function favoriteProp(Company $company): array
{
    return test()->get(route('app.companies.view', ['workspace' => test()->workspace, 'record' => $company]))->assertOk()->inertiaProps('favorite');
}

it('stars a :dataset from its record page', function (string $records, Closure $make): void {
    $record = $make($this->user, $this->workspace);

    starRecord($records, $record)->assertRedirect();

    $favorite = Favorite::query()->ownedBy($this->user, $this->workspace->getKey())->sole();

    expect($favorite->record_type)->toBe($record->getMorphClass())
        ->and($favorite->record_id)->toBe($record->getKey())
        ->and($favorite->parent_id)->toBeNull();
})->with('favoritable pages');

it('refuses a star on a trashed :dataset', function (string $records, Closure $make): void {
    $record = $make($this->user, $this->workspace);
    $record->delete();

    starRecord($records, $record)->assertNotFound();

    expect(fn (): mixed => resolve(AddFavoriteRecord::class)->execute($this->user, $record))->toThrow(HttpException::class)
        ->and(Favorite::query()->ownedBy($this->user, $this->workspace->getKey())->exists())->toBeFalse();
})->with('favoritable pages');

it('tells the page whether the record is starred', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    expect(favoriteProp($company)['isStarred'])->toBeFalse();

    starRecord('companies', $company)->assertRedirect();

    expect(favoriteProp($company)['isStarred'])->toBeTrue();
});

it('un-stars a record', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    starRecord('companies', $company)->assertRedirect();
    unstarRecord('companies', $company)->assertRedirect();

    expect(Favorite::query()->ownedBy($this->user, $this->workspace->getKey())->count())->toBe(0);
});

it('does not duplicate a favorite starred twice', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    resolve(AddFavoriteRecord::class)->execute($this->user, $company);
    resolve(AddFavoriteRecord::class)->execute($this->user, $company);
    starRecord('companies', $company)->assertRedirect();

    expect(Favorite::query()->ownedBy($this->user, $this->workspace->getKey())->count())->toBe(1);
});

it('puts a new favorite above existing items', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $existing = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 2);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    $favorite = resolve(AddFavoriteRecord::class)->execute($this->user, $company);

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$favorite->getKey(), $folder->getKey(), $existing->getKey()]);
});

it('sends the folders a favorite can move to and the folder it sits in', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    favoriteFor($this->user, $this->workspace, $company, 1);

    expect(favoriteProp($company)['folders'])->toBe([]);

    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 2);
    favoriteFolderFor(User::factory()->withWorkspace()->create(), $this->workspace, 'Theirs', 1);
    starRecord('companies', $company, $folder)->assertRedirect();

    expect(favoriteProp($company))->toBe(['isStarred' => true, 'folder' => $folder->getKey(), 'folders' => [['id' => (string) $folder->getKey(), 'name' => 'Q4 renewals']]]);
});

it('moves a favorite to the end of a folder and back to the end of the top level', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $inFolder = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 1, $folder);
    $favorite = favoriteFor($this->user, $this->workspace, $company, 2);
    $last = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 3);

    starRecord('companies', $company, $folder)->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace, $folder))->toBe([$inFolder->getKey(), $favorite->getKey()]);

    starRecord('companies', $company)->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$folder->getKey(), $last->getKey(), $favorite->getKey()]);
});

it("refuses moving a favorite into another member's folder", function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $favorite = favoriteFor($this->user, $this->workspace, $company, 1);
    $foreign = favoriteFolderFor(User::factory()->withWorkspace()->create(), $this->workspace, 'Theirs', 1);

    expect(fn (): mixed => resolve(MoveFavorite::class)->execute($this->user, $favorite, $foreign))
        ->toThrow(HttpException::class);
    starRecord('companies', $company, $foreign)->assertNotFound();

    expect($favorite->refresh()->parent_id)->toBeNull();
});

it('adds a favorite straight into a chosen folder once a folder exists', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $inFolder = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 1, $folder);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    starRecord('companies', $company, $folder)->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace, $folder))->toBe([Favorite::ownedFor($this->user, $company)->getKey(), $inFolder->getKey()]);
});

it('adds a favorite to the top level from the folder picker', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    starRecord('companies', $company)->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([Favorite::ownedFor($this->user, $company)->getKey(), $folder->getKey()]);
});

it("refuses adding a favorite into another member's folder", function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $foreign = favoriteFolderFor(User::factory()->withWorkspace()->create(), $this->workspace, 'Theirs', 1);

    expect(fn (): mixed => resolve(AddFavoriteRecord::class)->execute($this->user, $company, $foreign))
        ->toThrow(HttpException::class);

    expect(Favorite::ownedFor($this->user, $company))->toBeNull();
});

it('un-stars a favorite that sits in a folder', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    starRecord('companies', $company)->assertRedirect();
    expect(Favorite::ownedFor($this->user, $company)->parent_id)->toBeNull();

    starRecord('companies', $company, $folder)->assertRedirect();
    unstarRecord('companies', $company)->assertRedirect();

    expect(Favorite::ownedFor($this->user, $company))->toBeNull();
});

it('reads the favorites table a fixed number of times per record page render', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    favoriteFor($this->user, $this->workspace, $company, 0);
    $reads = function () use ($company): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('app.companies.view', ['workspace' => $this->workspace, 'record' => $company]))->assertOk();
        DB::disableQueryLog();

        return collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], '"favorites"'))->count();
    };

    favoriteFolderFor($this->user, $this->workspace, 'Folder 1', 1);
    $withOne = $reads();

    foreach (range(2, 6) as $position) {
        favoriteFolderFor($this->user, $this->workspace, "Folder {$position}", $position);
        favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), $position + 10);
    }

    expect($reads())->toBe($withOne)->toBeLessThanOrEqual(4);
});

it("refuses starring another workspace's record", function (): void {
    $outsider = User::factory()->withWorkspace()->create();
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    expect(fn (): mixed => resolve(AddFavoriteRecord::class)->execute($outsider, $company))
        ->toThrow(HttpException::class);

    expect(Favorite::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses un-starring for a member who left the workspace', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    favoriteFor($member, $this->workspace, $company, 1);
    $this->workspace->users()->detach($member);
    $member->unsetRelation('workspaces');

    expect(fn (): mixed => resolve(RemoveFavoriteRecord::class)->execute($member, $company))
        ->toThrow(HttpException::class);

    expect(Favorite::query()->withoutGlobalScopes()->whereBelongsTo($member)->count())->toBe(1);
});
