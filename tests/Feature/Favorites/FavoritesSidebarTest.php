<?php

declare(strict_types=1);

use App\Enums\CrmEntity;
use App\Enums\WorkspaceRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Livewire\App\FavoritesSidebarNav;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\Favorites\FavoritesQuery;
use App\Support\CanonicalRecordUrl;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Models\Sequence;

mutates(FavoritesSidebarNav::class, FavoritesQuery::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
});

it('lists favorites with their name and entity label', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Dana Whitfield']);
    favoriteFor($this->user, $this->workspace, $company, 1);
    favoriteFor($this->user, $this->workspace, $person, 2);
    $urls = new CanonicalRecordUrl;

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSee(__('favorites.group'))
        ->assertSeeInOrder(['Acme Corp', CrmEntity::Company->label(), 'Dana Whitfield', CrmEntity::People->label()])
        ->assertSeeHtml('href="'.e($urls->buildOrFail(CrmEntity::Company, $company->getKey(), $this->workspace)).'"')
        ->assertSeeHtml('href="'.e($urls->buildOrFail(CrmEntity::People, $person->getKey(), $this->workspace)).'"');
});

it('lists a starred sequence until it is removed', function (): void {
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);
    favoriteFor($this->user, $this->workspace, $sequence, 1);

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSee('Renewal follow-up')
        ->assertSeeHtml('/sequences/'.$sequence->id)
        ->call('removeFavorite', Favorite::query()->sole()->id)
        ->assertDontSee('Renewal follow-up');

    expect(Favorite::query()->exists())->toBeFalse();
});

it('drops a starred sequence that is :dataset', function (Closure $change): void {
    $colleague = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);
    favoriteFor($colleague, $this->workspace, $sequence, 1);
    $this->actingAs($colleague);
    $sidebar = Livewire::test(FavoritesSidebarNav::class)->assertSee('Renewal follow-up');

    $change($sequence);

    $sidebar->dispatch('refresh-favorites')->assertDontSee('Renewal follow-up');
})->with([
    'hidden from its reader' => [fn (Sequence $sequence) => $sequence->update(['access' => SequenceAccess::None])],
    'archived' => [fn (Sequence $sequence) => $sequence->update(['archived_at' => now()])],
    'deleted' => [fn (Sequence $sequence) => $sequence->delete()],
]);

it('marks a company favorite with its logo and names the type for screen readers', function (): void {
    config(['services.brandfetch.client_id' => 'test-client']);
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $branded = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $branded->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    $plain = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Globex Inc']);
    favoriteFor($this->user, $this->workspace, $branded, 2);
    favoriteFor($this->user, $this->workspace, $plain, 3);
    favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 1, $folder);
    favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 2, $folder);

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSeeHtml('src="'.e($branded->fresh()->logo).'"')
        ->assertSeeHtml('aria-label="Acme Corp, '.e(CrmEntity::Company->label()).'"')
        ->assertSeeHtml('aria-label="Globex Inc, '.e(CrmEntity::Company->label()).'"');
});

it('draws a person photo round and a company logo square', function (): void {
    Storage::fake('local');
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $company->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);
    $person = People::factory()->recycle([$this->user, $this->workspace])->withAvatar()->create();
    favoriteFor($this->user, $this->workspace, $company, 1);
    favoriteFor($this->user, $this->workspace, $person, 2);

    $html = Livewire::test(FavoritesSidebarNav::class)->html();
    $classOf = function (string $src) use ($html): string {
        preg_match('/<img[^>]*src="'.preg_quote(e($src), '/').'"[^>]*class="([^"]*)"/s', $html, $match);

        return $match[1] ?? '';
    };

    expect($classOf($person->getFilamentAvatarUrl()))->toContain('rounded-full')->not->toContain('rounded-[3px]')
        ->and($classOf($company->fresh()->logo))->toContain('rounded-[3px]')->not->toContain('rounded-full');
});

it('hides the group while there is no favorite and no folder', function (): void {
    Livewire::test(FavoritesSidebarNav::class)
        ->assertDontSeeHtml('fi-sidebar-group-btn')
        ->assertDontSee(__('favorites.actions.new_folder'));
});

it('shows the group with only an empty folder', function (): void {
    favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSeeHtml('fi-sidebar-group-btn')
        ->assertSee(__('favorites.actions.new_folder'))
        ->assertSee('Q4 renewals')
        ->assertSee(__('favorites.folders.empty'));
});

it('shows the group when the only favorite sits in a folder', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']), 1, $folder);

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSee(__('favorites.actions.new_folder'))
        ->assertSeeInOrder(['Q4 renewals', 'Acme Corp']);
});

it('lists a folder with its favorites between top-level favorites', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 2);
    $companies = Company::factory()->recycle([$this->user, $this->workspace])
        ->forEachSequence(['name' => 'Acme Corp'], ['name' => 'Globex expansion'], ['name' => 'Initech renewal'])
        ->create();
    favoriteFor($this->user, $this->workspace, $companies[0], 1);
    favoriteFor($this->user, $this->workspace, $companies[2], 1, $folder);
    favoriteFor($this->user, $this->workspace, $companies[1], 3);

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSeeInOrder(['Acme Corp', 'Q4 renewals', 'Initech renewal', 'Globex expansion'])
        ->assertSeeHtml("toggleCollapsedGroup('favorites-folder:{$folder->getKey()}')");
});

