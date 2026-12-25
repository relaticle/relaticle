<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ResolveStep;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\StepOutcome;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\SequencesQuery;

pest()->group('webkit');

mutates(SequenceEditor::class, EnrollRecords::class, Recipients::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'email' => 'olivia@acme.test', 'timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->save = function (array $steps, bool $publish = true): void {
        $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Quote follow-up', 'steps' => $steps], 0);
        if ($publish) {
            resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
            $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence->refresh(), 2, true);
        }
        $this->url = "/app/{$this->workspace->slug}/sequences/{$this->sequence->id}";
    };
});

it('inserts variables from the keyboard and keeps text and focus through a move and a save', function (): void {
    ($this->save)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Follow up', 'gap' => 2],
    ], publish: false);
    $body = "#body-$this->first";
    $subject = "#subject-$this->first";
    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible("$body .sequence-field")
        ->click("$body .sequence-field")->typeSlowly("$body .sequence-field", 'Hi {{', 10)
        ->assertVisible("$body [data-variable-picker]")->assertFocused("$body [role=combobox]")
        ->assertDontSeeIn("$body .sequence-field", '{')
        ->typeSlowly("$body [role=combobox]", 'first', 10)->assertAttribute("$body [data-path='recipient.first_name']", 'aria-selected', 'true')
        ->keys("$body [role=combobox]", 'Enter')
        ->assertMissing("$body [data-variable-picker]")->assertFocused("$body .sequence-field")
        ->assertPresent("$body [data-variable-chip='recipient.first_name']")
        ->typeSlowly("$body .sequence-field", ', your quote is ready.', 5)
        ->click("$body [data-variable-chip='recipient.first_name']")->assertVisible("$body [data-variable-fallback]")
        ->typeSlowly("$body [data-variable-fallback] input", 'there', 10)
        ->assertSeeIn("$body [data-variable-chip='recipient.first_name']", '| there')
        ->keys("$body [data-variable-fallback] input", 'Enter')->assertFocused("$body .sequence-field")
        ->click("$subject .sequence-field")->typeSlowly("$subject .sequence-field", 'Quote ', 10)
        ->click("$subject [data-insert-variable]")->assertFocused("$subject [role=combobox]")
        ->keys("$subject [role=combobox]", 'Escape')->assertMissing("$subject [data-variable-picker]")->assertFocused("$subject .sequence-field")
        ->click("$subject [data-insert-variable]")->click("$subject [data-path='opportunity.amount']")
        ->assertPresent("$subject [data-variable-chip='opportunity.amount']")->assertFocused("$subject .sequence-field")
        ->click("$body .sequence-field")->keys("$body .sequence-field", 'Alt+ArrowDown')->assertVisible('[data-undo]')
        ->assertPresent("[data-sequence-step='$this->second']:first-child")->assertFocused("$body .sequence-field")
        ->assertSeeIn("$body .sequence-field", 'your quote is ready.')->typeSlowly("$body .sequence-field", ' Thanks', 5)
        ->assertVisible('[data-save-state=saved]')
        ->assertPresent("$body [data-variable-chip='recipient.first_name']")->assertSeeIn("$body .sequence-field", 'Thanks');
    $step = collect($this->sequence->refresh()->draft->steps)->firstWhere('id', $this->first);
    expect($step->subject)->toBe('Quote {{opportunity.amount}}')
        ->and($step->body)->toStartWith('<p>Hi {{recipient.first_name|there}}, your quote is ready.')->toContain('Thanks')
        ->and(array_column($step->variables, 'path'))->toBe(['opportunity.amount']);
    $page->refresh()->assertSeeIn("$body [data-variable-chip='recipient.first_name']", 'First name | there')
        ->assertSeeIn("$subject .sequence-field", 'Amount')->assertNoJavaScriptErrors();
});

