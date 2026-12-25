<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Relaticle\Sequences\Actions\EnrollRecord;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\ResolveOverlap;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Execution\Actions\StartRun;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Execution\Models\RunEvent;
use Relaticle\Sequences\Execution\Models\StepRun;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\RunProgressQuery;

mutates(EnrollRecord::class, StartRun::class, EnrollRecords::class, Recipients::class, ResolveOverlap::class, RunProgressQuery::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Trial follow-up', 'steps' => [
            ['id' => $this->first, 'kind' => 'email', 'title' => 'Email'],
            ['id' => $this->second, 'kind' => 'task', 'title' => 'Call', 'gap' => 2],
        ],
    ], 0);
    $this->version = resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
});

it('retries a recipient-less start', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $sources = [$opportunity->id => 'opportunity'];
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $sources)->assertSee('1 ready')->assertSeeHtml('data-start');
    $other = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $sources);
    $request = ['components' => [[
        'snapshot' => json_encode($dialog->snapshot, JSON_THROW_ON_ERROR), 'updates' => [],
        'calls' => [['method' => 'start', 'params' => [], 'path' => '']],
    ]]];
    $this->travelTo('2027-01-04 09:07:00');
    $dialog->call('start')->assertSet("results.$opportunity->id.disposition", 'started');
    $firstId = $dialog->get("results.$opportunity->id.enrollmentId");
    $other->call('start')->assertSet("results.$opportunity->id.enrollmentId", $firstId)->assertSet("results.$opportunity->id.disposition", 'existing');
    $draft = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial', 'days' => [2]], 3);
    resolve(PublishSequence::class)->execute($this->user, $draft, 4);
    $response = $this->withHeaders(['X-Livewire' => 'true'])->postJson(Livewire::getUpdateUri(), $request)->assertOk();
    $snapshot = json_decode($response->json('components.0.snapshot'), true, flags: JSON_THROW_ON_ERROR);
    $secondId = $snapshot['data']['results'][0][$opportunity->id][0]['enrollmentId'];
    expect($secondId)->toBe($firstId)->not->toBeNull()
        ->and(Enrollment::sole()->recipient_id)->toBeNull()
        ->and(Run::sole()->version_id)->toBe($this->version->id)
        ->and(Run::sole()->wake_at->toDateTimeString())->toBe('2027-01-04 09:00:00')
        ->and(StepRun::count())->toBe(2)->and(RunEvent::sole()->actor_id)->toBe($this->user->id);
    $request['components'][0]['updates'] = ["rows.$opportunity->id.overrides.$this->first.title" => 'Different intent'];
    $response = $this->postJson(Livewire::getUpdateUri(), $request)->assertOk();
    expect(array_column(resolve(NotificationMailbox::class)->pull([$response->json('filamentNotificationBatch')]), 'title'))->toBe([__('sequences::progress.conflict')]);
    $this->user->update(['email_verified_at' => null]);
    $this->postJson(Livewire::getUpdateUri(), $request)->assertForbidden();
});

it('replays every row including skips after eligibility changes without creating work', function (): void {
    $note = Note::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['pat@example.test']]]);
    Mail::fake();
    Queue::fake();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people', $note->id => 'note'])
        ->set("rows.$person->id.address", ' PAT@example.test ')->set("rows.$person->id.overrides.$this->second", ['gap' => '4', 'notes' => 'Trial only'])
        ->assertSee('1 ready')->assertSee('1 skipped')->call('start')->assertSet("results.$note->id.disposition", 'skip');
    $results = $dialog->get('results');
    $note->people()->attach($person);
    $dialog->set("rows.$person->id.address", 'pat@example.test')->set("rows.$person->id.overrides.$this->second", ['notes' => 'Trial only', 'gap' => 4])
        ->call('start')->assertSet('results', $results);
    $dialog->set("rows.$person->id.overrides.$this->second.notes", 'Different instructions')->call('start')->assertNotified(__('sequences::progress.conflict'));
    $enrollment = Enrollment::sole();
    expect($enrollment->address)->toBe('pat@example.test')->and($enrollment->protected_values['recipient'])->toBe($person->name)
        ->and($enrollment->overrides[$this->second]['notes'])->toBe('Trial only')
        ->and(StepRun::where('step_id', $this->second)->sole()->original_at->toDateString())->toBe('2027-01-08')
        ->and(Task::count())->toBe(0);
    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
});

