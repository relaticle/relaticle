<?php

declare(strict_types=1);

use App\Actions\Task\CompleteTask;
use App\Enums\CustomAttributes\TaskField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;

pest()->group('webkit');

mutates(StepControls::class, Recipients::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    resolve(CurrentWorkspace::class)->set($workspace);
    Filament::setTenant($workspace);
    $this->path = "/app/$workspace->slug";
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Trial follow-up', 'steps' => [
            ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send pricing', 'policy' => 'ask'],
            ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Discuss pricing', 'gap' => 2],
            ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Close trial', 'gap' => 2],
        ],
    ], 0);
    resolve(PublishSequence::class)->execute($this->user, $sequence, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $sequence, 2, true);
    $this->person = People::factory()->for($workspace)->create(['name' => 'Lee Martin']);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$this->person->id => 'people'])->call('start');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->row = Enrollment::sole();
    $this->progress = "$this->path/sequences/$sequence->id?enrollment={$this->row->id}";
    $this->travelTo('2027-01-06 10:00:00');
});

it('records the step when the task is ticked and shows it on its progress row', function (): void {
    $task = Task::sole();
    resolve(CompleteTask::class)->execute($this->user, $task);
    visitAs($this->user, "$this->path/people/{$this->person->id}", 390, 844)
        ->assertSeeIn('[data-step-controls]', 'Discuss pricing')->assertMissing('[data-outcome=sent]')
        ->click('[data-run-link]')->assertSeeIn('[data-timeline]', 'Email logged')
        ->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
    expect($this->row->run->events()->where('reason', 'sent')->count())->toBe(1);
});

it('resolves Monday on Wednesday', function (): void {
    $page = visitAs($this->user, "$this->path/tasks", 1440, 900)->click('Send pricing')
        ->assertSeeIn('[data-step-controls]', 'Overdue')->assertScript('document.querySelector("[data-confirm-step]").getClientRects().length', 0)->click('[data-outcome=sent]')
        ->type('[data-attempt-date]', '2027-01-04T09:00')->click('[data-confirm-step]')->assertSee('Email logged')->assertNoJavaScriptErrors();
    $this->artisan('sequences:run-due')->assertSuccessful();
    $page->navigate("$this->path/people/{$this->person->id}")->assertVisible('[data-contact-made]')
        ->assertScript('[...document.querySelectorAll("[x-init*=__lazyLoad], [x-intersect*=__lazyLoad]")].filter((el) => el.checkVisibility()).map((el) => el.getAttribute("wire:name")).join()', '')
        ->assertScript('Alpine.$data(document.querySelector(".fi-tabs")).isLoadingBadges', false)->assertNoJavaScriptErrors()
        ->click('[data-run-link]')->assertQueryStringHas('enrollment', $this->row->id)
        ->assertSeeIn('[data-timeline]', 'Email logged')->keys('[data-contact-made]', 'Enter')
        ->assertVisible('[data-confirm-step]')->keys('[data-confirm-step]', 'Enter')->assertSeeIn('[data-run-state]', 'Contact made')
        ->assertNotPresent('[data-stop-run]')->assertNoJavaScriptErrors();
    $this->travelTo('2027-01-08 15:00:00');
    $this->artisan('sequences:run-due')->assertSuccessful();
    expect(Task::where('title', 'Close trial')->count())->toBe(0)->and($this->row->run->state)->toBe('contacted');
    $this->assertDatabaseCount('emails', 0);
});

