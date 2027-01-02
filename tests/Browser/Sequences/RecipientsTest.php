<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;

pest()->group('webkit');

mutates(EnrollRecords::class, Recipients::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->path = "/app/{$this->workspace->slug}";
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Trial follow-up', 'steps' => [
            ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Email'],
            ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Close the loop', 'gap' => 2],
            ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Ask for feedback', 'gap' => 2],
        ],
    ], 0);
});

it('reorders, publishes and opens the selected timeline with only that person’s changes', function (): void {
    $alex = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim']);
    $lee = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $page = visitAs($this->user, "$this->path/sequences/{$this->sequence->id}", 1440, 900)
        ->keys('[data-sequence-step] textarea >> nth=2', 'Alt+ArrowUp')->assertVisible('[data-undo]')
        ->click('[data-publish]')->click('[data-turn-on]')->assertFocused('[data-enroll-version]')
        ->click('[data-enroll-version]')->type('[data-add-record]', 'Alex')->click("[data-result='$alex->id']")
        ->assertSee('1 ready')->type('[data-add-record]', 'Lee')->click("[data-result='$lee->id']")->assertSee('2 ready')
        ->click("[data-row='$alex->id']")->assertSeeIn('[data-plan]', 'Alex Kim')
        ->type('[data-wait] >> nth=1', '3')->click('[data-plan] h3 >> nth=0')->assertVisible('[data-plan] time[datetime^="2027-01-07"]')
        ->keys("[data-row='$lee->id']", 'Enter')->assertSeeIn('[data-plan]', 'Lee Park')
        ->click("[data-row='$alex->id']")->assertValue('[data-wait] >> nth=1', '3')->click('[data-start]')
        ->assertMissing('dialog[open]')->assertSeeIn('[data-tab=recipients]', '2')->assertSeeIn('[data-timeline]', 'Alex Kim')
        ->assertSeeIn('[data-timeline]', 'Jan 7, 2027')->assertSeeIn('[data-timeline-step] >> nth=1', 'Ask for feedback');
    $ids = Enrollment::pluck('id', 'target_id');
    $page->assertQueryStringHas('enrollment', $ids[$alex->id])->refresh()->assertSeeIn('[data-timeline]', 'Alex Kim');
    $length = $page->script('history.length');
    $page->click("[data-target='$lee->id']")->assertSeeIn('[data-timeline]', 'Lee Park')->assertSeeIn('[data-timeline]', 'Jan 6, 2027')
        ->assertQueryStringHas('enrollment', $ids[$lee->id])->assertScript('history.length', $length)->refresh()->assertSeeIn('[data-timeline]', 'Lee Park')
        ->click("[data-target='$alex->id']")->assertSeeIn('[data-timeline]', 'Alex Kim')
        ->type('[data-search-recipients]', 'Unknown')->assertSee('No enrollments match this view')->assertMissing('[data-timeline]')->assertQueryStringMissing('enrollment')
        ->clear('[data-search-recipients]')->assertSeeIn('[data-timeline]', 'Alex Kim')->assertQueryStringHas('enrollment', $ids[$alex->id])
        ->click('[data-tab=steps]')->assertQueryStringMissing('enrollment')->click('[data-tab=recipients]')->assertQueryStringHas('enrollment', $ids[$alex->id])
        ->click("[data-target='$lee->id']")->assertSeeIn('[data-timeline]', 'Lee Park')
        ->click('[data-select-people]')->click("[data-tick='{$ids[$alex->id]}']")->assertScript('document.querySelector("[data-tick-all]").indeterminate')
        ->click('[data-tick-all]')->assertSeeIn('[data-ticked]', '2 selected')->assertScript('document.querySelector("[data-tick-all]").indeterminate', false)->click('[data-select-done]')
        ->type('[data-search-recipients]', 'Alex')->assertMissing("[data-target='$lee->id']")->assertNoJavaScriptErrors();
    expect(Enrollment::count())->toBe(2);
});