it('requires review when a search hides a changed person', function (): void {
    $alex = People::factory()->for($this->workspace)->create(['name' => 'Alex Kim']);
    $lee = People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$alex->id => 'people', $lee->id => 'people'])
        ->call('select', $alex->id)->assertSee('Lee Park');
    $lee->update(['name' => 'Lee Martin']);
    $dialog->set('search', 'Alex')->assertDontSee('Lee Martin')->call('start');
    expect(Enrollment::where('target_id', $lee->id)->exists())->toBeFalse();
    $dialog->assertSet('selected', $lee->id)->assertSee('Lee Martin')->assertNotified(__('sequences::progress.changed'))->call('start');
    expect(Enrollment::count())->toBe(2)->and(Enrollment::where('target_id', $lee->id)->sole()->protected_values['target'])->toBe('Lee Martin');
});

it('keeps committed rows and their request IDs while correcting an incomplete company', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $company = Company::factory()->for($this->workspace)->create();
    $recipient = People::factory()->for($this->workspace)->for($company)->create();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people', $company->id => 'company']);
    $requests = $dialog->get('requests');
    $dialog->call('start')->assertSet('opened', true)->assertSet("results.$person->id.disposition", 'started')
        ->assertSet('requests', $requests)->assertSee('Enrolled')->assertSee('Choose a person')
        ->assertDispatched('sequence-enrolled')->call('start')->assertHasNoErrors()->assertSet('requests', $requests)
        ->call('recipient', $company->id, $recipient->id)->assertSet("requests.$person->id", $requests[$person->id])
        ->call('start')->assertHasNoErrors()->assertSet('opened', false)->assertSet("results.$person->id.disposition", 'started')
        ->assertSet("results.$company->id.disposition", 'started');
    expect(Enrollment::count())->toBe(2)->and(RunEvent::count())->toBe(2);
});

it('refuses to assign an overlap to a viewer even after a role change', function (): void {
    $owner = User::factory()->create();
    $this->workspace->users()->attach($owner, ['role' => 'member']);
    $person = People::factory()->for($this->workspace)->create();
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $person->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->call('start');
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])
        ->call('recipient', $opportunity->id, $person->id)->set("rows.$opportunity->id.ownerId", $owner->id)->assertSee($owner->email);
    $this->workspace->users()->updateExistingPivot($owner, ['role' => 'viewer']);
    $dialog->call('start')->assertSet("results.$opportunity->id.disposition", 'review')->assertDontSee($owner->email)
        ->set("rows.$opportunity->id.ownerId", $this->user->id)->call('start')->assertSet("results.$opportunity->id.disposition", 'pending');
    expect(Enrollment::where('target_id', $opportunity->id)->sole()->owner_id)->toBe($this->user->id);
});

it('keeps the followed person after deleting the context and reuses the run in a mixed batch', function (): void {
    [$person, $other] = People::factory()->count(2)->for($this->workspace)->create();
    $note = Note::factory()->for($this->workspace)->create();
    $note->people()->attach($person);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$note->id => 'note'])->call('start');
    $original = Enrollment::sole();
    $note->delete();
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people', $other->id => 'people'])
        ->call('start')->assertOk()->assertSet("results.$person->id.enrollmentId", $original->id)->assertSet("results.$other->id.disposition", 'started');
    $progress = livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->call('select', $original->id)->assertSee($person->name);
    $person->delete();
    $progress->call('$refresh')->assertDontSee($person->name)->assertSee($other->name)->call('select', $original->id)->assertNotFound();
});

it('reviews an overlap after the context task is deleted but still checks the recipient', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $person->id]);
    $task = Task::factory()->for($this->workspace)->create();
    $task->opportunities()->attach($opportunity);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->call('start');
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$task->id => 'task'])
        ->call('recipient', $task->id, $person->id)->call('start')->assertSet("results.$task->id.disposition", 'pending');
    $pending = Enrollment::where('target_id', $opportunity->id)->sole();
    $task->delete();
    $progress = livewire(Recipients::class, ['sequenceId' => $this->sequence->id, 'enrollment' => $pending->id])
        ->assertOk()->call('resolve', $pending->id, true)->assertHasNoErrors();
    expect($pending->run->state)->toBe('waiting');
    $person->delete();
    $progress->call('select', $pending->id)->assertNotFound();
});

