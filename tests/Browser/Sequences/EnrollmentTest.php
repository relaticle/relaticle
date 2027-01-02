<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Filament\Actions\EnrollRecordsAction;
use Relaticle\Sequences\Livewire\EnrollRecords;

pest()->group('webkit');

mutates(EnrollRecords::class, EnrollRecordsAction::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->path = "/app/{$this->workspace->slug}";
    $this->step = (string) Str::ulid();
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Trial follow-up',
        'steps' => [['id' => $this->step, 'kind' => 'email', 'title' => 'Check in']],
    ], 0);
    resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
});

it('asks which opportunity to follow from a note and returns to the source', function (): void {
    $note = Note::factory()->for($this->workspace)->create(['title' => 'Discuss next steps']);
    $choices = Opportunity::factory()->count(2)->for($this->workspace)->sequence(
        ['company_id' => Company::factory()->for($this->workspace)->create(['name' => 'Northwind'])->id],
        ['company_id' => Company::factory()->for($this->workspace)->create(['name' => 'Contoso'])->id],
    )->create(['name' => 'Renewal']);
    $note->opportunities()->attach($choices);
    $page = visitAs($this->user, "$this->path/notes?view=cards", 1440, 900)
        ->click('Discuss next steps')->click('[data-enroll-record]')->assertVisible('dialog[open]')
        ->assertSee('1 needs review')->assertVisible('[data-follow]');
    expect($page->script('document.querySelector("[data-follow]").textContent'))->toContain('Renewal · Northwind', 'Renewal · Contoso');
    $page->select('[data-follow]', 'opportunity:'.$choices[1]->id)->assertSee('1 ready')
        ->keys('[data-follow]', 'Escape')->assertMissing('dialog[open]')->assertVisible('.fi-modal-open [data-enroll-record]')
        ->assertNoJavaScriptErrors();
});

it('restores confirmed choices after a failed recipient, target or sequence change and refresh', function (): void {
    $note = Note::factory()->for($this->workspace)->create(['title' => 'Confirm choices']);
    $companies = Company::factory()->for($this->workspace)->count(2)->sequence(['name' => 'Northwind'], ['name' => 'Contoso'])->create();
    $note->companies()->attach($companies);
    $alice = People::factory()->for($this->workspace)->for($companies[0])->create(['name' => 'Alice']);
    $bob = People::factory()->for($this->workspace)->for($companies[0])->create(['name' => 'Bob']);
    $draft = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Warm leads', 'steps' => [['id' => $this->step, 'kind' => 'task', 'title' => 'Send a quote']],
    ], 0);
    $other = resolve(PublishSequence::class)->execute($this->user, $draft, 1);
    $page = visitAs($this->user, "$this->path/notes?view=cards", 1440, 900)
        ->click('Confirm choices')->click('[data-enroll-record]')->select('[data-follow]', 'company:'.$companies[0]->id)
        ->select('[data-recipient]', $alice->id)->assertSee('1 ready')->assertSeeIn('dialog[open] aside', 'Alice')
        ->type('[data-plan] [data-notes]', 'Keep this note');
    $page->script('window.confirm = () => true');
    $page->script('window.online = window.fetch; void 0');
    $offline = 'window.fetch = () => Promise.reject(new TypeError("Offline")); void 0';
    $restored = [];
    foreach (['recipient' => $bob->id, 'follow' => 'company:'.$companies[1]->id, 'choose-version' => $other->id] as $field => $value) {
        $page->script($offline);
        $page->select("[data-$field]", $value)->assertSeeIn('.fi-no-notification', 'Check your connection and try again.')
            ->click('.fi-no-notification-close-btn')->assertMissing('.fi-no-notification')->script('window.fetch = window.online; void 0');
        $page->click('[data-retry]')->assertMissing('[data-retry]')->assertVisible('[data-start]')
            ->assertSeeIn('dialog[open] aside', 'Alice')->assertValue('[data-plan] [data-notes]', 'Keep this note');
        $restored[$field] = $page->script("document.querySelector('[data-$field]').selectedOptions[0].textContent.trim()");
    }
    expect($restored)->toBe(['recipient' => 'Alice', 'follow' => 'Company · Northwind', 'choose-version' => 'Trial follow-up']);
    $page->script($offline);
    $page->click("[data-row='$note->id']")->assertVisible('.fi-no-notification')->assertVisible('[data-retry]')->assertNoJavaScriptErrors();
});

