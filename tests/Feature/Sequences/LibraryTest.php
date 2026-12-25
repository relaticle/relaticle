<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Support\CurrentSource;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Relaticle\Sequences\Actions\ArchiveSequence;
use Relaticle\Sequences\Actions\DeleteSequence;
use Relaticle\Sequences\Actions\DuplicateSequence;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\RestoreSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Actions\ShareSequence;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Enums\ReadyMadeSequence;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Livewire\Sharing;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Policies\SequencePolicy;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

it('copies the draft, its settings and its description, and nothing that lets it start', function (): void {
    sequenceAuthorityFixture()->call($this);
    ($this->ready)();
    $this->sequence->update(['description' => 'For renewals over 10k', 'access' => SequenceAccess::View]);
    $source = $this->sequence->refresh();
    $duplicate = resolve(DuplicateSequence::class);

    $copy = $duplicate->execute($this->owner, $source, 'copy-1');

    expect($copy->refresh()->only(['name', 'description', 'access', 'enabled', 'published_version_id', 'archived_at', 'revision']))->toBe([
        'name' => 'Copy of Renewal follow-up', 'description' => 'For renewals over 10k', 'access' => SequenceAccess::View,
        'enabled' => false, 'published_version_id' => null, 'archived_at' => null, 'revision' => 1,
    ])->and($copy->draft->toArray())->toBe($source->draft->toArray())
        ->and($duplicate->execute($this->owner, $source, 'copy-1')->id)->toBe($copy->id)
        ->and($duplicate->execute($this->owner, $source, 'copy-2')->id)->not->toBe($copy->id);
    foreach (['sequence_enrollments', 'sequence_plan_approvals', 'sequence_mailbox_consents'] as $table) {
        expect(DB::table($table)->where('sequence_id', $source->id)->count())->toBe(1)
            ->and(DB::table($table)->where('sequence_id', $copy->id)->count())->toBe(0);
    }
});

it('archives with or without stopping the people in it, and restores it turned off', function (bool $stop, string $state): void {
    sequenceAuthorityFixture()->call($this);
    $run = ($this->ready)();

    $archived = resolve(ArchiveSequence::class)->execute($this->owner, $this->sequence, $stop);

    expect($archived->refresh()->archived_at)->not->toBeNull()
        ->and($archived->enabled)->toBeFalse()
        ->and(DB::table('sequence_runs')->where('id', $run->run_id)->value('state'))->toBe($state)
        ->and(fn () => resolve(SetSequenceEnabled::class)->execute($this->owner, $archived, $archived->revision, true))
        ->toThrow(ValidationException::class, __('sequences::library.archived'));

    $restored = resolve(RestoreSequence::class)->execute($this->owner, $archived);

    expect($restored->refresh()->archived_at)->toBeNull()->and($restored->enabled)->toBeFalse();
})->with(['with stopping' => [true, 'stopped'], 'without stopping' => [false, 'waiting']]);

it('deletes a sequence that was never published and refuses any other', function (): void {
    sequenceAuthorityFixture()->call($this);
    $draft = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Never published'], 0);
    ($this->publish)();
    $delete = resolve(DeleteSequence::class);

    $delete->execute($this->owner, $draft);

    expect(Sequence::query()->pluck('name')->all())->toBe(['Renewal follow-up'])
        ->and(fn () => $delete->execute($this->owner, $this->sequence))->toThrow(ValidationException::class, __('sequences::library.delete_published'));
});

it('shares only from the app, only with members, and only by someone who can edit', function (): void {
    sequenceAuthorityFixture()->call($this);
    ($this->publish)();
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    $outsider = User::factory()->withWorkspace()->create();
    $share = resolve(ShareSequence::class);

    $share->execute($this->owner, $this->sequence, SequenceAccess::None, [$member->id => 'enroll']);
    expect($this->sequence->refresh()->accessFor($member))->toBe(SequenceAccess::Enroll)
        ->and(fn () => $share->execute($this->owner, $this->sequence, SequenceAccess::None, [$outsider->id => 'view']))->toThrow(ValidationException::class)
        ->and(fn () => $share->execute($this->owner, $this->sequence, SequenceAccess::None, [$member->id => 'none']))->toThrow(ValidationException::class)
        ->and(fn () => CurrentSource::during(CreationSource::MCP, fn () => $share->execute($this->owner, $this->sequence, SequenceAccess::Edit, [])))->toThrow(HttpException::class);

    ($this->as)($member);
    expect(fn () => $share->execute($member, $this->sequence, SequenceAccess::Edit, []))->toThrow(HttpException::class);

    ($this->as)($this->owner);
    $share->execute($this->owner, $this->sequence, SequenceAccess::None, []);
    expect($this->sequence->refresh()->accessFor($member))->toBe(SequenceAccess::None);
});

it('shares from the dialog, one level at a time', function (): void {
    sequenceAuthorityFixture()->call($this);
    ($this->publish)();
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    ($this->member)(WorkspaceRole::Admin, 'Adam Admin');
    $dialog = livewire(Sharing::class)->dispatch('share-sequence', id: $this->sequence->id)->assertDispatched('open-modal', id: 'sequence-sharing')
        ->assertSee(__('sequences::library.share_heading', ['name' => 'Renewal follow-up']))->assertSee('Mia Member')->assertDontSee('Adam Admin')->assertSeeHtml('data-share-author');

    $dialog->call('everyone', 'view')->call('grant', $member->id, 'enroll')->assertDispatched('sequence-shared')->assertSeeHtml('data-shared-with="'.$member->id.'"');
    expect($this->sequence->refresh()->access)->toBe(SequenceAccess::View)->and($this->sequence->accessFor($member))->toBe(SequenceAccess::Enroll);

    $dialog->call('remove', $member->id)->assertDontSeeHtml('data-shared-with="'.$member->id.'"');
    expect($this->sequence->refresh()->accessFor($member))->toBe(SequenceAccess::View);

    ($this->as)($member);
    livewire(Sharing::class)->call('open', $this->sequence->id)->assertForbidden();
});