it('distinguishes same-name opportunities in progress without recipients', function (): void {
    $north = Company::factory()->for($this->workspace)->create(['name' => 'Northwind']);
    $south = Company::factory()->for($this->workspace)->create(['name' => 'Contoso']);
    $first = Opportunity::factory()->for($this->workspace)->for($north)->create(['name' => 'Renewal']);
    $second = Opportunity::factory()->for($this->workspace)->for($south)->create(['name' => 'Renewal']);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$first->id => 'opportunity', $second->id => 'opportunity'])
        ->assertSee('Renewal · Northwind')->assertSee('Renewal · Contoso')->call('start');
    $progress = livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertSee('Renewal · Northwind')->assertSee('Renewal · Contoso');
    foreach ([$first->id => $north->name, $second->id => $south->name] as $id => $name) {
        $progress->call('select', Enrollment::where('target_id', $id)->sole()->id);
        expect(substr_count(strip_tags($progress->html()), "Renewal · $name"))->toBe(2);
    }
    $second->update(['company_id' => $north->id]);
    $progress->call('$refresh')->assertSee('Renewal · Northwind · #'.substr($first->id, -6))
        ->assertSee('Renewal · Northwind · #'.substr($second->id, -6));
});

it('lists a run the assistant started without a reload', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $progress = livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->assertDontSee($person->name);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->call('start');

    $progress->dispatch('ai-write-completed', entityType: 'sequence_enrollment', operation: 'create')->assertSee($person->name);
});

it('rejects a changed publication, protected name, unpreviewed schedule and removed address', function (): void {
    $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['pat@example.test']]]);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])
        ->set("rows.$person->id.address", 'pat@example.test');
    $person->update(['name' => 'Renamed']);
    $dialog->call('start')->assertNotified(__('sequences::progress.changed'))->assertSee('Renamed');
    $person->update(['custom_attributes' => ['emails' => []]]);
    $dialog->call('start')->assertSee('Choose an address again.')->set("rows.$person->id.address", '');
    $response = $this->withHeaders(['X-Livewire' => 'true'])->postJson(Livewire::getUpdateUri(), ['components' => [[
        'snapshot' => json_encode($dialog->snapshot, JSON_THROW_ON_ERROR), 'updates' => ["rows.$person->id.overrides.$this->first.gap" => 4],
        'calls' => [['method' => 'start', 'params' => [], 'path' => '']],
    ]]])->assertOk();
    expect(array_column(resolve(NotificationMailbox::class)->pull([$response->json('filamentNotificationBatch')]), 'title'))->toContain(__('sequences::progress.changed'));
    $draft = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial', 'days' => [2]], 3);
    resolve(PublishSequence::class)->execute($this->user, $draft, 4);
    $dialog->call('start')->assertSee('Choose the latest published version.');
    expect(Run::count())->toBe(0);
});

it('holds separate opportunities sharing an address until their owner decides once', function (): void {
    $people = People::factory()->count(2)->for($this->workspace)->create(['custom_attributes' => ['emails' => ['sales@example.test']]]);
    $first = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $people[0]->id]);
    $second = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $people[1]->id]);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$first->id => 'opportunity', $second->id => 'opportunity']);
    foreach ([$first, $second] as $index => $record) {
        $dialog->call('recipient', $record->id, $people[$index]->id)->set("rows.$record->id.address", 'Sales@example.test');
    }
    $dialog->assertSee('1 ready')->assertSee('1 needs review')->call('start')->assertSet("results.$second->id.disposition", 'pending');
    $pending = Enrollment::where('target_id', $second->id)->sole();
    expect(Enrollment::count())->toBe(2)->and($pending->run->state)->toBe('pending')->and($pending->run->wake_at)->toBeNull();
    $progress = livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->call('select', $pending->id)
        ->assertSee($second->name)->assertSee('Start anyway')->call('resolve', $pending->id, true);
    $progress->call('resolve', $pending->id, false)->assertDontSee('Start anyway');
    expect($pending->run->refresh()->state)->toBe('waiting')->and($pending->run->wake_at)->not->toBeNull()
        ->and($pending->run->events()->count())->toBe(2)->and(Task::count())->toBe(0);
});