it('hides invalid forecasts on blur and restores the edited wait when corrected', function (): void {
    $this->travelTo('2027-03-12 14:00:00');
    $person = People::factory()->for($this->workspace)->create();
    $draft = resolve(SaveSequence::class)->execute($this->user, $this->sequence, [
        'name' => 'Trial follow-up', 'steps' => [
            ['id' => $this->step, 'kind' => 'email', 'title' => 'Check in'],
            ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Discuss trial'],
        ],
    ], 3);
    resolve(PublishSequence::class)->execute($this->user, $draft, 4);
    $page = visitAs($this->user, "$this->path/people/$person->id", 1440, 900)
        ->click('[data-enroll-record]')->assertSeeIn('[data-plan] time >> nth=0', 'Fri Mar 12, 2027');
    $time = 'document.querySelector("[data-plan] time").dateTime';
    $original = $page->script($time);
    $page->select('[data-first-wait] select', 'business')->assertScript("$time !== '$original'");
    $opened = $page->script($time);
    $page->type('#wait-'.$this->step, '4')->click('[data-words] >> nth=1')->assertScript("$time !== '$opened'");
    $edited = $page->script($time);
    $page->clear('[data-words] >> nth=1')->click('[data-plan] h3 >> nth=0')->assertSee('1 needs review')->assertValue('#wait-'.$this->step, '4');
    expect($page->script('document.querySelectorAll("[data-plan] time").length'))->toBe(0);
    $page->type('[data-words] >> nth=1', 'Discuss quote')->click('[data-plan] h3 >> nth=0')->assertSee('1 ready')
        ->assertScript($time, $edited)->select('[data-first-wait] select', 'now')->assertScript($time, $original)
        ->assertMissing('#wait-'.$this->step)->assertNoJavaScriptErrors();
});

it('keeps only the pending edit when typing during a row switch', function (): void {
    $alex = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim']);
    $lee = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $page = visitAs($this->user, "$this->path/people", 1440, 900)
        ->click('thead th.fi-ta-selection-cell .fi-ta-page-checkbox')->click('[data-enroll-bulk]')->assertSee('2 ready')
        ->click("[data-row='$alex->id']")->assertSeeIn('[data-plan]', 'Alex Kim');
    $page->script(<<<'JS'
        window.fetch = ((original) => (input, init) => {
            if (!init?.body?.includes('"select"')) return original(input, init);
            window.fetch = original;
            return new Promise(resolve => window.finishSelection = () => resolve(original(input, init)));
        })(window.fetch);
        JS);
    $page->click("[data-row='$lee->id']")->assertScript('!!window.finishSelection')->type('[data-plan] [data-notes]', 'Check dates');
    $page->script('window.finishSelection()');
    $page->assertSeeIn('[data-plan]', 'Lee Park')->assertValue('[data-plan] [data-notes]', '');
    expect($page->script("Alpine.\$data(document.querySelector('[data-plan]')).\$wire.rows['$alex->id'].overrides"))->toBe([
        $this->step => ['notes' => 'Check dates'],
    ]);
    $page->click("[data-row='$alex->id']")->assertValue('[data-plan] [data-notes]', 'Check dates')->assertValue('[data-words]', 'Check in')
        ->assertNoJavaScriptErrors();
});

it('keeps unsaved wording, date and address per person on keyboard and pointer switches', function (): void {
    $alex = People::factory()->for($this->workspace)->create([
        'name' => 'Alex Kim', 'custom_attributes' => ['emails' => ['alex@northwind.test', 'kim@northwind.test']],
    ]);
    $lee = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    visitAs($this->user, "$this->path/people", 1440, 900)
        ->click('thead th.fi-ta-selection-cell .fi-ta-page-checkbox')->click('[data-enroll-bulk]')->assertSee('1 ready')->assertSee('1 needs review')
        ->assertScript('(window.confirm = () => window.leaves ?? false)()', false)
        ->click("[data-row='$alex->id']")->assertSeeIn('[data-plan]', 'Alex Kim')
        ->click('[data-owner]')->keys('dialog input[x-ref="ownerSearch"]', 'Escape')
        ->assertScript('document.activeElement.hasAttribute("data-owner") && !!document.querySelector("dialog[open]")')
        ->click("[data-address='$alex->id']")->assertVisible('[data-option="kim@northwind.test"]')->keys("[data-address='$alex->id']", 'Escape')
        ->assertScript('document.activeElement.hasAttribute("data-address") && !!document.querySelector("dialog[open]")')
        ->click("[data-address='$alex->id']")->click('[data-option="kim@northwind.test"]')->assertSee('2 ready')
        ->type('[data-words]', 'Alex only')->select('[data-first-wait] select', 'calendar')->type('[data-wait]', '3')->type('[data-plan] [data-notes]', 'Ask about timing')
        ->keys("[data-row='$lee->id']", 'Enter')->assertSeeIn('[data-plan]', 'Lee Park')
        ->assertValue('[data-words]', 'Check in')->assertValue('[data-wait]', '0')->type('[data-words]', 'Lee only')
        ->click("[data-row='$alex->id']")->assertSeeIn('[data-plan]', 'Alex Kim')
        ->type('[data-wait]', '')->assertVisible('[data-wait]')->type('[data-wait]', '3')
        ->assertValue('[data-words]', 'Alex only')->assertValue('[data-wait]', '3')->assertValue('[data-plan] [data-notes]', 'Ask about timing')
        ->assertSeeIn("[data-address='$alex->id']", 'kim@northwind.test')
        ->click("[data-address='$alex->id']")->assertVisible('[data-option="kim@northwind.test"]')->keys("[data-address='$alex->id']", 'Escape')
        ->assertScript('document.activeElement.hasAttribute("data-address") && !!document.querySelector("dialog[open]")')
        ->assertMissing('[data-option="kim@northwind.test"]')->click("[data-remove='$alex->id']")
        ->assertSee('1 ready')->assertValue('[data-words]', 'Lee only')
        ->assertScript('document.activeElement.dataset.row', $lee->id)->keys("[data-row='$lee->id']", 'Escape')
        ->assertVisible('dialog[open]')->assertScript('window.leaves = true')->keys("[data-row='$lee->id']", 'Escape')
        ->assertMissing('dialog[open]')->assertScript('document.activeElement.hasAttribute("data-enroll-bulk")')->assertNoJavaScriptErrors();
    expect($this->sequence->refresh()->draft->steps[0]->title)->toBe('Check in');
});

