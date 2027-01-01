<?php

declare(strict_types=1);

use App\Actions\Favorites\MoveFavorite;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\User;
use App\Web\Favorites\Controllers\FavoriteController;
use Illuminate\Testing\TestResponse;
use Relaticle\Flowforge\Services\DecimalPosition;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(MoveFavorite::class, FavoriteController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

function moveFavorite(string $favorite, ?string $folder, ?string $after, ?string $before): TestResponse
{
    return test()->put(route('app.frame.favorites.update', ['workspace' => test()->workspace, 'favorite' => $favorite]), ['folder' => $folder, 'after' => $after, 'before' => $before]);
}

function movedFavorite(int $position, ?Favorite $folder = null): Favorite
{
    return favoriteFor(test()->user, test()->workspace, Company::factory()->recycle([test()->user, test()->workspace])->create(), $position, $folder);
}

it('places a favorite between its new neighbours and writes only that row', function (): void {
    [$a, $b, $c] = [movedFavorite(1), movedFavorite(2), movedFavorite(3)];

    moveFavorite($c->getKey(), null, $a->getKey(), $b->getKey())->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$a->getKey(), $c->getKey(), $b->getKey()])
        ->and($a->fresh()->updated_at)->toEqual($a->updated_at)
        ->and($b->fresh()->updated_at)->toEqual($b->updated_at);
});

it('places a favorite dropped above a row right before it, even when another row was added above meanwhile', function (): void {
    [$first, $last] = [movedFavorite(2), movedFavorite(3)];
    $addedElsewhere = movedFavorite(0);
    $addedElsewhere->update(['position' => DecimalPosition::before($first->position)]);

    moveFavorite($last->getKey(), null, null, $first->getKey())->assertRedirect();

    $positions = Favorite::query()->ownedBy($this->user, $this->workspace->getKey())->pluck('position');

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$addedElsewhere->getKey(), $last->getKey(), $first->getKey()])
        ->and($positions->unique())->toHaveCount(3);
});

it('moves a favorite into an empty folder, between folders and back out', function (): void {
    $first = favoriteFolderFor($this->user, $this->workspace, 'First', 1);
    $second = favoriteFolderFor($this->user, $this->workspace, 'Second', 2);
    $resident = movedFavorite(1, $second);
    $favorite = movedFavorite(3);

    moveFavorite($favorite->getKey(), $first->getKey(), null, null)->assertRedirect();
    expect(favoriteOrder($this->user, $this->workspace, $first))->toBe([$favorite->getKey()]);

    moveFavorite($favorite->getKey(), $second->getKey(), null, $resident->getKey())->assertRedirect();
    expect(favoriteOrder($this->user, $this->workspace, $first))->toBe([])
        ->and(favoriteOrder($this->user, $this->workspace, $second))->toBe([$favorite->getKey(), $resident->getKey()]);

    moveFavorite($favorite->getKey(), null, $first->getKey(), $second->getKey())->assertRedirect();
    expect(favoriteOrder($this->user, $this->workspace))->toBe([$first->getKey(), $favorite->getKey(), $second->getKey()]);
});

it('keeps a hidden favorite in its folder and place while another moves', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $hidden = movedFavorite(1, $folder);
    $hidden->record->delete();
    $visible = movedFavorite(2, $folder);

    moveFavorite($visible->getKey(), $folder->getKey(), null, null)->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace, $folder))->toBe([$hidden->getKey(), $visible->getKey()]);
});

it('drops a neighbour from another list and places the favorite at the end', function (): void {
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Q4 renewals', 1);
    $elsewhere = movedFavorite(1, $folder);
    [$a, $b] = [movedFavorite(2), movedFavorite(3)];

    moveFavorite($a->getKey(), null, $b->getKey(), $elsewhere->getKey())->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$folder->getKey(), $b->getKey(), $a->getKey()]);
});

it('places a favorite after its first neighbour when another tab reordered the two', function (): void {
    [$a, $b, $moved] = [movedFavorite(1), movedFavorite(2), movedFavorite(3)];

    moveFavorite($moved->getKey(), null, $b->getKey(), $a->getKey())->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$a->getKey(), $b->getKey(), $moved->getKey()]);
});

