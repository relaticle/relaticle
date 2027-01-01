<?php

declare(strict_types=1);

use App\Actions\Favorites\CreateFavoriteFolder;
use App\Actions\Favorites\DeleteFavoriteFolder;
use App\Actions\Favorites\RenameFavoriteFolder;
use App\Enums\FavoriteKind;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\User;
use App\Web\Favorites\Controllers\FavoriteFolderController;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    CreateFavoriteFolder::class,
    RenameFavoriteFolder::class,
    DeleteFavoriteFolder::class,
    FavoriteFolderController::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

/** @return list<array<string, mixed>> */
function sidebarFavorites(): array
{
    return test()->get(route('app.companies.index', test()->workspace))->assertOk()->inertiaProps('favorites');
}

function folderCompany(string $name): Company
{
    return Company::factory()->recycle([test()->user, test()->workspace])->create(['name' => $name]);
}

it('creates an empty folder after the first favorite', function (): void {
    $first = favoriteFor($this->user, $this->workspace, folderCompany('Acme Corp'), 1);

    $this->post(route('app.frame.folders.store', $this->workspace), ['name' => '  Q4 renewals  '])->assertRedirect()->assertSessionHasNoErrors();

    $folder = Favorite::query()->folders()->sole();
    expect($folder->name)->toBe('Q4 renewals')
        ->and(favoriteOrder($this->user, $this->workspace))->toBe([$first->getKey(), $folder->getKey()])
        ->and(collect(sidebarFavorites())->pluck('name')->all())->toBe(['Acme Corp', 'Q4 renewals']);
});

it('refuses a folder once the member has the most folders allowed', function (): void {
    foreach (range(1, Favorite::MAX_FOLDERS) as $position) {
        favoriteFolderFor($this->user, $this->workspace, "Folder {$position}", $position);
    }

    $this->post(route('app.frame.folders.store', $this->workspace), ['name' => 'One more'])->assertSessionHasErrors('name');

    expect(Favorite::query()->folders()->count())->toBe(Favorite::MAX_FOLDERS);
});

it('refuses a blank or too long folder name', function (string $name): void {
    $this->post(route('app.frame.folders.store', $this->workspace), ['name' => $name])->assertSessionHasErrors('name');

    expect(fn (): mixed => resolve(CreateFavoriteFolder::class)->execute($this->user, $this->workspace, $name))->toThrow(ValidationException::class);

    expect(Favorite::query()->folders()->count())->toBe(0);
})->with(['blank' => '   ', 'too long' => fn (): string => str_repeat('a', 61)]);

it('renames a folder', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Old', 1);

    $this->put(route('app.frame.folders.update', ['workspace' => $this->workspace, 'folder' => $folder]), ['name' => 'New'])->assertRedirect()->assertSessionHasNoErrors();

    expect($folder->refresh()->name)->toBe('New');
});

it('deletes a folder and moves its favorites to the end of the top level', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 2);
    $a = favoriteFor($this->user, $this->workspace, folderCompany('A'), 1);
    $b = favoriteFor($this->user, $this->workspace, folderCompany('B'), 1, $folder);
    $c = favoriteFor($this->user, $this->workspace, folderCompany('C'), 2, $folder);

    $this->delete(route('app.frame.folders.destroy', ['workspace' => $this->workspace, 'folder' => $folder]))->assertRedirect();

    expect(Favorite::query()->folders()->count())->toBe(0)
        ->and(favoriteOrder($this->user, $this->workspace))->toBe([$a->getKey(), $b->getKey(), $c->getKey()])
        ->and(Favorite::query()->whereNull('parent_id')->distinct()->count('position'))->toBe(3);
});

it('moves a trashed favorite out of a deleted folder too', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $company = folderCompany('Gone');
    $favorite = favoriteFor($this->user, $this->workspace, $company, 1, $folder);
    $company->delete();

    $this->delete(route('app.frame.folders.destroy', ['workspace' => $this->workspace, 'folder' => $folder]))->assertRedirect();

    expect($favorite->refresh()->parent_id)->toBeNull();

    $company->restore();

    expect(collect(sidebarFavorites())->pluck('name')->all())->toBe(['Gone']);
});

it('refuses renaming or deleting another member\'s folder', function (): void {
    $other = User::factory()->create();
    $this->workspace->users()->attach($other, ['role' => 'admin']);
    $folder = favoriteFolderFor($other, $this->workspace, 'Theirs', 1);

    expect(fn (): mixed => resolve(RenameFavoriteFolder::class)->execute($this->user, $folder, 'Mine'))->toThrow(HttpException::class);
    expect(fn (): mixed => resolve(DeleteFavoriteFolder::class)->execute($this->user, $folder))->toThrow(HttpException::class);

    expect($folder->refresh()->name)->toBe('Theirs');
});

it('refuses a folder in a workspace the member does not belong to', function (): void {
    $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;

    $this->post(route('app.frame.folders.store', $otherWorkspace), ['name' => 'Theirs'])->assertNotFound();
    expect(fn (): mixed => resolve(CreateFavoriteFolder::class)->execute($this->user, $otherWorkspace, 'Theirs'))->toThrow(HttpException::class);

    expect(Favorite::query()->withoutGlobalScopes()->folders()->exists())->toBeFalse();
});

it('stores every kind of favorite the database shape allows', function (): void {
    foreach (FavoriteKind::cases() as $kind) {
        $favorite = match ($kind) {
            FavoriteKind::Record => favoriteFor($this->user, $this->workspace, folderCompany('Acme Corp'), 1),
            FavoriteKind::Folder => favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 2),
        };

        expect($favorite->fresh()->kind)->toBe($kind);
    }
});