it('names and links each sequence that held the person before an overlap run, and none that came later', function (): void {
    [$alex, $kim] = People::factory()->count(2)->for($this->workspace)->create();
    $versions = array_map(function (string $name): string {
        $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => $name, 'steps' => [['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call']]], 0);
        $version = resolve(PublishSequence::class)->execute($this->user, $sequence, 1);
        resolve(SetSequenceEnabled::class)->execute($this->user, $sequence, 2, true);

        return $version->id;
    }, ['Renewal calls', 'Later calls']);
    foreach ([[$kim, $this->version->id], [$alex, $this->version->id], [$alex, $versions[0]], [$alex, $versions[1]]] as [$person, $versionId]) {
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'], versionId: $versionId)->call('start')->assertHasNoErrors();
        $this->travel(1)->minutes();
    }
    $held = Enrollment::where('sequence_id', $this->sequence->id)->where('target_id', $alex->id)->sole();
    $unrelated = Enrollment::where('target_id', $kim->id)->sole();

    $overlap = Enrollment::whereRelation('run', 'version_id', $versions[0])->sole();

    livewire(Recipients::class, ['sequenceId' => $overlap->sequence_id])->assertSee('Start anyway')
        ->assertSee('Trial follow-up')->assertSeeHtml($held->id)->assertDontSee('Later calls')->assertDontSeeHtml($unrelated->id);
});

it('plans the steps of an overlap run from the day its owner approves it', function (): void {
    [$alex, $lee] = People::factory()->count(2)->for($this->workspace)->create(['custom_attributes' => ['emails' => ['pilot@example.test']]]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$alex->id => 'people'])
        ->set("rows.$alex->id.address", 'pilot@example.test')->call('start');
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$lee->id => 'people'])
        ->set("rows.$lee->id.address", 'pilot@example.test')->call('start')->assertSet("results.$lee->id.disposition", 'pending');
    $pending = Enrollment::where('recipient_id', $lee->id)->sole();
    $this->travelTo('2027-01-14 10:00:00');
    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->call('resolve', $pending->id, true)->assertHasNoErrors();
    $planned = $pending->run->steps()->pluck('planned_at', 'step_id');
    expect($pending->run->refresh()->wake_at->toDateTimeString())->toBe('2027-01-14 10:00:00')
        ->and($planned[$this->first]->toDateTimeString())->toBe('2027-01-14 10:00:00')
        ->and($planned[$this->second]->toDateTimeString())->toBe('2027-01-18 09:00:00');
});

it('approves an overlap run that was enrolled without the only address on purpose', function (): void {
    $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['pilot@example.test']]]);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $person->id]);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->call('start');
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])->call('recipient', $opportunity->id, $person->id)
        ->set("rows.$opportunity->id.address", '')->call('start')->assertSet("results.$opportunity->id.disposition", 'pending');
    $pending = Enrollment::where('target_id', $opportunity->id)->sole();

    livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->call('resolve', $pending->id, true)->assertHasNoErrors();

    expect([$pending->refresh()->address, $pending->run->state])->toBe([null, 'waiting']);
});

it('holds outreach added since preview and refuses approval after the address disappears', function (): void {
    [$alex, $lee] = People::factory()->count(2)->for($this->workspace)->create(['custom_attributes' => ['emails' => ['pilot@example.test']]]);
    $first = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$alex->id => 'people'])
        ->set("rows.$alex->id.address", 'PILOT@example.test')->assertSee('1 ready');
    $second = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$lee->id => 'people'])
        ->set("rows.$lee->id.address", 'pilot@example.test')->assertSee('1 ready');
    $first->call('start')->assertSet("results.$alex->id.disposition", 'started');
    $second->call('start')->assertSet("results.$lee->id.disposition", 'pending');
    $pending = Enrollment::where('recipient_id', $lee->id)->sole();
    $progress = livewire(Recipients::class, ['sequenceId' => $this->sequence->id])->set('status', 'review')
        ->assertSet('selected', $pending->id)->assertSee($lee->name)->assertDontSee($alex->name);
    $lee->update(['custom_attributes' => ['emails' => []]]);
    $progress->call('resolve', $pending->id, true)->assertHasErrors('review');
    expect($pending->run->state)->toBe('pending')->and($pending->run->wake_at)->toBeNull()
        ->and($pending->run->events()->sole()->reason)->toBe('overlap');
    $progress->call('resolve', $pending->id, false)->assertSet('selected', $pending->id)->assertSee('Dismissed');
    expect($pending->run->refresh()->state)->toBe('dismissed')->and(Run::where('state', 'waiting')->count())->toBe(1);
});