it('pauses from a phone, returns to the same row and rejects stale work', function (): void {
    $page = visitAs($this->user, $this->progress, 390, 844)->assertVisible('[data-contact-made]')->assertMissing('[data-pause-run]')->assertSeeIn('[data-timeline]', 'Overdue')
        ->assertScript('document.querySelector("[data-run-menu]").getBoundingClientRect().top - document.querySelector("[data-outcome=sent]").getBoundingClientRect().top', 0)
        ->resize(852, 393)->assertVisible('[data-pause-run]')->resize(320, 568)->assertMissing('[data-contact-made]')->assertMissing('[data-pause-run]')
        ->resize(390, 844)->assertVisible('[data-contact-made]')
        ->click('[data-run-menu]')->assertMissing('[data-folded=contacted]')->keys('[data-folded=paused]', 'Enter')->assertFocused('[data-run-reason]')
        ->keys('[data-run-reason]', 'Escape')->assertFocused('[data-run-menu]')->assertScript('document.querySelector("[data-run-actions]").closest("[role=menu]").style.display', 'none')
        ->click('[data-run-menu]')->click('[data-folded=paused]')->type('[data-run-reason]', 'Awaiting review')->keys('[data-confirm-step]', 'Enter')
        ->assertSeeIn('[data-timeline]', 'Awaiting review')->assertVisible('[data-resume-run]')
        ->assertScript('document.documentElement.scrollWidth', 390)->keys('[data-resume-run]', 'Escape')
        ->assertFocused("[data-target='{$this->person->id}']")->keys(':focus', 'Enter')
        ->click('[data-resume-run]')->type('[data-attempt-date]', '2027-01-07T10:00')->click('[data-confirm-step]')
        ->assertSeeIn('[data-timeline]', 'Resumed')->assertSeeIn('[data-timeline]', 'Original')->assertDontSeeIn('[data-timeline]', 'Overdue')
        ->click('[data-outcome=sent]');
    livewire(StepControls::class, ['enrollmentId' => $this->row->id])->set('reason', 'Trial ended')->call('apply', 'stopped')->assertHasNoErrors();
    $page->click('[data-confirm-step]')->assertSee('This step changed')->assertSeeIn('[data-timeline]', 'Trial ended')
        ->assertCount('.fi-no-notification:has-text("This step changed")', 1)
        ->assertMissing('[data-outcome=sent]')->assertNoJavaScriptErrors();
    expect($this->row->run->state)->toBe('stopped');
});

it('saves unrelated task edits without undoing reassignment, resume or completion', function (): void {
    $member = User::factory()->create(['name' => 'Dana Gray']);
    $this->user->currentWorkspace->users()->attach($member, ['role' => 'member']);
    $task = Task::sole();
    $status = CustomAttribute::forEntity(Task::class)->where('code', TaskField::STATUS)->sole();
    $page = visitAs($this->user, "$this->path/tasks?task=$task->id", 1440, 900)
        ->type('[id="mountedActionSchema0.title"]', 'Send updated pricing')
        ->click('[data-run-menu]')->click('[data-reassign-step]')->select('[data-assignee]', $member->id)->click('[data-confirm-step]')->assertSee('Reassigned')
        ->assertVisible('.fi-linked-records-chip[title="Dana Gray"]')
        ->click('[data-pause-run]')->type('[data-run-reason]', 'Awaiting legal')->click('[data-confirm-step]')->assertVisible('[data-resume-run]')
        ->click('[data-resume-run]')->type('[data-attempt-date]', '2027-01-07T11:00')->click('[data-confirm-step]')->assertSee('Resumed')
        ->click('[data-outcome=sent]')->type('[data-attempt-date]', '2027-01-06T09:00')->click('[data-confirm-step]')->assertSee('Email logged');
    expect($task->assignees()->pluck('users.id')->all())->toBe([$member->id]);
    $page->click('Save changes')->assertMissing('[data-step-controls]')->assertDontSee('Send updated pricing')
        ->navigate("$this->path/tasks?task=$task->id")->assertValue('[id="mountedActionSchema0.title"]', 'Send updated pricing')
        ->assertMissing('[data-outcome=sent]')->assertNoJavaScriptErrors();
    $task->refresh()->load('customAttributeValues.customAttribute', 'assignees');
    expect([$task->assignees->modelKeys(), $task->customAttributeValues->firstWhere('customAttribute.code', 'due_date')->datetime_value->toDateTimeString(), $task->getCustomAttributeValue($status)])
        ->toBe([[$member->id], '2027-01-07 11:00:00', $status->optionIdsIn(OptionCategory::Completed)[0]]);
});