it('hides a trashed record and shows it again in its old place once restored', function (): void {
    $companies = Company::factory()->recycle([$this->user, $this->workspace])
        ->forEachSequence(['name' => 'Acme Corp'], ['name' => 'Globex Inc'], ['name' => 'Initech Ltd'])
        ->create();

    foreach ($companies as $index => $company) {
        favoriteFor($this->user, $this->workspace, $company, $index + 1);
    }

    $companies[1]->delete();

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSeeInOrder(['Acme Corp', 'Initech Ltd'])
        ->assertDontSee('Globex Inc');

    $companies[1]->restore();

    Livewire::test(FavoritesSidebarNav::class)
        ->assertSeeInOrder(['Acme Corp', 'Globex Inc', 'Initech Ltd']);
});

it("shows only the signed-in member's favorites in the current workspace", function (): void {
    $other = User::factory()->withWorkspace()->create();
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    favoriteFor($other, $this->workspace, $company, 1);

    $secondWorkspace = Workspace::factory()->create();
    $foreign = Company::factory()->create(['workspace_id' => $secondWorkspace->getKey(), 'name' => 'Globex Inc']);
    favoriteFor($this->user, $secondWorkspace, $foreign, 1);

    Livewire::test(FavoritesSidebarNav::class)
        ->assertDontSee('Acme Corp')
        ->assertDontSee('Globex Inc')
        ->assertDontSeeHtml('fi-sidebar-group-btn');
});

it('repaints when a record page changes a favorite', function (): void {
    $sidebar = Livewire::test(FavoritesSidebarNav::class)->assertDontSee('Acme Corp');

    favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']), 1);

    $sidebar->dispatch('refresh-favorites')->assertSee('Acme Corp');
});

it('removes a favorite from the sidebar', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $favorite = favoriteFor($this->user, $this->workspace, $company, 1);

    Livewire::test(FavoritesSidebarNav::class)
        ->call('removeFavorite', $favorite->getKey())
        ->assertDispatched('favorites-updated');

    expect(Favorite::query()->whereKey($favorite->getKey())->exists())->toBeFalse();
});

it('moves a favorite past a neighbour and offers one menu for every row', function (): void {
    favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $first = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']), 2);
    $last = favoriteFor($this->user, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Globex Inc']), 3);

    $sidebar = Livewire::test(FavoritesSidebarNav::class);

    expect(substr_count($sidebar->html(), 'aria-haspopup="menu"'))->toBe(3)
        ->and(substr_count($sidebar->html(), 'fi-sidebar-favorite-menu'))->toBe(1);

    $sidebar
        ->call('move', $last->getKey(), null, null, $first->getKey())
        ->assertSeeInOrder(['Q4 renewals', 'Globex Inc', 'Acme Corp']);
});

it('removes a favorite whose record was trashed meanwhile', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $favorite = favoriteFor($this->user, $this->workspace, $company, 1);
    $company->delete();

    Livewire::test(FavoritesSidebarNav::class)
        ->call('removeFavorite', $favorite->getKey())
        ->assertDispatched('favorites-updated');

    expect(Favorite::query()->whereKey($favorite->getKey())->exists())->toBeFalse();
});

it("ignores removing another member's favorite", function (): void {
    $other = User::factory()->withWorkspace()->create();
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $favorite = favoriteFor($other, $this->workspace, $company, 1);

    Livewire::test(FavoritesSidebarNav::class)
        ->call('removeFavorite', $favorite->getKey())
        ->assertNotDispatched('favorites-updated');

    expect(Favorite::query()->withoutGlobalScopes()->whereKey($favorite->getKey())->exists())->toBeTrue();
});

it('renders the favorites group in the app sidebar above the chats', function (): void {
    $html = $this->get(Dashboard::getUrl(tenant: $this->workspace))->assertOk()->getContent();

    expect(strpos($html, 'fi-sidebar-favorites'))->not->toBeFalse()
        ->toBeLessThan(strpos($html, 'fi-sidebar-chats'));
});

it('hides a favorite once the member may no longer view its record', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => 'member']);
    $this->actingAs($member);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    favoriteFor($member, $this->workspace, $company, 1);

    Livewire::test(FavoritesSidebarNav::class)->assertSee('Acme Corp');

    $this->workspace->users()->detach($member);
    $member->unsetRelation('workspaces');

    Livewire::test(FavoritesSidebarNav::class)->assertDontSee('Acme Corp');
});

it('forgets a favorite when its record is deleted for good', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $favorite = favoriteFor($this->user, $this->workspace, $company, 1);
    $company->delete();

    livewire(ListCompanies::class)
        ->filterTable('trashed', false)
        ->selectTableRecords([$company])
        ->callAction([['name' => 'forceDelete', 'context' => ['table' => true, 'bulk' => true]]]);

    expect(Company::withTrashed()->whereKey($company->getKey())->exists())->toBeFalse()
        ->and(Favorite::query()->withoutGlobalScopes()->whereKey($favorite->getKey())->exists())->toBeFalse();
});
