<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Relaticle\Chat\Agents\SequenceWriter;
use Relaticle\Chat\Jobs\GenerateSequenceWording;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Sequences\Actions\CollectWording;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Livewire\SequenceEditor;

pest()->group('webkit');

mutates(SequenceEditor::class, GenerateSequenceWording::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->email = (string) Str::ulid();
    $this->task = (string) Str::ulid();
    $this->note = (string) Str::ulid();
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Quote follow-up', 'steps' => [
        ['id' => $this->email, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Your quote', 'body' => '<p>Hello there</p>'],
        ['id' => $this->task, 'kind' => 'task', 'title' => 'Check in', 'notes' => 'Ring them about the quote', 'gap' => 2],
        ['id' => $this->note, 'kind' => 'note', 'title' => 'Log the follow-up', 'body' => '<p>Followed up.</p>', 'gap' => 1],
    ]], 0);
    $this->url = "/app/{$this->workspace->slug}/sequences/{$this->sequence->id}";
    $this->popover = fn (string $step, string $field): string => "[data-writing-popover='$step:$field']";
    $this->open = fn (string $step, string $field): string => "[data-open-writing='$step:$field']";
});

it('shows the wording and inserts it only on the click, in every text field of a step', function (): void {
    SequenceWriter::fake([
        ['text' => "Hi {{recipient.first_name}},\n\nYour quote is ready."],
        ['text' => 'Ask whether the quote arrived'],
        ['text' => 'Sent the quote and agreed a call.'],
        ['text' => 'A quote for you'],
    ]);
    $body = "#body-$this->email";
    $popover = ($this->popover)($this->email, 'body');
    $notes = "#notes-$this->task";
    $notesPopover = ($this->popover)($this->task, 'notes');
    $noteBody = "#body-$this->note";
    $subject = "#subject-$this->email";

    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible("$body .sequence-field")
        ->assertMissing(($this->open)($this->email, 'subject'))->hover("$noteBody .sequence-field")->assertVisible(($this->open)($this->note, 'body'))
        ->click("$body .sequence-field")->assertVisible(($this->open)($this->email, 'subject'))->assertVisible(($this->open)($this->email, 'notes'))
        ->assertMissing($popover)->keys("$body .sequence-field", 'Control+End')
        ->click(($this->open)($this->email, 'body'))
        ->assertVisible($popover)->assertFocused("$popover [data-wording-instruction]")->assertVisible("$popover [data-writing-bar] [data-cancel-wording]")
        ->assertMissing("$popover [data-insert-wording]")
        ->typeSlowly("$popover [data-wording-instruction]", 'A short opening', 5)->keys("$popover [data-wording-instruction]", 'Enter')
        ->assertSeeIn("$popover [data-wording-result]", 'Your quote is ready.')->assertFocused("$popover [data-insert-wording]")
        ->assertDontSeeIn("$body .sequence-field", 'Your quote is ready.')->assertSeeIn("$body .sequence-field", 'Hello there')
        ->keys("$popover [data-insert-wording]", 'Enter')
        ->assertMissing($popover)->assertFocused("$body .sequence-field")
        ->assertSeeIn("$body .sequence-field", 'Your quote is ready.')->assertSeeIn("$body .sequence-field", 'Hello there')
        ->assertPresent("$body [data-variable-chip='recipient.first_name']");

    $page->click($notes);
    $page->script("document.getElementById('notes-$this->task').setSelectionRange(0, 9)");
    $page->click(($this->open)($this->task, 'notes'))->assertFocused("$notesPopover [data-wording-instruction]")
        ->typeSlowly("$notesPopover [data-wording-instruction]", 'Softer', 5)->click("$notesPopover [data-ask-wording]")
        ->assertSeeIn("$notesPopover [data-wording-result]", 'Ask whether the quote arrived')->assertValue($notes, 'Ring them about the quote')
        ->click("$notesPopover [data-insert-wording]")->assertMissing($notesPopover)->assertFocused($notes)
        ->assertValue($notes, 'Ask whether the quote arrived about the quote');

    $page->click("$noteBody .sequence-field")->click(($this->open)($this->note, 'body'))
        ->assertFocused(($this->popover)($this->note, 'body').' [data-wording-instruction]')
        ->typeSlowly(($this->popover)($this->note, 'body').' [data-wording-instruction]', 'Say what happened', 5)
        ->keys(($this->popover)($this->note, 'body').' [data-wording-instruction]', 'Enter')
        ->assertSeeIn(($this->popover)($this->note, 'body').' [data-wording-result]', 'Sent the quote and agreed a call.')
        ->click(($this->popover)($this->note, 'body').' [data-insert-wording]')
        ->assertSeeIn("$noteBody .sequence-field", 'Sent the quote and agreed a call.');

    $page->click("$subject .sequence-field")->click(($this->open)($this->email, 'subject'))
        ->assertFocused(($this->popover)($this->email, 'subject').' [data-wording-instruction]')
        ->typeSlowly(($this->popover)($this->email, 'subject').' [data-wording-instruction]', 'Warmer', 5)
        ->keys(($this->popover)($this->email, 'subject').' [data-wording-instruction]', 'Enter')
        ->assertSeeIn(($this->popover)($this->email, 'subject').' [data-wording-result]', 'A quote for you')
        ->click(($this->popover)($this->email, 'subject').' [data-insert-wording]')
        ->assertSeeIn("$subject .sequence-field", 'A quote for you')
        ->click('[data-save-draft]')->assertSee('Draft saved');

    $steps = collect($this->sequence->refresh()->draft->steps)->keyBy('id');
    expect($steps[$this->email]->body)->toContain('Hello there')->toContain('Hi {{recipient.first_name}},')->toContain('Your quote is ready.')
        ->and($steps[$this->email]->subject)->toContain('A quote for you')
        ->and($steps[$this->task]->notes)->toBe('Ask whether the quote arrived about the quote')
        ->and($steps[$this->note]->body)->toContain('Sent the quote and agreed a call.');
    SequenceWriter::assertPrompted(fn ($prompt): bool => str_contains((string) $prompt->prompt, '<text>'."\n".'Ring them'."\n".'</text>'));
});

