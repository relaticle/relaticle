<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;
use Relaticle\Sequences\Actions\DiscardChanges;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\StageOptionsQuery;

mutates(EditSequence::class, SequenceEditor::class, SaveSequence::class, PublishSequence::class, DiscardChanges::class, SetSequenceEnabled::class, SequenceVersion::class, Definition::class, Step::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Trial follow-up'], 0);
    $this->params = ['sequenceId' => $this->sequence->id];
});

it('publishes email, call, email without sending', function (): void {
    Mail::fake();
    Queue::fake();

    $editor = livewire(SequenceEditor::class, $this->params)
        ->call('addStep', 'email', 0)
        ->call('addStep', 'email', 1)
        ->call('addStep', 'task', 1);
    $ids = $editor->get('order');
    $editor->set("steps.{$ids[0]}.title", 'Send proposal')
        ->set("steps.{$ids[1]}.policy", 'required')
        ->set("steps.{$ids[2]}.unit", 'business')
        ->set('settings.days', [1, 3, 5])
        ->set('settings.starts_at', '10:30')
        ->call('publish')->assertHasNoErrors();

    $first = SequenceVersion::query()->sole();
    $steps = $first->definition->steps;
    $modes = array_column($steps, 'mode');
    expect($modes)->toBe(['reminder', 'reminder', 'reminder'])
        ->and(array_column($steps, 'gap'))->toBe([0, 2, 2])
        ->and(array_column($steps, 'kind'))->toBe(['email', 'task', 'email'])
        ->and(array_column($steps, 'id'))->toBe($ids)
        ->and(array_column($steps, 'policy'))->toBe(['expire', 'required', 'expire'])
        ->and($steps[0]->assigneeId)->toBeNull()
        ->and($steps[2]->unit)->toBe('business')
        ->and($first->publisher_id)->toBe($this->user->id)
        ->and($first->workspace_id)->toBe($this->workspace->id)
        ->and($first->definition->timezone)->toBe('America/New_York')
        ->and($first->definition->days)->toBe([1, 3, 5])
        ->and($first->definition->startsAt)->toBe('10:30')
        ->and($this->sequence->refresh()->enabled)->toBeFalse();

    $editor->call('toggleEnabled')->assertHasNoErrors()->assertSee('Published v1')
        ->call('moveStep', $ids[2], 1)
        ->set("steps.{$ids[0]}.title", 'Send revised proposal')
        ->call('saveDraft')->assertHasNoErrors()->assertSee('Saved, not published');

    expect($this->sequence->refresh()->enabled)->toBeTrue()
        ->and($this->sequence->publishedVersion->id)->toBe($first->id);
    livewire(Sequences::class)->call('openDraft', $this->sequence->id)->set('name', 'Renewal')->call('saveDraft');
    $reloaded = livewire(SequenceEditor::class, $this->params)
        ->assertSet('order', [$ids[0], $ids[2], $ids[1]])
        ->call('publish')->assertHasNoErrors()->assertSee('Published v2');
    expect($this->sequence->refresh()->publishedVersion->definition->steps[0]->title)->toBe('Send revised proposal')
        ->and($first->refresh()->definition->steps[0]->title)->toBe('Send proposal')
        ->and(array_column($first->definition->steps, 'id'))->toBe($ids)
        ->and(SequenceVersion::query()->count())->toBe(2);
    $reloaded->call('toggleEnabled')->assertHasNoErrors();
    expect($this->sequence->refresh()->enabled)->toBeFalse();
    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
});

it('publishes no new version when the same exit stages are picked in another order', function (): void {
    $stages = array_slice(array_keys(resolve(StageOptionsQuery::class)->names($this->workspace)), 0, 2);
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'task', 0)
        ->set('settings.exit_stages', $stages)->call('publish')->assertHasNoErrors();

    $editor->set('settings.exit_stages', array_reverse($stages))->call('publish')->assertHasNoErrors()->assertSee('Published v1');

    expect(SequenceVersion::query()->sole()->definition->exitStages)->toEqualCanonicalizing($stages);
});