it('does not let someone take their own edit access away', function (): void {
    sequenceAuthorityFixture()->call($this);
    ($this->publish)();
    $member = ($this->member)(WorkspaceRole::Member, 'Mia Member');
    ($this->as)($member);
    $dialog = livewire(Sharing::class)->dispatch('share-sequence', id: $this->sequence->id);

    $dialog->call('everyone', 'none')->assertNotified(__('sequences::library.keeps_own_access'));
    expect($this->sequence->refresh()->access)->toBe(SequenceAccess::Edit);

    $dialog->call('grant', $member->id, 'edit')->call('everyone', 'none')->assertHasNoErrors();
    expect($this->sequence->refresh()->access)->toBe(SequenceAccess::None)->and($this->sequence->accessFor($member))->toBe(SequenceAccess::Edit);
});

it('filters by status and favorites, and groups what is left', function (): void {
    $save = resolve(SaveSequence::class);
    [$plain, $starred, $archived] = array_map(fn (string $name): Sequence => $save->execute($this->user, null, ['name' => $name], 0), ['Plain draft', 'Starred draft', 'Old price list']);
    resolve(ArchiveSequence::class)->execute($this->user, $archived, false);

    livewire(Sequences::class)->assertSee('Plain draft')->assertDontSee('Old price list')
        ->set('state', 'archived')->assertSee('Old price list')->assertDontSee('Plain draft')
        ->set('state', 'on')->assertDontSee('Plain draft')->assertSee('No sequences match this view')
        ->call('clearFilters')->call('star', $starred->id)->assertDispatched('refresh-favorites')
        ->set('starred', true)->assertSee('Starred draft')->assertDontSee('Plain draft')
        ->call('star', $starred->id)->assertDontSee('Starred draft')
        ->call('clearFilters')->set('group', 'status')->assertSeeHtml('data-sequence-group-heading')->assertSeeInOrder([Sequence::labelFor('draft'), $plain->name])
        ->set('group', 'author')->set('display', 'table')->assertSeeInOrder(['data-sequence-group-heading', $this->user->name], false)
        ->set('group', 'nonsense')->set('state', 'nonsense')->assertDontSeeHtml('data-sequence-group-heading')->assertSee('Plain draft');
});

it('starts from a ready-made sequence', function (ReadyMadeSequence $ready): void {
    livewire(Sequences::class)->assertSee($ready->label())->call('startFrom', $ready->value)->assertRedirect();

    $sequence = Sequence::query()->sole();
    expect($sequence->name)->toBe($ready->label())->and($sequence->published_version_id)->toBeNull()
        ->and(array_column($sequence->draft->steps, 'kind'))->toBe(array_column($ready->steps(), 0));
    resolve(PublishSequence::class)->execute($this->user, $sequence, $sequence->revision);
    expect($sequence->refresh()->published_version_id)->not->toBeNull();
})->with(ReadyMadeSequence::cases());

it('duplicates, archives, restores and deletes from the menu of a sequence', function (): void {
    sequenceAuthorityFixture()->call($this);
    $run = ($this->ready)();
    $draft = resolve(SaveSequence::class)->execute($this->owner, null, ['name' => 'Never published'], 0);
    $id = $this->sequence->id;
    $page = livewire(Sequences::class);

    $page->call('askArchive', $id)->assertDispatched('open-modal', id: 'sequence-archive')->assertSeeHtml('data-stop-people')->call('archive', true)->assertDontSee('Renewal follow-up');
    expect($this->sequence->refresh()->archived_at)->not->toBeNull()->and(DB::table('sequence_runs')->where('id', $run->run_id)->value('state'))->toBe('stopped');
    $page->call('restore', $id)->assertSee('Renewal follow-up');
    expect($this->sequence->refresh()->archived_at)->toBeNull();

    $page->mountAction('delete', ['sequence' => $draft->id])->callMountedAction()->assertNotified(__('sequences::library.done.deleted'))->assertDontSee('Never published');
    $page->call('duplicate', $id)->assertRedirect(EditSequence::getUrl(['sequenceId' => Sequence::query()->where('name', 'Copy of Renewal follow-up')->sole()->id]));
});

it('refuses every change from the page to someone who can only view', function (string $method, array $arguments): void {
    sequenceAuthorityFixture()->call($this);
    ($this->publish)();
    $this->sequence->update(['access' => SequenceAccess::View]);
    ($this->as)(($this->member)(WorkspaceRole::Member, 'Mia Member'));

    $page = livewire(Sequences::class)->assertSee('Renewal follow-up')->assertDontSeeHtml('data-share-sequence')->assertDontSeeHtml('data-archive-sequence');
    if ($method === 'archive') {
        $page->call('askArchive', $this->sequence->id);
    }
    $page->call($method, ...($method === 'archive' ? $arguments : [$this->sequence->id, ...$arguments]))->assertForbidden();
})->with([['openDraft', []], ['archive', [true]], ['restore', []]]);
