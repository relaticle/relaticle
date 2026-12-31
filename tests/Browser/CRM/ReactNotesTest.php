<?php

declare(strict_types=1);

use App\Models\Note;
use App\Models\User;
use App\Web\Notes\Controllers\NoteCardsController;

mutates(NoteCardsController::class);
pest()->group('webkit');

it('keeps the search, the filter and the open note in the address of the cards', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    Note::factory()->for($workspace)->create(['title' => 'Acme renewal']);
    Note::factory()->for($workspace)->create(['title' => 'Kickoff call', 'deleted_at' => now()]);
    $deleted = Note::factory()->for($workspace)->create(['title' => 'Globex renewal', 'deleted_at' => now()]);
    $titles = '[...document.querySelectorAll("[data-note] h3")].map((title) => title.textContent)';
    $address = 'decodeURIComponent(location.search)';
    $asked = '?filters[trashed][value]=0&search=renewal&view=cards';

    visitAs($user, "/app/{$workspace->slug}/notes", 1440, 900)
        ->assertScript($titles, ['Acme renewal'])
        ->fill('[data-slot=records] input[type=search]', 'renewal')
        ->click(byRole('button', 'Filter'))
        ->select('[role=dialog] select', 'only')
        ->click(byRole('button', 'Apply filters'))
        ->assertScript($titles, ['Globex renewal'])
        ->wait(1)
        ->assertScript($address, $asked)
        ->click('[data-note] h3 a')
        ->assertSee('View Globex renewal')
        ->assertScript($address, "{$asked}&note={$deleted->id}")
        ->refresh()
        ->assertSee('View Globex renewal')
        ->keys(byRole('dialog', 'View Globex renewal'), 'Escape')
        ->assertDontSee('View Globex renewal')
        ->assertScript($address, $asked)
        ->assertScript($titles, ['Globex renewal'])
        ->assertNoJavaScriptErrors();
});

it('opens a favorite note from another page and from its own, and marks no favorite as the open page', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $note = Note::factory()->for($workspace)->create(['title' => 'Acme renewal']);
    favoriteFor($user, $workspace, $note, 1);

    visitAs($user, "/app/{$workspace->slug}/companies", 1440, 900)
        ->click('aside [data-favorite] a')
        ->assertVisible(byRole('dialog', 'Edit Acme renewal'))
        ->wait(1)
        ->assertScript('location.search', "?note={$note->id}")
        ->keys(byRole('dialog', 'Edit Acme renewal'), 'Escape')
        ->assertMissing(byRole('dialog', 'Edit Acme renewal'))
        ->assertScript("[...document.querySelectorAll('aside a[aria-current=page]')].map((link) => link.textContent.trim())", ['Notes'])
        ->click('aside [data-favorite] a')
        ->assertVisible(byRole('dialog', 'Edit Acme renewal'))
        ->wait(1)
        ->assertScript('location.search', "?note={$note->id}")
        ->assertNoJavaScriptErrors();
});