it('keeps the instructions, assignee and overdue policy of an automatic email within reach', function (): void {
    $step = (string) Str::ulid();
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Offers', 'steps' => [
        ['id' => $step, 'kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your offer', 'body' => '<p>Hello</p>'],
    ]], 0);

    livewire(SequenceEditor::class, ['sequenceId' => $sequence->id])
        ->assertSeeHtml(["steps.$step.notes", "steps.$step.assignee_id", "steps.$step.policy"]);
});

it('sets an email step to remind, draft or send from the editor and publishes it', function (string $mode): void {
    Feature::for(null)->activate(EmailIntegration::class);
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'email', 0)->call('addStep', 'task', 1);
    [$email, $call] = $editor->get('order');
    $editor->set("steps.$email.subject", 'Your offer')->set("steps.$email.body", '<p>Hello</p>')
        ->call('setMode', $email, $mode)->call('publish')->assertHasNoErrors();

    expect(array_column(SequenceVersion::query()->sole()->definition->steps, 'mode'))->toBe([$mode, 'reminder']);
    livewire(SequenceEditor::class, $this->params)->call('setMode', $call, $mode)->assertStatus(422);
    livewire(SequenceEditor::class, $this->params)->call('setMode', $email, 'send')->assertStatus(422);
})->with(Step::MODES);

it('asks for the wording of an email that runs without a person before it is published', function (): void {
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'email', 0);
    $editor->call('setMode', $editor->get('order')[0], 'automatic')->call('publish')
        ->assertNotified(__('sequences::authority.invalid_content'));

    expect(SequenceVersion::query()->exists())->toBeFalse();
});

it('offers sending without a person only while email is on, and always the way back', function (): void {
    Feature::for(null)->deactivate(EmailIntegration::class);
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'email', 0)->assertDontSeeHtml('data-step-mode');

    $editor->call('setMode', $editor->get('order')[0], 'automatic')->assertSeeHtml('data-step-mode')
        ->call('setMode', $editor->get('order')[0], 'reminder')->assertDontSeeHtml('data-step-mode');
});

it('retains text through a stale publish, a second conflict and an explicit retry', function (): void {
    $first = livewire(SequenceEditor::class, $this->params)->call('addStep', 'task', 0)->call('saveDraft');
    $id = $first->get('order')[0];
    $second = livewire(SequenceEditor::class, $this->params)->set("steps.$id.notes", 'Call billing');
    $first->set("steps.$id.title", 'Send quote')->call('publish')->assertHasNoErrors();
    $second->call('publish')->assertHasErrors(['revision'])->assertSee('Send quote')
        ->assertSee('Mon, Tue, Wed, Thu, Fri')->assertSee('Task · Send quote')
        ->assertSet("steps.$id.notes", 'Call billing');
    $first->set("steps.$id.title", 'Update quote')->call('saveDraft');
    $second->call('replaceDraft')->assertHasErrors(['revision'])->assertSee('Update quote');
    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Update quote');
    $second->call('replaceDraft')->assertHasNoErrors();
    expect($this->sequence->refresh()->draft->steps[0]->notes)->toBe('Call billing')
        ->and(SequenceVersion::query()->sole()->definition->steps[0]->title)->toBe('Send quote');
    $first->call('publish')->assertHasErrors(['revision'])->call('reloadDraft')
        ->assertHasNoErrors()->assertSet("steps.$id.notes", 'Call billing');
});