it('offers no fallback for an address or a sender', function (): void {
    ($this->save)([['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote',
        'body' => '<p>{{recipient.first_name}} {{recipient.email}} {{sender.name}}</p>']], publish: false);
    $body = "#body-$this->first";
    visitAs($this->user, $this->url, 1440, 900)->assertVisible("$body .sequence-field")
        ->click("$body [data-variable-chip='recipient.first_name']")->assertVisible("$body [data-variable-fallback]")
        ->click("$body [data-variable-chip='recipient.email']")->assertMissing("$body [data-variable-fallback]")
        ->click("$body [data-variable-chip='sender.name']")->assertMissing("$body [data-variable-fallback]")
        ->click("$body [data-variable-chip='recipient.first_name']")->assertVisible("$body [data-variable-fallback]")
        ->assertNoJavaScriptErrors();
});

it('opens the picker as a bottom sheet on a phone and returns focus however it closes', function (): void {
    ($this->save)([['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote']], publish: false);
    $body = "#body-$this->first";
    $picker = "$body [data-variable-picker]";
    visitAs($this->user, $this->url, 390, 844)->click("#summary-$this->first")->assertVisible("$body .sequence-field")
        ->click("$body [data-insert-variable]")->assertFocused($picker)
        ->assertScript("(({ left, right, bottom }) => [left, right, bottom].join())(document.querySelector('$picker').getBoundingClientRect())", '0,390,844')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->keys("$body [role=combobox]", ['ArrowDown', 'ArrowDown', 'ArrowUp', 'Escape'])
        ->assertMissing($picker)->assertFocused("$body .sequence-field")
        ->click("$body [data-insert-variable]")->click("$picker .fi-sheet-bar button")
        ->assertMissing($picker)->assertFocused("$body .sequence-field")
        ->click("$body [data-insert-variable]")->click("$picker [data-path='recipient.first_name']")
        ->assertMissing($picker)->assertPresent("$body [data-variable-chip='recipient.first_name']")->assertNoJavaScriptErrors();
});

it('opens the picker whole when its button sits near the window edge', function (): void {
    ($this->save)([['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'body' => str_repeat('<p>One more line.</p>', 14)]], publish: false);
    $body = "#body-$this->first";
    $page = visitAs($this->user, $this->url, 1440, 900)->assertVisible("$body [data-insert-variable]");
    $edge = $page->script("Math.round(document.querySelector('$body [data-insert-variable]').getBoundingClientRect().bottom)");
    $page->resize(1440, $edge + 40)->click("$body [data-insert-variable]")->assertFocused("$body [role=combobox]")
        ->assertScript("(({ top, bottom, height }) => top >= 0 && bottom <= innerHeight && height > 300)(document.querySelector('$body [data-variable-picker]').getBoundingClientRect())")
        ->assertNoJavaScriptErrors();
});

it('previews two records with their own values and a distinct state for later results', function (): void {
    ($this->save)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote for {{recipient.first_name}}',
            'body' => '<p>Hi {{recipient.first_name}}, this is for {{company.name|your team}}.</p>'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Follow up', 'gap' => 2, 'subject' => 'Checking in',
            'body' => "<p>{{recipient.name}}: {{step.$this->first.result|No reply yet}}</p>"],
    ]);
    $contoso = Company::factory()->for($this->workspace)->create(['name' => 'Contoso']);
    $alex = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim', 'company_id' => $contoso->id]);
    $lee = People::factory()->for($this->workspace)->create(['name' => 'Lee Park', 'company_id' => null]);
    visitAs($this->user, $this->url, 1440, 900)->click('[data-enroll-version]')
        ->type('[data-add-record]', 'Alex')->click("[data-result='$alex->id']")->assertSee('1 ready')
        ->type('[data-add-record]', 'Lee')->click("[data-result='$lee->id']")->assertSee('2 ready')
        ->click("[data-row='$alex->id']")->assertSeeIn("[data-personalized='$this->first']", 'Hi Alex, this is for Contoso.')
        ->assertDontSeeIn('[data-plan]', 'Lee')->assertPresent("[data-personalized='$this->second'] [data-state=future]")
        ->assertSeeIn("[data-personalized='$this->second']", 'No reply yet')
        ->click("[data-row='$lee->id']")->assertSeeIn("[data-personalized='$this->first']", 'Hi Lee, this is for your team.')
        ->assertPresent("[data-personalized='$this->first'] [data-state=fallback]")->assertDontSeeIn('[data-plan]', 'Alex')
        ->assertDontSeeIn('[data-plan]', 'Contoso')
        ->click("[data-row='$alex->id']")->assertSeeIn("[data-personalized='$this->first']", 'Quote for Alex')
        ->assertNoJavaScriptErrors();
});