it('keeps a renamed person in review when switching rows with unsaved notes', function (): void {
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
    $alex = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim']);
    $lee = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $page = visitAs($this->user, "$this->path/sequences/{$this->sequence->id}", 1440, 900)
        ->click('[data-enroll-version]')->type('[data-add-record]', 'Alex')->click("[data-result='$alex->id']")->assertSee('1 ready')
        ->type('[data-add-record]', 'Lee')->click("[data-result='$lee->id']")->assertSee('2 ready')
        ->type('[data-add-record]', 'Alex')->assertMissing("[data-row='$lee->id']")->assertSeeIn('[data-plan]', 'Lee Park');

    $lee->update(['name' => 'Lee Martin']);
    $page->type('[data-plan] [data-notes] >> nth=0', 'Ask about the pilot')->click("[data-row='$alex->id']")
        ->assertSeeIn('[data-plan]', 'Alex Kim')->assertDontSee('Lee Martin')
        ->click('[data-start]')->assertPresent("[data-target='$alex->id']");

    expect(Enrollment::pluck('target_id')->all())->toBe([$alex->id]);
    $page->assertSeeIn('.fi-no', 'Review the updated preview')->assertSeeIn('[data-plan]', 'Lee Martin')
        ->assertValue('[data-plan] [data-notes] >> nth=0', 'Ask about the pilot')->click('[data-start]')
        ->assertMissing('dialog[open]')->assertSeeIn('[data-tab=recipients]', '2')
        ->assertSeeIn('[data-timeline]', 'Ask about the pilot')->assertNoJavaScriptErrors();
    expect(Enrollment::where('target_id', $lee->id)->sole()->protected_values['target'])->toBe('Lee Martin');
});

it('starts unchanged people on the first submission with notes pending on switch and submit', function (): void {
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
    $alex = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim']);
    $lee = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    visitAs($this->user, "$this->path/people", 1440, 900)
        ->click('thead th.fi-ta-selection-cell .fi-ta-page-checkbox')->click('[data-enroll-bulk]')->assertSee('2 ready')
        ->click("[data-row='$lee->id']")->assertSeeIn('[data-plan]', 'Lee Park')
        ->type('[data-add-record]', 'Alex')->assertMissing("[data-row='$lee->id']")
        ->type('[data-plan] [data-notes] >> nth=0', 'Ask about the pilot')->click("[data-row='$alex->id']")
        ->assertSeeIn('[data-plan]', 'Alex Kim')->type('[data-plan] [data-notes] >> nth=0', 'Confirm the kickoff')
        ->click('[data-start]')->assertMissing('dialog[open]')->assertSeeIn('[data-tab=recipients]', '2')
        ->assertSeeIn('[data-timeline]', 'Confirm the kickoff')->click("[data-target='$lee->id']")
        ->assertSeeIn('[data-timeline]', 'Ask about the pilot')->assertNoJavaScriptErrors();
});

it('refreshes recipients after a partial start and opens the committed timeline after removing the incomplete company', function (): void {
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim']);
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Northwind']);
    $page = visitAs($this->user, "$this->path/sequences?search=Trial", 1440, 900)->click('Trial follow-up')
        ->click('[data-enroll-version]')->type('[data-add-record]', 'Alex')->click("[data-result='$person->id']")->assertSee('1 ready')
        ->type('[data-add-record]', 'Northwind')->click("[data-result='$company->id']")->assertSee('1 needs review')->click('[data-start]')
        ->assertSeeIn('dialog[open]', 'Enrolled')->assertSeeIn('[data-tab=recipients]', '1')
        ->click("[data-remove='$company->id']")->assertSeeIn('[data-start]', 'Recipients')->assertDontSee('Review the updated preview')->click('[data-start]')
        ->assertMissing('dialog[open]')->assertSeeIn('[data-timeline]', 'Alex Kim')->assertQueryStringHas('search', 'Trial')
        ->click('[data-tab=steps]')->type('[data-step-title] >> nth=0', '')->assertVisible('[data-save-state=refused]')->click('[data-tab=recipients]');
    expect(Enrollment::sole()->target_id)->toBe($person->id);
    $page->script('window.confirm = () => ++window.prompts > 1; window.prompts = 0');
    $page->back()->assertScript('window.prompts', 1)->assertQueryStringHas('enrollment', Enrollment::sole()->id)
        ->click('[data-tab=steps]')->assertValue('[data-step-title] >> nth=0', '')->back()
        ->assertPathIs("$this->path/sequences")->assertValue('#sequence-search', 'Trial')->assertScript('window.prompts', 2)->assertNoJavaScriptErrors();
});

