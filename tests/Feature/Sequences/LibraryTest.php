<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\User;
use Filament\Facades\Filament;
use Laravel\Pennant\Feature;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Policies\SequencePolicy;

mutates(Sequences::class, SequencePolicy::class, SaveSequence::class, Sequence::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
});

it("finds only this workspace's sequences", function (): void {
    $other = User::factory()->withWorkspace()->create();
    $save = resolve(SaveSequence::class);
    $save->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);
    $foreign = $save->execute($other, null, ['name' => 'Other workspace'], 0);

    $this->get("/app/{$this->workspace->slug}/sequences")
        ->assertOk()
        ->assertSee('Renewal follow-up')
        ->assertDontSee('Other workspace');

    livewire(Sequences::class)->call('openDraft', $foreign->getKey())->assertNotFound();
});

it('distinguishes an empty workspace from no matching drafts', function (): void {
    $this->get("/app/{$this->workspace->slug}/sequences")
        ->assertOk()
        ->assertSee('No sequences yet');

    resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);

    livewire(Sequences::class)
        ->set('search', '%')
        ->assertSee('No sequences match this view')
        ->assertDontSee('No sequences yet')
        ->call('clearFilters')
        ->assertSee('Renewal follow-up');
});

it('shows what the assistant saved without a reload', function (): void {
    $page = livewire(Sequences::class)->assertSee('No sequences yet');

    resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);

    $page->dispatch('ai-write-completed', entityType: 'sequence', operation: 'create')
        ->assertSee('Renewal follow-up');
});

it('returns to the last matching page when a rename removes its only result', function (): void {
    $save = resolve(SaveSequence::class);
    foreach (range(1, 24) as $number) {
        $save->execute($this->user, null, ['name' => "Annual renewal {$number}"], 0);
    }
    $draft = $save->execute($this->user, null, ['name' => 'Winter renewal'], 0);

    livewire(Sequences::class)
        ->set('search', 'renewal')
        ->set('author', $this->user->getKey())
        ->set('sort', 'name')
        ->set('direction', 'asc')
        ->call('nextPage')
        ->assertSee('Winter renewal')
        ->assertDontSee('Annual renewal')
        ->call('openDraft', $draft->getKey())
        ->set('name', 'Winter event')
        ->call('saveDraft')
        ->assertHasNoErrors()
        ->assertSet('paginators.page', 1)
        ->assertSet('search', 'renewal')
        ->assertSet('author', $this->user->getKey())
        ->assertSee('Annual renewal 24')
        ->assertDontSee('Winter event')
        ->assertDontSee('No sequences match this view');
});

it('lets a member create a named draft without email and keeps its original author after a rename', function (): void {
    Feature::for(null)->deactivate(EmailIntegration::class);
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $this->actingAs($member);

    livewire(Sequences::class)
        ->call('openDraft')
        ->set('name', '   ')
        ->call('saveDraft')
        ->assertHasErrors(['name' => 'required'])
        ->set('name', str_repeat('a', 256))
        ->call('saveDraft')
        ->assertHasErrors(['name' => 'max'])
        ->set('name', '  Renewal <spring>  ')
        ->call('saveDraft')
        ->assertHasNoErrors()->assertRedirect(EditSequence::getUrl(['sequenceId' => Sequence::query()->sole()->id]));

    livewire(Sequences::class)
        ->assertSee('Renewal <spring>')
        ->assertDontSeeHtml('<spring>');

    $draft = Sequence::query()->sole();
    expect($draft->draft)->toBeInstanceOf(Definition::class)
        ->and($draft->draft->steps)->toBe([])
        ->and($draft->revision)->toBe(1);

    $this->actingAs($this->user);
    livewire(Sequences::class)
        ->call('openDraft', $draft->getKey())
        ->assertSet('name', 'Renewal <spring>')
        ->set('name', 'Spring renewal')
        ->call('saveDraft')
        ->assertHasNoErrors();

    $this->assertDatabaseHas(Sequence::class, [
        'id' => $draft->getKey(), 'workspace_id' => $this->workspace->getKey(), 'author_id' => $member->getKey(),
        'name' => 'Spring renewal', 'revision' => 2,
    ]);
});

it('keeps a conflicting edit for review before the member retries', function (): void {
    $draft = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal'], 0);
    $tab = livewire(Sequences::class)->call('openDraft', $draft->getKey());
    livewire(Sequences::class)->call('openDraft', $draft->getKey())->set('name', 'Annual renewal')->call('saveDraft');

    $tab->set('name', 'Early renewal')->call('saveDraft')
        ->assertSet('name', 'Early renewal')
        ->assertSee('Annual renewal')
        ->assertSee('Save my name');

    expect($draft->refresh()->name)->toBe('Annual renewal');
    $tab->call('saveDraft')->assertHasNoErrors();
    expect($draft->refresh()->name)->toBe('Early renewal')
        ->and($draft->revision)->toBe(3);
});

it('denies a nonmember the workspace URL and a save from a previously open page', function (): void {
    $page = livewire(Sequences::class)->call('openDraft')->set('name', 'Not allowed');
    $outsider = User::factory()->withWorkspace()->create();
    $this->actingAs($outsider);

    $page->call('saveDraft')->assertForbidden();
    $this->get("/app/{$this->workspace->slug}/sequences")->assertNotFound();
    $this->assertDatabaseCount(Sequence::class, 0);
});

it('lets viewers browse but not create or rename', function (): void {
    $draft = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal'], 0);
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($viewer);

    livewire(Sequences::class)->assertSee('Renewal')->assertDontSee('New sequence')
        ->call('openDraft', $draft->getKey())->assertForbidden();
    livewire(Sequences::class)->set('name', 'Forged')->call('saveDraft')->assertForbidden();
    $this->assertDatabaseCount(Sequence::class, 1);
});

it('sorts drafts by name or creation date and filters by author across both views', function (): void {
    $this->travelTo('2026-12-18 01:00:00');
    $this->user->update(['timezone' => 'America/Los_Angeles']);
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $save = resolve(SaveSequence::class);
    $save->execute($this->user, null, ['name' => 'Winter renewal'], 0);
    $this->travel(1)->minute();
    $save->execute($member, null, ['name' => 'Spring renewal'], 0);

    livewire(Sequences::class)
        ->set('search', 'RENEWAL')
        ->assertSeeInOrder(['Spring renewal', 'Winter renewal'])
        ->set('direction', 'asc')
        ->assertSeeInOrder(['Winter renewal', 'Spring renewal'])
        ->set('sort', 'name')
        ->assertSeeInOrder(['Spring renewal', 'Winter renewal'])
        ->set('author', $member->getKey())
        ->set('display', 'table')
        ->assertSee('Dec 17, 2026')
        ->assertSee('Spring renewal')
        ->assertDontSee('Winter renewal')
        ->assertSet('search', 'RENEWAL');
});