it('distinguishes two recipients of one company on both the record and task cards', function (): void {
    $workspace = $this->user->currentWorkspace;
    $company = Company::factory()->for($workspace)->create(['name' => 'Horizon Textiles']);
    foreach (['Maya Chen', 'Rosa Green'] as $name) {
        $person = People::factory()->for($workspace)->for($company)->create(['name' => $name]);
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$company->id => 'company'])
            ->call('recipient', $company->id, $person->id)->call('start')->assertSet("results.$company->id.disposition", 'started');
    }
    $this->artisan('sequences:run-due')->assertSuccessful();
    $page = visitAs($this->user, "$this->path/companies/$company->id", 390, 844)->assertSee($company->name);
    $cards = $page->script("[...document.querySelectorAll('[data-step-controls]')].map(card => card.innerText)");
    $task = Enrollment::where('recipient_id', $person->id)->sole()->reminders()->sole()->task_id;
    $page->assertScript('document.documentElement.scrollWidth', 390)->navigate("$this->path/tasks?task=$task")->assertVisible('[data-step-controls]')->assertNoJavaScriptErrors();
    $text = $page->script("document.querySelector('[data-step-controls]').innerText");
    expect($cards)->toHaveCount(2)->and(implode(' ', $cards))->toContain('Maya Chen', 'Rosa Green')->not->toContain(' · #')
        ->and($text)->toContain('Rosa Green')->not->toContain('Maya Chen')->not->toContain(' · #');
});

it('distinguishes namesakes without email before stopping a company follow-up', function (string $surface): void {
    $workspace = $this->user->currentWorkspace;
    $company = Company::factory()->for($workspace)->create(['name' => 'Northwind']);
    $people = People::factory()->count(2)->for($workspace)->for($company)->create(['name' => 'Lee Park']);
    foreach ($people as $person) {
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$company->id => 'company'])
            ->call('recipient', $company->id, $person->id)->call('start')->assertSet("results.$company->id.disposition", 'started');
    }
    $this->artisan('sequences:run-due')->assertSuccessful();

    $page = visitAs($this->user, "$this->path/companies/$company->id", 390, 844)->assertCount('[data-run-menu]', 2);
    $cards = [];
    foreach ($people as $index => $person) {
        $enrollment = Enrollment::where('recipient_id', $person->id)->sole();
        if ($surface === 'task') {
            $task = $enrollment->reminders()->sole()->task_id;
            $page->navigate("$this->path/tasks?task=$task")->assertVisible("[data-run-link][href*='$enrollment->id']")
                ->assertQueryStringHas('task', $task)->assertVisible('[data-run-menu]');
        }
        $card = "[data-step-controls]:has([data-run-link][href*='$enrollment->id'])";
        $page->assertVisible("$card [data-run-menu]")->assertScript('document.documentElement.scrollWidth', 390);
        $cards[$index] = $page->script("document.querySelector(\"$card\").innerText");
        expect($cards[$index])->toContain('Lee Park · #'.substr($person->id, -6));
        expect($enrollment->protected_values['recipient'])->toBe('Lee Park');
    }

    $page->assertNoJavaScriptErrors();
    expect($cards)->toHaveCount(2);
    expect($cards[1])->not->toBe($cards[0]);
})->with(['company', 'task']);

it('takes a skipped task off the list and keeps its page as history of the run', function (): void {
    $first = Task::sole();
    $page = visitAs($this->user, "$this->path/tasks?task=$first->id", 1440, 900)->click('[data-run-menu]')->click('[data-outcome=skipped]')
        ->click('[data-confirm-step]')->assertSee('Skipped');
    $this->artisan('sequences:run-due')->assertSuccessful();
    $next = Task::where('title', 'Discuss pricing')->sole();
    $page->navigate("$this->path/tasks")->assertSee($next->title)->assertDontSee($first->title)
        ->navigate("$this->path/tasks?task=$next->id")->assertVisible('[data-outcome=completed]')
        ->navigate("$this->path/tasks?task=$first->id")->assertValue('[id="mountedActionSchema0.title"]', $first->title)
        ->assertVisible('[data-run-link]')->assertMissing('[data-outcome=completed]')->assertNoJavaScriptErrors();
});

