<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\Sequences\Actions\DiscardChanges;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Livewire\SequenceEditor;

pest()->group('webkit');

mutates(SequenceEditor::class, DiscardChanges::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->path = "/app/{$this->user->currentWorkspace->slug}/sequences";
    [$this->call, $this->mail] = [(string) Str::ulid(), (string) Str::ulid()];
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Trial follow-up'], 0);
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, $sequence, ['name' => 'Trial follow-up', 'steps' => [
        ['id' => $this->call, 'kind' => 'task', 'title' => 'Call'],
        ['id' => $this->mail, 'kind' => 'email', 'title' => 'Mail', 'subject' => 'Offer', 'body' => '<p>Hello</p>'],
    ]], 1);
    $this->url = "$this->path/{$this->sequence->id}";
    $this->title = "#title-$this->call";
});

it('saves by itself and lets the author go on typing where a pause fell', function (): void {
    $subject = "[data-subject=\"$this->mail\"] .sequence-field";
    $body = "[data-body=\"$this->mail\"] .sequence-field";
    visitAs($this->user, $this->url, 1440, 900)
        ->click($subject)->keys($subject, 'End')->typeSlowly($subject, ' for ', 5)
        ->assertVisible('[data-save-state=saving]')->assertVisible('[data-save-state=saved]')->assertFocused($subject)
        ->typeSlowly($subject, 'Alex', 5)
        ->click($body)->keys($body, 'End')->keys($body, 'Enter')
        ->assertVisible('[data-save-state=saved]')->assertFocused($body)
        ->typeSlowly($body, 'Bye', 5)->assertVisible('[data-save-state=saved]')
        ->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->steps[1])->subject->toBe('Offer for Alex')->body->toBe('<p>Hello</p><p>Bye</p>');
});

it('says why an unfinished step is not saved and saves it once it is finished', function (): void {
    $page = visitAs($this->user, $this->url, 390, 844)->click("#summary-$this->call")
        ->type($this->title, '')->assertSeeIn('[data-save-state=refused]', 'Not saved: Enter a title for step 1.')
        ->assertScript('document.querySelector("[data-save-state]").getBoundingClientRect().width > 300')
        ->assertMissing('.fi-no-notification')->assertFocused($this->title);
    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Call');

    $page->type($this->title, 'Call Alex')->assertVisible('[data-save-state=saved]')->assertNoJavaScriptErrors();
    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Call Alex');
});

it('saves again what is typed while a save is on its way', function (): void {
    $notes = "#notes-$this->call";
    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($notes);
    holdSequenceRequest($page, 'saveDraft');
    $page->type($notes, 'Schedule')->assertScript('!!window.resumeRequest')
        ->keys($notes, 'End')->typeSlowly($notes, ' a demo', 5);
    $page->script('window.resumeRequest()');
    $page->assertVisible('[data-save-state=saved]')->assertValue($notes, 'Schedule a demo')->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->steps[0]->notes)->toBe('Schedule a demo');
});

it('goes on saving after a save pinned the custom attribute of a variable', function (): void {
    $subject = "#subject-$this->mail";
    visitAs($this->user, $this->url, 1440, 900)
        ->click("$subject .sequence-field")->keys("$subject .sequence-field", 'End')
        ->click("$subject [data-insert-variable]")->click("$subject [data-path='opportunity.amount']")
        ->assertVisible('[data-save-state=saving]')->assertVisible('[data-save-state=saved]')
        ->typeSlowly("$subject .sequence-field", ' today', 5)
        ->assertVisible('[data-save-state=saving]')->assertVisible('[data-save-state=saved]')
        ->assertNoJavaScriptErrors();

    $step = $this->sequence->refresh()->draft->steps[1];
    expect($step->subject)->toBe('Offer{{opportunity.amount}} today')
        ->and(array_column($step->variables, 'path'))->toBe(['opportunity.amount']);
});

it('saves what is typed while the mode of a step is on its way', function (): void {
    $title = "#title-$this->mail";
    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($title);
    holdSequenceRequest($page, 'setMode');
    $page->select("[data-sequence-step='$this->mail'] [data-step-mode]", 'draft')->assertScript('!!window.resumeRequest')
        ->keys($title, 'End')->typeSlowly($title, ' the offer', 5);
    $page->script('window.resumeRequest()');
    $page->assertVisible('[data-save-state=saved]')->assertValue($title, 'Mail the offer')->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->steps[1])->title->toBe('Mail the offer')->mode->toBe('draft');
});

it('keeps the text of a failed save and saves it when :dataset', function (string $recover): void {
    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible($this->title);
    holdSequenceRequest($page, 'saveDraft');
    $page->type($this->title, 'Review the quote')->assertScript('!!window.failRequest');
    $page->script('window.failRequest()');
    $page->assertSeeIn('[data-save-state=failed]', 'Not saved.')->assertValue($this->title, 'Review the quote');
    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Call');

    $page->script($recover);
    $page->assertVisible('[data-save-state=saved]')->assertValue($this->title, 'Review the quote');
    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Review the quote');
})->with([
    'the author tries again' => ['document.querySelector("[data-retry-save]").click()'],
    'the connection is back' => ['window.dispatchEvent(new Event("online"))'],
]);

it('saves the last words before leaving by a link', function (): void {
    visitAs($this->user, $this->url, 1440, 900)->type($this->title, 'Call Alex')
        ->click('.fi-record-breadcrumb-link')->assertPathIs($this->path)->assertVisible('[data-open-sequence]')
        ->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Call Alex');
});

it('saves before Back leaves, and asks first when a step cannot be saved', function (): void {
    $page = visitAs($this->user, $this->path.'?search=Trial', 1440, 900)->click('Trial follow-up')
        ->type($this->title, '')->assertVisible('[data-save-state=refused]');
    $page->script('window.entry = history.state.alpine.snapshotIdx; window.confirm = () => { window.prompts++; return false }; window.prompts = 0');
    $page->back()->assertScript('window.prompts', 1)->assertPathIs($this->url)->assertQueryStringHas('search', 'Trial')
        ->assertScript('history.state.alpine.snapshotIdx === window.entry')->assertValue($this->title, '')
        ->type($this->title, 'Call Alex')->back()->assertPathIs($this->path)
        ->assertValue('#sequence-search', 'Trial')->assertScript('window.prompts', 1)->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Call Alex');
});

it('brings back the published version after a confirmation', function (): void {
    $version = resolve(PublishSequence::class)->execute($this->user, $this->sequence, $this->sequence->revision);
    visitAs($this->user, $this->url, 1440, 900)
        ->click('[data-live-status]')->assertVisible('[data-live-panel]')->assertMissing('[data-discard]')
        ->click($this->title)->assertMissing('[data-live-panel]')
        ->type($this->title, 'Call Alex')->assertVisible('[data-save-state=saved]')->assertVisible('[data-publish]')
        ->click('[data-live-status]')->click('[data-discard]')->assertFocused('[data-confirm-discard]')
        ->keys('[data-confirm-discard]', 'Escape')->assertFocused('[data-live-status]')
        ->assertMissing('[data-live-panel]')->assertValue($this->title, 'Call Alex')
        ->click('[data-live-status]')->keys('[data-discard]', 'Enter')->keys('[data-confirm-discard]', 'Enter')
        ->assertValue($this->title, 'Call')->assertFocused('[data-live-status]')->assertMissing('[data-publish]')
        ->assertNoJavaScriptErrors();

    expect($this->sequence->refresh()->draft->toArray())->toBe($version->definition->toArray());
});