it('leaves the text alone on Escape, on Cancel and when the generation fails', function (): void {
    SequenceWriter::fake(fn (): never => throw new RuntimeException('provider exploded'));
    $body = "#body-$this->email";
    $popover = ($this->popover)($this->email, 'body');
    $notes = "#notes-$this->task";
    $notesPopover = ($this->popover)($this->task, 'notes');

    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible("$body .sequence-field")
        ->click("$body .sequence-field")->click(($this->open)($this->email, 'body'))->assertFocused("$popover [data-wording-instruction]")
        ->keys("$popover [data-wording-instruction]", 'Escape')->assertMissing($popover)->assertFocused("$body .sequence-field")
        ->assertSeeIn("$body .sequence-field", 'Hello there')
        ->click(($this->open)($this->email, 'body'))->assertFocused("$popover [data-wording-instruction]")
        ->typeSlowly("$popover [data-wording-instruction]", 'Shorter', 5)
        ->keys("$popover [data-wording-instruction]", 'Enter')
        ->assertVisible("$popover [data-wording-failed]")->assertMissing("$popover [data-insert-wording]")
        ->assertSeeIn("$body .sequence-field", 'Hello there')
        ->click("$popover [data-cancel-wording]")->assertMissing($popover)->assertFocused("$body .sequence-field");

    $page->click($notes);
    $page->script("document.getElementById('notes-$this->task').setSelectionRange(5, 9)");
    $page->click(($this->open)($this->task, 'notes'))->assertFocused("$notesPopover [data-wording-instruction]")
        ->keys("$notesPopover [data-wording-instruction]", 'Escape')
        ->assertMissing($notesPopover)->assertFocused($notes)->assertValue($notes, 'Ring them about the quote')
        ->assertScript("(() => { const field = document.getElementById('notes-$this->task'); return field.selectionStart + ':' + field.selectionEnd })()", '5:9');
});

it('drops a result when the field changed after the request', function (): void {
    Queue::fake([GenerateSequenceWording::class]);
    SequenceWriter::fake([['text' => 'Never shown']]);
    $notes = "#notes-$this->task";
    $popover = ($this->popover)($this->task, 'notes');

    visitAs($this->user, $this->url, 1440, 900)->assertVisible($notes)
        ->click($notes)->click(($this->open)($this->task, 'notes'))->assertFocused("$popover [data-wording-instruction]")
        ->typeSlowly("$popover [data-wording-instruction]", 'Softer', 5)->keys("$popover [data-wording-instruction]", 'Enter')
        ->assertVisible("$popover [data-wording-pending]")
        ->typeSlowly($notes, ' today', 5)
        ->assertVisible("$popover [data-wording-stale]")->assertMissing("$popover [data-insert-wording]")
        ->assertValue($notes, 'Ring them about the quote today')->wait(0.5);
    Queue::assertPushed(GenerateSequenceWording::class, 1);
    SequenceWriter::assertNeverPrompted();
    expect(Cache::has(Queue::pushed(GenerateSequenceWording::class)->sole()->request->cacheKey()))->toBeFalse();
});

it('forgets a request that is still being written when the popover closes or another step opens', function (): void {
    Queue::fake([GenerateSequenceWording::class]);
    $notes = ($this->popover)($this->task, 'notes');
    $waiting = fn (): array => Queue::pushed(GenerateSequenceWording::class)->map(static fn (GenerateSequenceWording $job): bool => $job->request->awaited())->all();

    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible("#notes-$this->task")
        ->click("#notes-$this->task")->click(($this->open)($this->task, 'notes'))->assertFocused("$notes [data-wording-instruction]")
        ->typeSlowly("$notes [data-wording-instruction]", 'Softer', 5)->keys("$notes [data-wording-instruction]", 'Enter')
        ->assertVisible("$notes [data-wording-pending]");
    $settle = function (array $expected) use ($page, $waiting): array {
        for ($tries = 0; $tries < 50 && $waiting() !== $expected; $tries++) {
            $page->wait(0.1);
        }

        return $waiting();
    };
    expect($settle([true]))->toBe([true]);
    $page->click("$notes [data-cancel-wording]")->assertMissing($notes);
    expect($settle([false]))->toBe([false]);

    $page->click(($this->open)($this->task, 'notes'))->assertFocused("$notes [data-wording-instruction]")
        ->typeSlowly("$notes [data-wording-instruction]", 'Shorter', 5)->keys("$notes [data-wording-instruction]", 'Enter')
        ->assertVisible("$notes [data-wording-pending]")
        ->click("#title-$this->email")->assertVisible("$notes [data-wording-stale]");
    expect($settle([false, false]))->toBe([false, false]);
});