it('keeps a favorite directly after its first neighbour when another tab reordered the two and a sibling follows', function (): void {
    [$a, $b, $c, $moved] = [movedFavorite(1), movedFavorite(2), movedFavorite(3), movedFavorite(4)];

    moveFavorite($moved->getKey(), null, $b->getKey(), $a->getKey())->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$a->getKey(), $b->getKey(), $moved->getKey(), $c->getKey()]);
});

it('keeps a favorite directly after its first neighbour when another tab put a favorite between its neighbours', function (): void {
    [$a, $inserted, $b, $moved] = [movedFavorite(10), movedFavorite(12), movedFavorite(20), movedFavorite(30)];

    moveFavorite($moved->getKey(), null, $a->getKey(), $b->getKey())->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$a->getKey(), $moved->getKey(), $inserted->getKey(), $b->getKey()]);
});

it('rebalances the list when two neighbours leave no room between them', function (): void {
    [$a, $b] = [movedFavorite(1), movedFavorite(2)];
    $b->update(['position' => '1.00005']);
    $moved = movedFavorite(3);

    moveFavorite($moved->getKey(), null, $a->getKey(), $b->getKey())->assertRedirect();

    expect(favoriteOrder($this->user, $this->workspace))->toBe([$a->getKey(), $moved->getKey(), $b->getKey()])
        ->and(bcsub($b->fresh()->position, $a->fresh()->position, 10))->not->toBe('0.0000500000');
});

it('never puts a folder inside a folder', function (): void {
    $outer = favoriteFolderFor($this->user, $this->workspace, 'Outer', 1);
    $inner = favoriteFolderFor($this->user, $this->workspace, 'Inner', 2);

    moveFavorite($inner->getKey(), $outer->getKey(), null, null)->assertForbidden();

    expect($inner->fresh()->parent_id)->toBeNull();
});

it("cannot move another member's favorite", function (): void {
    $other = User::factory()->create();
    $this->workspace->users()->attach($other, ['role' => 'admin']);
    $theirs = favoriteFor($other, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 1);
    $mine = movedFavorite(1);

    moveFavorite($theirs->getKey(), null, $mine->getKey(), null)->assertNotFound();

    expect($theirs->fresh()->position)->toBe($theirs->position);
});

it('refuses a member outside the workspace', function (): void {
    $favorite = movedFavorite(1);
    $this->actingAs(User::factory()->withWorkspace()->create());

    moveFavorite($favorite->getKey(), null, null, null)->assertNotFound();

    expect($favorite->fresh()->position)->toBe($favorite->position);
});

it("refuses moving another member's favorite even when it reaches the action", function (): void {
    $other = User::factory()->create();
    $this->workspace->users()->attach($other, ['role' => 'admin']);
    $theirs = favoriteFor($other, $this->workspace, Company::factory()->recycle([$this->user, $this->workspace])->create(), 1);

    expect(fn (): mixed => resolve(MoveFavorite::class)->execute($this->user, $theirs, null, movedFavorite(2)))->toThrow(HttpException::class);

    expect($theirs->fresh()->position)->toBe($theirs->position);
});

it('refuses a favorite into a folder that sits inside another folder', function (): void {
    $outer = favoriteFolderFor($this->user, $this->workspace, 'Outer', 1);
    $nested = favoriteFolderFor($this->user, $this->workspace, 'Nested', 2);
    $nested->update(['parent_id' => $outer->getKey()]);
    $moved = movedFavorite(3);

    moveFavorite($moved->getKey(), $nested->getKey(), null, null)->assertForbidden();

    expect($moved->fresh()->parent_id)->toBeNull();
});

it('leaves a favorite in place when its target folder was deleted meanwhile', function (): void {
    $home = favoriteFolderFor($this->user, $this->workspace, 'Home', 1);
    $gone = favoriteFolderFor($this->user, $this->workspace, 'Gone', 2);
    $moved = movedFavorite(1, $home);
    $gone->delete();

    moveFavorite($moved->getKey(), $gone->getKey(), null, null)->assertNotFound();

    expect($moved->fresh()->parent_id)->toBe($home->getKey());
});