it('keeps the next name a person types while the last pick is still being added', function (): void {
    [$alex, $lee] = array_map(fn (string $name): People => People::factory()->for($this->workspace)->create(['name' => $name]), ['Alex Kim', 'Lee Park']);
    $page = visitAs($this->user, "$this->path/sequences/{$this->sequence->id}", 1440, 900)
        ->click('[data-enroll-version]')->type('[data-add-record]', 'Alex')->assertVisible("[data-result='$alex->id']");
    $page->script(<<<JS
        (() => {
            document.querySelector("[data-result='$alex->id']").click();
            const field = document.querySelector('[data-add-record]');
            field.value = 'Lee';
            field.dispatchEvent(new Event('input', { bubbles: true }));
        })()
    JS);

    $page->click("[data-result='$lee->id']")->assertSee('2 ready')->assertValue('[data-add-record]', '')->assertFocused('[data-add-record]')->assertNoJavaScriptErrors();
});

it('previews the publication on a phone without touching the editor draft', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => str_repeat('Northwind ', 20)]);
    $person = People::factory()->for($this->workspace)->for($company)->create();
    visitAs($this->user, "$this->path/sequences/{$this->sequence->id}", 390, 844)
        ->click('[data-enroll-version]')->assertVisible('[data-choose-version]')->assertFocused('#enrollment-heading')->type('[data-add-record]', 'Northwind')->click("[data-result='$company->id']")
        ->click("[data-row='$company->id']")->assertVisible('[data-plan-name]')->assertSeeIn('[data-plan-name]', 'Northwind')->assertFocused('[data-back-records]')->assertVisible('[data-plan]')->assertValue('[data-words]', 'Check in')
        ->select('[data-recipient]', $person->id)->assertSee('1 ready')->type('[data-words]', "Write down what was agreed\nand who signs the plan this year")
        ->assertValue('[data-words]', 'Write down what was agreed and who signs the plan this year')->keys('[data-words]', 'Enter')
        ->assertScript('(({ scrollWidth, clientWidth, scrollHeight, clientHeight }) => scrollWidth <= clientWidth && scrollHeight <= clientHeight)(document.querySelector("[data-words]"))')
        ->click('[data-back-records]')->assertMissing('[data-plan-name]')->click("[data-row='$company->id']")->assertValue('[data-words]', 'Write down what was agreed and who signs the plan this year')
        ->assertAttribute("[data-row='$company->id']", 'aria-current', 'true')->assertAttributeMissing("[data-row='$company->id']", 'aria-pressed')
        ->assertScript('(window.confirm = () => window.leaves ?? false)()', false)->click('[data-cancel-enrollment]')->assertVisible('dialog[open]')
        ->assertScript('window.leaves = true')->assertScript('document.documentElement.scrollWidth', 390)->assertScript('document.querySelector("dialog[open]").scrollWidth <= 390')
        ->click('[data-cancel-enrollment]')->assertMissing('dialog[open]')->assertScript('document.activeElement.hasAttribute("data-enroll-version")')
        ->assertNoJavaScriptErrors();
});

it('opens from a company, an opportunity, a person and an unlinked task without a mailbox', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->create();
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    Task::factory()->for($this->workspace)->create(['title' => 'Write proposal']);
    $page = visitAs($this->user, "$this->path/tasks", 1440, 900)->click('Write proposal')->click('[data-enroll-record]')
        ->assertSee('Link a person, company or opportunity first.')->click('[data-close-enrollment]');
    foreach (['companies' => $company, 'people' => $person, 'opportunities' => $opportunity] as $slug => $record) {
        $page->navigate("$this->path/$slug/$record->id")->click('[data-enroll-record]')
            ->assertSeeIn('[data-plan]', $record->name)->click('[data-close-enrollment]')->assertNoJavaScriptErrors();
    }
});