it('recovers a lost start response and returns to the selected row on a phone', function (): void {
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => str_repeat('Expansion ', 20)]);
    $page = visitAs($this->user, "$this->path/opportunities/$opportunity->id", 390, 844)
        ->click('[data-enroll-record]')->assertSee('1 ready');
    $page->script(<<<'JS'
        window.fetch = ((original) => async (input, init) => {
            if (!init?.body?.includes('"method":"start"')) return original(input, init);
            window.fetch = original;
            const response = await original(input, init);
            window.startStatus = response.status;
            throw new TypeError('Lost response');
        })(window.fetch);
        JS);
    $page->click('[data-start]')->assertSeeIn('.fi-no', 'try again')->assertScript('window.startStatus', 200)
        ->click('[data-retry-start]')->assertSeeIn('[data-timeline]', 'Expansion')->assertScript('document.documentElement.scrollWidth', 390)
        ->click('[data-back-recipients]')->assertFocused("[data-target='$opportunity->id']")
        ->assertScript("document.querySelector('[data-sequence-editor] aside').getBoundingClientRect().bottom - 1 <= document.querySelector('.fi-bottom-nav').getBoundingClientRect().top", true)
        ->keys(':focus', 'Enter')
        ->assertVisible('[data-timeline]')->keys('[data-back-recipients]', 'Escape')->assertVisible('[data-search-recipients]')
        ->assertNoJavaScriptErrors();
    expect(Enrollment::count())->toBe(1);
});

it('retries only the failed reminder and returns focus to that recipient on a phone', function (): void {
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
    $person = People::factory()->for($this->workspace)->create(['name' => 'Lee Martin']);
    $page = visitAs($this->user, "$this->path/sequences/{$this->sequence->id}", 390, 844)
        ->click('[data-enroll-version]')->type('[data-add-record]', 'Lee')->click("[data-result='$person->id']")
        ->assertSee('1 ready')->click('[data-start]')->assertSeeIn('[data-timeline]', 'Lee Martin');
    $failures = 3;
    Task::creating(static function () use (&$failures): void {
        if ($failures-- > 0) {
            throw new RuntimeException('Interrupted');
        }
    });
    foreach ([1, 5, 10] as $minutes) {
        $this->artisan('sequences:run-due')->assertSuccessful();
        $this->travel($minutes)->minutes();
    }
    $page->refresh()->assertVisible('[data-retry-reminder]')->keys('[data-retry-reminder]', 'Enter')
        ->assertSeeIn('[data-timeline]', 'Retry scheduled')->assertFocused('[data-timeline] h2')
        ->assertScript('document.documentElement.scrollWidth', 390)->keys(':focus', 'Escape')
        ->assertFocused("[data-target='$person->id']");
    $this->artisan('sequences:run-due')->assertSuccessful();
    $page->keys(':focus', 'Enter')->assertSeeIn('[data-timeline]', 'Task open')
        ->assertMissing('[data-retry-reminder]')->assertVisible('[data-outcome=sent]')->assertNoJavaScriptErrors();
    expect(Task::sole()->title)->toBe('Email');
});