it('updates the record overview after a run action and keeps the panel, its message and focus', function (string $choice, string $confirm, string $label, string $message): void {
    $page = visitAs($this->user, "$this->path/people/{$this->person->id}", 900, 1600)
        ->assertSeeIn('.fi-record-highlights', 'Send pricing')->assertSeeIn('.fi-record-overview-related', 'Send pricing');
    if ($choice === '[data-stop-run]') {
        $page->click('[data-run-menu]');
    }
    $page->click($choice)->type('[data-run-reason]', 'Customer is away')
        ->assertScript('[...document.querySelectorAll("[data-confirm-step], [data-confirm-stop]")].filter((button) => button.checkVisibility()).map((button) => button.innerText.trim()).join()', $label)
        ->click($confirm)->assertSeeIn('.fi-no', $message)
        ->assertDontSeeIn('.fi-record-highlights', 'Send pricing')->assertDontSeeIn('.fi-record-overview-related', 'Send pricing')
        ->assertSeeIn('.fi-no', $message)->assertSeeIn('[data-run-status]', $message)->assertFocused('[data-step-controls]')->assertNoJavaScriptErrors();
})->with([
    'pause' => ['[data-pause-run]', '[data-confirm-step]', 'Confirm', 'Paused'],
    'stop' => ['[data-stop-run]', '[data-confirm-stop]', 'Stop', 'Stopped'],
]);

it('keeps the buttons of a run on one row beside a record and moves the rest to the menu', function (): void {
    $this->user->update(['locale' => 'de']);
    $page = visitAs($this->user, "$this->path/people/{$this->person->id}", 1440, 900)->assertVisible('[data-outcome=sent]')->assertMissing('[data-pause-run]')
        ->assertScript('(() => { const button = document.querySelector("[data-outcome=sent]"); return button.parentElement.offsetHeight === button.offsetHeight; })()');
    $page->click('[data-run-menu]')->click('[data-folded=paused]')->assertFocused('[data-run-reason]')->assertNoJavaScriptErrors();
});

it('opens the form of a run above the phone tab bar', function (): void {
    visitAs($this->user, "$this->path/people/{$this->person->id}", 320, 480)
        ->click('[data-run-menu]')->click('[data-reassign-step]')->assertFocused('[data-assignee]')
        ->assertScript('document.querySelector("[data-confirm-step]").getBoundingClientRect().bottom <= document.querySelector(".fi-bottom-nav").getBoundingClientRect().top')
        ->assertNoJavaScriptErrors();
});

it('links a viewer to a sequence only while they may open it', function (): void {
    $viewer = User::factory()->create();
    $workspace = $this->user->currentWorkspace;
    $workspace->users()->attach($viewer, ['role' => 'viewer']);
    $viewer->switchWorkspace($workspace);
    $record = "$this->path/people/{$this->person->id}";
    visitAs($viewer, $record, 1440, 900)->assertVisible("[data-run-link][href\$='$this->progress']")->assertNoJavaScriptErrors();
    visitAs($viewer, $this->progress, 1440, 900)->assertVisible('[data-timeline]')->assertMissing('[data-run-menu]')->assertNoJavaScriptErrors();

    Sequence::query()->withoutGlobalScopes()->update(['access' => SequenceAccess::None]);

    visitAs($viewer, $record, 1440, 900)->assertSee($this->person->name)->assertMissing('[data-run-link]')->assertNoJavaScriptErrors();
    $this->actingAs($viewer)->get($this->progress)->assertNotFound();
});

it('retries a lost response without recording a second attempt', function (string $surface): void {
    $url = $surface === 'task' ? "$this->path/tasks?task=".Task::sole()->id : "$this->path/people/{$this->person->id}";
    $page = visitAs($this->user, $url, 390, 844)
        ->click('[data-outcome=sent]')->type('[data-attempt-date]', '2027-01-04T09:00');
    $page->script(<<<'JS'
        window.fetch = ((original) => async (input, init) => {
            if (!init?.body?.includes('"method":"apply"')) return original(input, init);
            window.fetch = original;
            const response = await original(input, init);
            window.applyStatus = response.status;
            throw new TypeError('Lost response');
        })(window.fetch);
        JS);
    $page->click('[data-confirm-step]')->assertSeeIn('.fi-no', 'try again')
        ->assertScript('window.applyStatus', 200)->assertValue('[data-attempt-date]', '2027-01-04T09:00')
        ->click('[data-confirm-step]')->assertSeeIn('.fi-no', 'Email logged')
        ->assertDontSee('This step changed')->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
    expect($this->row->run->events()->where('reason', 'sent')->count())->toBe(1)
        ->and($this->row->run->wake_at->toDateString())->toBe('2027-01-06');
})->with(['record', 'task']);