it('follows a change saved beside the open editor without losing unsaved text', function (): void {
    [$first, $second] = [(string) Str::ulid(), (string) Str::ulid()];
    $save = function (string $title): void {
        $draft = $this->sequence->refresh()->draft->toArray();
        $draft['steps'][0]['title'] = $title;
        resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, ...$draft], $this->sequence->revision);
    };
    resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => $this->sequence->name, 'steps' => [
        ['id' => $first, 'kind' => 'task', 'title' => 'Send quote'], ['id' => $second, 'kind' => 'task', 'title' => 'Discuss quote'],
    ]], $this->sequence->revision);
    $editor = livewire(SequenceEditor::class, $this->params);

    $save('Send the new quote');
    $editor->call('follow', false)->assertSet("steps.$first.title", 'Send the new quote')->assertSet('conflictRevision', null)
        ->assertDispatched('steps-changed', ids: [$first]);

    resolve(PublishSequence::class)->execute($this->user, $this->sequence->refresh(), $this->sequence->revision);
    $editor->set("steps.$second.notes", 'Ask for a date')->call('follow', true)->assertSet('conflictRevision', null)
        ->call('saveDraft')->assertHasNoErrors();

    $save('Send the final quote');
    $editor->set("steps.$second.notes", 'Ask for two dates')->call('follow', true)
        ->assertSet('conflictRevision', $this->sequence->refresh()->revision)->assertSet("steps.$second.notes", 'Ask for two dates')
        ->assertSee(__('sequences::editor.conflict'));
    expect($this->sequence->draft->steps[0]->title)->toBe('Send the final quote');
});

it('keeps moves reversible without reverting later text or duplicating an identity', function (): void {
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'email', 0);
    $id = $editor->get('order')[0];
    $editor->set("steps.$id.notes", 'Keep this')->call('duplicateStep', $id);
    $copy = $editor->get('order')[1];
    expect($copy)->not->toBe($id);
    $editor->assertSet("steps.$copy.notes", 'Keep this')
        ->call('moveStep', $copy, 0)->assertSet('order', [$copy, $id])
        ->set("steps.$copy.notes", 'Keep the edit')->call('undoMove')
        ->assertSet('order', [$id, $copy])->assertSet("steps.$copy.notes", 'Keep the edit')
        ->call('removeStep', $id)->call('saveDraft')->assertHasNoErrors();
    expect($this->sequence->refresh()->draft->steps[0]->id)->toBe($copy);
});

it('refuses invalid manual definitions before saving or publishing', function (): void {
    $editor = livewire(SequenceEditor::class, $this->params)
        ->call('toggleEnabled')->assertHasErrors(['enabled'])
        ->call('publish')->assertHasErrors(['steps'])
        ->call('addStep', 'automatic', 0)->assertHasErrors(['kind'])
        ->call('addStep', 'task', 0);
    $id = $editor->get('order')[0];
    $outsider = User::factory()->withWorkspace()->create();
    $editor->set("steps.$id.gap", -1)->set("steps.$id.policy", 'never')
        ->set("steps.$id.assignee_id", $outsider->id)
        ->set("steps.$id.title", ' ')->set('settings.days', [])
        ->set('settings.timezone', 'Local')->set('settings.ends_at', '08:00')
        ->call('saveDraft')->assertHasErrors(['steps.0.gap', 'steps.0.policy', 'steps.0.title', 'steps.0.assignee_id', 'days', 'timezone', 'ends_at']);
    $editor->set("steps.$id.kind", 'automatic')->assertStatus(422);
    expect($this->sequence->refresh()->revision)->toBe(1);
    $this->assertDatabaseCount(SequenceVersion::class, 0);
});

it('names what keeps a draft from being saved in the editor, without a notification', function (): void {
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'task', 0);
    $id = $editor->get('order')[0];

    $editor->set("steps.$id.title", '')->call('saveDraft')->assertSet('refusal', 'Enter a title for step 1.')->assertNotNotified();
    expect($this->sequence->refresh()->draft->steps)->toBe([]);

    $editor->set("steps.$id.title", 'Call')->call('saveDraft')->assertHasNoErrors()->assertSet('refusal', null);
});

it('goes back to the published version as it was, even when it names a member who left', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'task', 0);
    $id = $editor->get('order')[0];
    $editor->set("steps.$id.assignee_id", $member->id)->call('publish')->assertHasNoErrors();
    $this->workspace->users()->detach($member);
    $editor->set("steps.$id.assignee_id", '')->set("steps.$id.title", 'Send quote')->call('saveDraft')->assertHasNoErrors();

    $stale = livewire(SequenceEditor::class, $this->params);
    $editor->call('discardChanges')->assertHasNoErrors()->assertSet("steps.$id.assignee_id", $member->id);
    expect($this->sequence->refresh()->hasUnpublishedChanges())->toBeFalse()
        ->and($this->sequence->draft->steps[0]->title)->toBe(__('sequences::editor.task'));
    $stale->call('discardChanges')->assertHasErrors(['revision']);
});