it('refreshes a name but protects a quote', function (): void {
    ($this->save)([
        ['id' => $this->first, 'kind' => 'email', 'title' => 'Send the quote', 'subject' => 'Quote for {{recipient.first_name}}',
            'body' => '<p>Hi {{recipient.first_name}}, your quote is {{opportunity.amount}}.</p>'],
        ['id' => $this->second, 'kind' => 'email', 'title' => 'Follow up', 'gap' => 2, 'subject' => 'Your quote, {{recipient.first_name}}',
            'body' => '<p>Hi {{recipient.name}}, the quote of {{opportunity.amount}} still stands.</p>'],
    ]);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal', 'contact_id' => $person->id, 'custom_attributes' => ['amount' => 100]]);
    $record = resolve(SequencesQuery::class)->read($this->user, SequenceOperation::PREVIEW, ['records' => [[
        'sequence_id' => $this->sequence->id, 'source_type' => 'opportunity', 'source_id' => $opportunity->id, 'recipient_id' => $person->id,
    ]]])['data'][0]['record'];
    resolve(HandleSequence::class)->execute($this->user, SequenceOperation::ENROLL, ['records' => [[...$record, 'request_id' => (string) Str::ulid()]]]);
    $enrollment = Enrollment::sole();
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(CurrentWorkspace::class)->set($this->workspace);
    resolve(ResolveStep::class)->execute($this->user, $enrollment, $this->first, new StepOutcome('sent', now()), (string) Str::ulid());
    $person->update(['name' => 'Leigh Park']);
    $opportunity->update(['custom_attributes' => ['amount' => 120]]);
    $this->travelTo('2027-01-06 09:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(CurrentWorkspace::class)->set($this->workspace);

    $changedPaths = array_keys($enrollment->refresh()->prepared[$this->second]['changes']);
    expect($changedPaths)->toBe(['opportunity.amount']);
    $page = visitAs($this->user, "$this->url?enrollment=$enrollment->id", 1440, 900)
        ->assertSeeIn('[data-held-step]', 'Held for review')
        ->assertSeeIn('[data-row-state]', 'Held for review')->assertSeeIn('[data-run-state]', 'Held for review')
        ->assertSeeIn('[data-total=review]', '1')->assertSeeIn('[data-total=review]', __('sequences::progress.pending'))
        ->assertMissing('[data-total=failed]')->assertSeeIn('[data-run-activity]', 'Held for review: an approved value changed')
        ->click('[data-total=review]')->assertSeeIn('[data-row-state]', 'Held for review')
        ->assertSeeIn("[data-change='opportunity.amount'] [data-approved]", '$100.00')
        ->assertSeeIn("[data-change='opportunity.amount'] [data-current]", '$120.00')
        ->click('[data-timeline-step] >> nth=0 >> [data-step-toggle]')->assertSeeIn('[data-run-steps] [data-step-text=frozen]', 'Hi Lee, your quote is $100.00.')
        ->click('[data-accept-values]')->assertMissing('[data-held-step]')
        ->assertSeeIn('[data-step-text=preview]', 'Hi Leigh Park, the quote of $120.00 still stands.')
        ->assertQueryStringHas('enrollment', $enrollment->id);
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $page->refresh()->assertSeeIn('[data-run-now] [data-step-text=frozen]', 'Hi Leigh Park, the quote of $120.00 still stands.')
        ->click('[data-timeline-step] >> nth=0 >> [data-step-toggle]')->assertSeeIn('[data-run-steps] [data-step-text=frozen]', 'Hi Lee, your quote is $100.00.')->assertNoJavaScriptErrors();
    expect($enrollment->refresh()->baselines['opportunity.amount']['text'])->toBe('$100.00')
        ->and(Task::query()->where('title', 'Follow up')->count())->toBe(1);
});