it('allows only the assigned owner to dismiss and requires a deliberate restart on the latest version', function (): void {
    $owner = User::factory()->create();
    $this->workspace->users()->attach($owner, ['role' => 'member']);
    $owner->switchWorkspace($this->workspace);
    $person = People::factory()->for($this->workspace)->create();
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $person->id]);
    $sources = [$opportunity->id => 'opportunity'];
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->call('start');
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $sources)->call('recipient', $opportunity->id, $person->id)
        ->set("rows.$opportunity->id.ownerId", $owner->id)->call('start')->assertSet("results.$opportunity->id.disposition", 'pending');
    $pending = Enrollment::where('target_id', $opportunity->id)->sole();
    $params = ['sequenceId' => $this->sequence->id];
    livewire(Recipients::class, $params)->call('select', $pending->id)->assertDontSee('Start anyway')->call('resolve', $pending->id, true)->assertForbidden();
    $this->actingAs($owner);
    livewire(Recipients::class, $params)->call('select', $pending->id)->call('resolve', $pending->id, false)->assertSee('Dismissed');
    expect($pending->refresh()->ended_at)->not->toBeNull()->and($pending->run->wake_at)->toBeNull();
    $draft = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial', 'days' => [2]], 3);
    $latest = resolve(PublishSequence::class)->execute($this->user, $draft, 4);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $sources)->call('recipient', $opportunity->id, $person->id)
        ->assertSee('Restart')->call('start');
    expect(Run::count())->toBe(2);
    $dialog->call('restart', $opportunity->id)->call('start');
    expect(Run::count())->toBe(3)->and(Run::where('version_id', $latest->id)->sole()->state)->toBe('pending');
    $outsider = User::factory()->withWorkspace()->create();
    $this->actingAs($outsider);
    Filament::setTenant($outsider->currentWorkspace);
    livewire(Recipients::class, $params)->assertNotFound();
    expect(Run::count())->toBe(0)->and(Enrollment::count())->toBe(0)->and(StepRun::count())->toBe(0)->and(RunEvent::count())->toBe(0);
});

it('moves a start day without sending hours to the next one and never plans before now', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $dates = fn (string $day): array => array_values(array_map(static fn (CarbonImmutable $date): string => $date->toDateTimeString(),
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->set('startsOn', $day)->viewData('active')->dates));

    expect($dates('2027-01-09'))->toBe(['2027-01-11 09:00:00', '2027-01-13 09:00:00'])
        ->and($dates('2026-12-01'))->toBe(['2027-01-04 09:00:00', '2027-01-06 09:00:00']);
});

it('starts the remaining people on a day changed after the first ones started', function (): void {
    $alex = People::factory()->for($this->workspace)->create();
    $company = Company::factory()->for($this->workspace)->create();
    $recipient = People::factory()->for($this->workspace)->for($company)->create();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$alex->id => 'people', $company->id => 'company'])
        ->call('start')->assertSet("results.$alex->id.disposition", 'started')
        ->set('startsOn', '2027-01-09')->call('recipient', $company->id, $recipient->id)->call('start')->assertHasNoErrors();

    $planned = Enrollment::query()->with('run')->get()->mapWithKeys(static fn (Enrollment $row): array => [$row->target_id => $row->run->wake_at->toDateString()])->all();
    expect($dialog->get('opened'))->toBeFalse()->and($planned)->toEqual([$alex->id => '2027-01-04', $company->id => '2027-01-11']);
});

it('keeps the start day on today in the timezone of the chosen sequence until somebody picks another', function (): void {
    $this->travelTo('2027-01-04 23:30:00');
    $person = People::factory()->for($this->workspace)->create();
    $version = function (string $timezone): string {
        $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => $timezone, 'timezone' => $timezone, 'steps' => [['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call them']]], 0);

        return resolve(PublishSequence::class)->execute($this->user, $sequence, 1)->id;
    };
    [$berlin, $lima] = [$version('Europe/Berlin'), $version('America/Lima')];

    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'], versionId: $berlin)->assertSet('startsOn', '2027-01-05')
        ->call('chooseVersion', $lima)->assertSet('startsOn', '2027-01-04')
        ->set('startsOn', '2027-01-20')->call('chooseVersion', $berlin)->assertSet('startsOn', '2027-01-20');
});