it('forgets a request when checking on it fails', function (): void {
    Queue::fake([GenerateSequenceWording::class]);
    app()->bind(CollectWording::class, fn (): never => throw new RuntimeException('check failed'));
    $notes = ($this->popover)($this->task, 'notes');

    visitAs($this->user, $this->url, 1440, 900)->assertVisible("#notes-$this->task")
        ->click("#notes-$this->task")->click(($this->open)($this->task, 'notes'))->assertFocused("$notes [data-wording-instruction]")
        ->typeSlowly("$notes [data-wording-instruction]", 'Softer', 5)->keys("$notes [data-wording-instruction]", 'Enter')
        ->assertVisible("$notes [data-wording-failed]")->wait(0.5);

    expect(Queue::pushed(GenerateSequenceWording::class)->sole()->request->awaited())->toBeFalse();
});

it('says to try again shortly when a member asks too often, and calls nothing', function (): void {
    config(['chat.rate_limit_per_minute' => 1]);
    Queue::fake([GenerateSequenceWording::class]);
    $popover = ($this->popover)($this->task, 'notes');

    visitAs($this->user, $this->url, 1440, 900)->assertVisible("#notes-$this->task")
        ->click("#notes-$this->task")->click(($this->open)($this->task, 'notes'))->assertFocused("$popover [data-wording-instruction]")
        ->typeSlowly("$popover [data-wording-instruction]", 'Softer', 5)->keys("$popover [data-wording-instruction]", 'Enter')
        ->assertVisible("$popover [data-wording-pending]")
        ->click("$popover [data-cancel-wording]")->assertMissing($popover)
        ->click(($this->open)($this->task, 'notes'))->assertFocused("$popover [data-wording-instruction]")
        ->typeSlowly("$popover [data-wording-instruction]", 'Softer', 5)->keys("$popover [data-wording-instruction]", 'Enter')
        ->assertVisible("$popover [data-wording-rate-limited]")->assertMissing("$popover [data-wording-failed]")->assertMissing("$popover [data-insert-wording]")
        ->assertSeeIn($popover, __('sequences::writing.rate_limited'));
    Queue::assertPushed(GenerateSequenceWording::class, 1);
});

it('says to select a shorter part when the text is too long to rewrite', function (): void {
    $draft = $this->sequence->refresh();
    $steps = array_map(fn ($step): array => $step->id === $this->task ? [...$step->toArray(), 'notes' => str_repeat('Ring them. ', 800)] : $step->toArray(), $draft->draft->steps);
    resolve(SaveSequence::class)->execute($this->user, $draft, ['name' => 'Quote follow-up', 'steps' => $steps], $draft->revision);
    Queue::fake([GenerateSequenceWording::class]);
    $popover = ($this->popover)($this->task, 'notes');

    visitAs($this->user, $this->url, 1440, 900)->assertVisible("#notes-$this->task")
        ->click("#notes-$this->task")->click(($this->open)($this->task, 'notes'))->assertFocused("$popover [data-wording-instruction]")
        ->typeSlowly("$popover [data-wording-instruction]", 'Softer', 5)->keys("$popover [data-wording-instruction]", 'Enter')
        ->assertVisible("$popover [data-wording-too-long]")->assertMissing("$popover [data-wording-failed]")
        ->assertSeeIn($popover, 'Select a part of up to 8,000 characters');
    Queue::assertNothingPushed();
});

it('explains that no credits are left and calls nothing', function (): void {
    withHostedBilling();
    $this->workspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(14)])->save();
    resolve(CreditService::class)->resetPeriod($this->workspace);
    AiCreditBalance::query()->where('workspace_id', $this->workspace->id)->update(['credits_remaining' => 0, 'purchased_credits' => 0]);
    SequenceWriter::fake([['text' => 'Never shown']]);
    $popover = ($this->popover)($this->email, 'body');

    visitAs($this->user, $this->url, 1440, 900)->assertVisible("#body-$this->email .sequence-field")
        ->click("#body-$this->email .sequence-field")->click(($this->open)($this->email, 'body'))
        ->assertVisible("$popover [data-wording-no-credits]")->assertFocused("$popover [data-cancel-wording]")
        ->assertMissing("$popover [data-wording-instruction]")->assertMissing("$popover [data-ask-wording]")
        ->keys("$popover [data-cancel-wording]", 'Escape')->assertMissing($popover);
    SequenceWriter::assertNeverPrompted();
    expect(AiCreditTransaction::query()->where('workspace_id', $this->workspace->id)->where('idempotency_key', 'like', '%wording%')->exists())->toBeFalse();
});
