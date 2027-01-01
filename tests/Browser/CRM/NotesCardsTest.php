<?php

declare(strict_types=1);

use App\Models\Note;

it('draws a note card with no row menu or checkbox and opens the note for editing from the card', function (): void {
    $this->withVite();

    $owner = companiesOwner();
    $workspace = $owner->currentWorkspace;
    Note::factory()->recycle([$owner, $workspace])->create(['title' => 'Renewal call notes']);

    $card = '[data-note]';

    visitAs($owner, "/app/{$workspace->slug}/notes?view=cards", 1440, 900)
        ->hover($card)
        ->assertSeeIn($card, 'Renewal call notes')
        ->assertScript("document.querySelectorAll('{$card} button, {$card} input, {$card} [role=checkbox]').length", 0)
        ->assertDontSee('selected')
        ->click($card)
        ->assertVisible(byRole('dialog', 'Edit Renewal call notes'))
        ->assertValue('#field-title', 'Renewal call notes')
        ->assertNoJavaScriptErrors();
});
