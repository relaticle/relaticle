<?php

declare(strict_types=1);

use App\Actions\Favorites\AddFavoriteRecord;
use App\Actions\Favorites\RemoveFavoriteRecord;
use App\Actions\Views\DeleteSavedView;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Filament\Resources\CompanyResource\Pages\ListCompanies;
use App\Livewire\App\CommandMenu;
use App\Livewire\App\FavoritesSidebarNav;
use App\Models\Favorite;
use App\Models\SavedView;
use App\Models\User;
use Filament\Facades\Filament;

mutates(AddFavoriteRecord::class, RemoveFavoriteRecord::class, DeleteSavedView::class, Favorite::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    $this->view = SavedView::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $this->user->getKey(), 'entity' => CrmEntity::Company, 'name' => 'Enterprise accounts']);
    $this->favorites = fn () => Favorite::query()->ownedBy($this->user, $this->workspace->getKey());
});

it('adds and removes a saved view', function (): void {
    $menu = livewire(CommandMenu::class)
        ->call('setFavorite', true, $this->view->getKey())
        ->assertDispatched('refresh-favorites')
        ->assertDispatched('favorites-updated');

    expect(($this->favorites)()->sole())
        ->record_type->toBe('saved_view')
        ->record_id->toBe($this->view->getKey())
        ->and($menu->instance()->isFavorite($this->view->getKey()))->toBeTrue();

    $menu->call('setFavorite', false, $this->view->getKey());

    expect(($this->favorites)()->count())->toBe(0)
        ->and($menu->instance()->isFavorite($this->view->getKey()))->toBeFalse();
});

it('refuses a view of another member', function (): void {
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => 'member']);
    $theirs = SavedView::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $colleague->getKey(), 'entity' => CrmEntity::Company]);

    livewire(CommandMenu::class)->call('setFavorite', true, $theirs->getKey())->assertNotFound();

    expect(Favorite::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses a deleted view', function (): void {
    resolve(DeleteSavedView::class)->execute($this->user, $this->view);

    livewire(CommandMenu::class)->call('setFavorite', true, $this->view->getKey())->assertNotFound();

    expect(($this->favorites)()->count())->toBe(0);
});

it('forgets the favorite when the view is deleted', function (): void {
    resolve(AddFavoriteRecord::class)->execute($this->user, $this->view);

    resolve(DeleteSavedView::class)->execute($this->user, $this->view);

    expect(($this->favorites)()->count())->toBe(0);
});

it('lists a favorite view that opens the view', function (): void {
    resolve(AddFavoriteRecord::class)->execute($this->user, $this->view);

    livewire(FavoritesSidebarNav::class)
        ->assertSee('Enterprise accounts')
        ->assertSeeHtml("/app/{$this->workspace->slug}/companies?view={$this->view->getKey()}\"");
});

it('draws a favorite view in the color of its type', function (SavedViewType $type, string $tile): void {
    $this->view->update(['type' => $type]);
    resolve(AddFavoriteRecord::class)->execute($this->user, $this->view);

    livewire(FavoritesSidebarNav::class)->assertSeeHtml($tile);
})->with([
    'table' => [SavedViewType::Table, 'fi-view-tile-success'],
    'board' => [SavedViewType::Board, 'fi-view-tile-orange'],
]);

it('opens a favorite notes table on the notes list, not the cards', function (): void {
    $this->view->update(['entity' => CrmEntity::Note]);
    resolve(AddFavoriteRecord::class)->execute($this->user, $this->view);

    livewire(FavoritesSidebarNav::class)->assertSeeHtml("/app/{$this->workspace->slug}/notes/list?view={$this->view->getKey()}\"");
    $this->get("/r/table_view/{$this->view->getKey()}")->assertRedirectContains("/notes/list?view={$this->view->getKey()}");
});

it('shows a view name as text', function (): void {
    $this->view->update(['name' => '<b>Q4</b>']);
    resolve(AddFavoriteRecord::class)->execute($this->user, $this->view);

    livewire(FavoritesSidebarNav::class)
        ->assertSee('<b>Q4</b>')
        ->assertDontSeeHtml('<b>Q4</b>');
});

it('removes a favorite view from the sidebar', function (): void {
    $favorite = resolve(AddFavoriteRecord::class)->execute($this->user, $this->view);

    livewire(FavoritesSidebarNav::class)->call('removeFavorite', $favorite->getKey())->assertDispatched('favorites-updated');

    expect(($this->favorites)()->count())->toBe(0);
});

it('refreshes the sidebar when a view is renamed or deleted', function (): void {
    livewire(ListCompanies::class)
        ->callAction('renameSavedView', ['name' => 'Key accounts'], ['view' => $this->view->getKey()])
        ->assertDispatched('refresh-favorites');

    livewire(ListCompanies::class)
        ->callAction('deleteSavedView', arguments: ['view' => $this->view->getKey()])
        ->assertDispatched('refresh-favorites');
});

it('shows a new view name after the assistant writes', function (): void {
    resolve(AddFavoriteRecord::class)->execute($this->user, $this->view);
    $sidebar = livewire(FavoritesSidebarNav::class)->assertSee('Enterprise accounts');

    $this->view->update(['name' => 'Key accounts']);

    $sidebar->dispatch('ai-write-completed')->assertSee('Key accounts');
});