it('has nothing to go back to before the first version', function (): void {
    livewire(SequenceEditor::class, $this->params)->call('addStep', 'task', 0)->call('saveDraft')
        ->call('discardChanges')->assertHasErrors(['draft']);

    expect($this->sequence->refresh()->draft->steps)->toHaveCount(1);
});

it('accepts consolidated edits only for existing IDs and editable fields', function (): void {
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'email', 0)->call('addStep', 'task', 1)->call('saveDraft');
    $steps = $editor->get('steps');
    [$first, $second] = array_keys($steps);
    $steps[$first]['title'] = 'Email Alex';
    $steps[$second]['notes'] = 'Check the quote';
    $editor->set('steps', $steps)->assertOk()->call('saveDraft')->assertHasNoErrors();
    expect($this->sequence->refresh()->draft->steps[1]->notes)->toBe('Check the quote');

    foreach (['id' => $second, 'kind' => 'task', 'mode' => 'automatic', 'unknown' => 'extra', 'notes' => []] as $field => $value) {
        $edited = $steps;
        $edited[$first][$field] = $value;
        livewire(SequenceEditor::class, $this->params)->set('steps', $edited)->assertStatus(422);
    }
    unset($steps[$first]);
    livewire(SequenceEditor::class, $this->params)->set('steps', $steps)->assertStatus(422);
});

it('rejects duplicate IDs and unsupported kinds, modes and policies at the shared draft boundary', function (): void {
    $step = ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call'];
    foreach ([[$step, $step], [array_replace($step, ['kind' => 'webhook'])], [$step + ['mode' => 'automatic']], [$step + ['policy' => 'other']]] as $steps) {
        expect(fn () => resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial', 'steps' => $steps], 1))
            ->toThrow(ValidationException::class);
    }
    expect($this->sequence->refresh()->revision)->toBe(1);
});

it('keeps a validated draft in list order before storage', function (): void {
    $steps = [
        ['id' => (string) Str::ulid(), 'title' => 'Call', 'kind' => 'task', 'policy' => 'expire'],
        ['id' => (string) Str::ulid(), 'title' => 'Confirm', 'kind' => 'task', 'policy' => 'required'],
    ];
    $draft = Definition::checked(['steps' => $steps] + $this->sequence->draft->toArray(), $this->workspace);
    expect($draft->steps)->toBeList()
        ->and(array_column($draft->steps, 'id'))->toBe(array_column($steps, 'id'));
});

it('rechecks the assigned member on publication and the author on every write', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $editor = livewire(SequenceEditor::class, $this->params)->call('addStep', 'task', 0);
    $id = $editor->get('order')[0];
    $editor->set("steps.$id.assignee_id", $member->id)->call('saveDraft')->assertHasNoErrors()
        ->set("steps.$id.assignee_id", '')->call('saveDraft')->assertHasNoErrors();
    expect($this->sequence->refresh()->draft->steps[0]->assigneeId)->toBeNull();
    $editor->set("steps.$id.assignee_id", $member->id)->call('saveDraft')->assertHasNoErrors();
    $this->workspace->users()->detach($member);
    $editor->call('publish')->assertHasErrors(['steps.0.assignee_id']);

    $other = User::factory()->withWorkspace()->create();
    $foreign = resolve(SaveSequence::class)->execute($other, null, ['name' => 'Other'], 0);
    $this->get("/app/{$this->workspace->slug}/sequences/{$foreign->id}")->assertNotFound();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($member);
    $editor->call('publish')->assertForbidden();
    $this->get("/app/{$this->workspace->slug}/sequences/{$this->sequence->id}")->assertOk()->assertDontSeeLivewire(SequenceEditor::class);
    $this->assertDatabaseCount(SequenceVersion::class, 0);
});
