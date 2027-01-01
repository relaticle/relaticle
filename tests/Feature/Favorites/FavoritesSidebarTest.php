<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Favorites\FavoritesQuery;
use App\Support\CanonicalRecordUrl;
use App\Web\Favorites\Controllers\FavoriteController;
use App\Web\Favorites\Controllers\FavoriteFolderController;
use App\Web\Frame\Presenters\SidebarFavorites;
use Illuminate\Support\Facades\Storage;

mutates(FavoriteController::class, FavoriteFolderController::class, FavoritesQuery::class, SidebarFavorites::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

/** @return list<array<string, mixed>> */
function sidebarTree(): array
{
    return test()->get(route('app.companies.index', test()->workspace))->assertOk()->inertiaProps('favorites');
}

/** @return list<string> */
function sidebarNames(): array
{
    return collect(sidebarTree())->flatMap(fn (array $row): array => [$row['name'], ...array_column($row['items'] ?? [], 'name')])->all();
}

it('lists favorites with their name, entity label and address', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Dana Whitfield']);
    favoriteFor($this->user, $this->workspace, $company, 1);
    favoriteFor($this->user, $this->workspace, $person, 2);
    $urls = new CanonicalRecordUrl;

    expect(array_map(fn (array $row): array => [$row['name'], $row['kind'], $row['url']], sidebarTree()))->toBe([
        ['Acme Corp', CrmEntity::Company->label(), $urls->build(CrmEntity::Company, $company->getKey(), $this->workspace)],
        ['Dana Whitfield', CrmEntity::People->label(), $urls->build(CrmEntity::People, $person->getKey(), $this->workspace)],
    ]);
});

it('sends a company logo square and a person photo round', function (): void {
    Storage::fake('local');
    config(['services.brandfetch.client_id' => 'test-client']);
    $branded = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $branded->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    $person = People::factory()->recycle([$this->user, $this->workspace])->withAvatar()->create();
    favoriteFor($this->user, $this->workspace, $branded, 1);
    favoriteFor($this->user, $this->workspace, $person, 2);

    expect(array_map(fn (array $row): array => [$row['image'], $row['isRound']], sidebarTree()))->toBe([
        [$branded->fresh()->logo, false],
        [$person->getFilamentAvatarUrl(), true],
    ]);
});

it('sends no favorites while there is no favorite and no folder', function (): void {
    expect(sidebarTree())->toBe([]);
});

it('sends an empty folder', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);

    expect(sidebarTree())->toBe([['id' => (string) $folder->getKey(), 'name' => 'Q4 renewals', 'items' => []]]);
});

it('lists a folder with its favorites between top-level favorites', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 2);
    $companies = Company::factory()->recycle([$this->user, $this->workspace])
        ->forEachSequence(['name' => 'Acme Corp'], ['name' => 'Globex expansion'], ['name' => 'Initech renewal'])
        ->create();
    favoriteFor($this->user, $this->workspace, $companies[0], 1);
    favoriteFor($this->user, $this->workspace, $companies[2], 1, $folder);
    favoriteFor($this->user, $this->workspace, $companies[1], 3);

    expect(sidebarNames())->toBe(['Acme Corp', 'Q4 renewals', 'Initech renewal', 'Globex expansion'])
        ->and(sidebarTree()[1]['id'])->toBe((string) $folder->getKey());
});

it('hides a trashed record and shows it again in its old place once restored', function (): void {
    $companies = Company::factory()->recycle([$this->user, $this->workspace])
        ->forEachSequence(['name' => 'Acme Corp'], ['name' => 'Globex Inc'], ['name' => 'Initech Ltd'])
        ->create();

    foreach ($companies as $index => $company) {
        favoriteFor($this->user, $this->workspace, $company, $index + 1);
    }

    $companies[1]->delete();

    expect(sidebarNames())->toBe(['Acme Corp', 'Initech Ltd']);

    $companies[1]->restore();

    expect(sidebarNames())->toBe(['Acme Corp', 'Globex Inc', 'Initech Ltd']);
});

it("shows only the signed-in member's favorites in the current workspace", function (): void {
    $other = User::factory()->withWorkspace()->create();
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    favoriteFor($other, $this->workspace, $company, 1);

    $secondWorkspace = Workspace::factory()->create();
    $foreign = Company::factory()->create(['workspace_id' => $secondWorkspace->getKey(), 'name' => 'Globex Inc']);
    favoriteFor($this->user, $secondWorkspace, $foreign, 1);

    expect(sidebarTree())->toBe([]);
});

it('removes a favorite from the sidebar, also one whose record was trashed meanwhile', function (bool $trashed): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $favorite = favoriteFor($this->user, $this->workspace, $company, 1);
    if ($trashed) {
        $company->delete();
    }

    $this->delete(route('app.frame.favorites.destroy', ['workspace' => $this->workspace, 'favorite' => $favorite]))->assertRedirect();

    expect(Favorite::query()->whereKey($favorite->getKey())->exists())->toBeFalse();
})->with(['live' => false, 'trashed' => true]);

it("ignores removing another member's favorite", function (): void {
    $other = User::factory()->withWorkspace()->create();
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $favorite = favoriteFor($other, $this->workspace, $company, 1);

    $this->delete(route('app.frame.favorites.destroy', ['workspace' => $this->workspace, 'favorite' => $favorite]))->assertNotFound();

    expect(Favorite::query()->withoutGlobalScopes()->whereKey($favorite->getKey())->exists())->toBeTrue();
});

it('moves a favorite past a neighbour', function (): void {
    favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $first = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']), 2);
    $last = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Globex Inc']), 3);

    $this->put(route('app.frame.favorites.update', ['workspace' => $this->workspace, 'favorite' => $last]), ['folder' => null, 'after' => null, 'before' => $first->getKey()])->assertRedirect();

    expect(sidebarNames())->toBe(['Q4 renewals', 'Globex Inc', 'Acme Corp']);
});

it('hides a favorite once the member may no longer view its record', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    favoriteFor($member, $this->workspace, $company, 1);

    expect(resolve(SidebarFavorites::class)->tree($member, $this->workspace))->toHaveCount(1);

    $this->workspace->users()->detach($member);
    $member->unsetRelation('workspaces');

    expect(resolve(SidebarFavorites::class)->tree($member, $this->workspace))->toBe([]);
    $this->actingAs($member)->get(route('app.companies.index', $this->workspace))->assertNotFound();
});

it('forgets a favorite when its record is deleted for good', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $favorite = favoriteFor($this->user, $this->workspace, $company, 1);
    $company->delete();

    $this->postJson(route('app.records.records.update', ['workspace' => $this->workspace, 'records' => 'companies', 'change' => 'force-delete']), ['ids' => [$company->getKey()]])->assertOk();

    expect(Company::withTrashed()->whereKey($company->getKey())->exists())->toBeFalse()
        ->and(Favorite::query()->withoutGlobalScopes()->whereKey($favorite->getKey())->exists())->toBeFalse();
});
