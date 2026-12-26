<?php

declare(strict_types=1);

use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Relaticle\Sequences\Actions\PublishSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SetSequenceEnabled;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;
use Relaticle\Sequences\Timing\StepSchedule;

mutates(EnrollRecords::class, EnrollmentInput::class, EnrollmentPreview::class, EnrollmentPreviewQuery::class, StepSchedule::class);

beforeEach(function (): void {
    $this->travelTo('2027-03-12 14:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'America/New_York']);
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $this->first = (string) Str::ulid();
    $this->second = (string) Str::ulid();
    $this->sequence = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Trial follow-up',
        'steps' => [
            ['id' => $this->first, 'kind' => 'email', 'title' => 'Check in', 'policy' => 'required'],
            ['id' => $this->second, 'kind' => 'task', 'title' => 'Discuss trial', 'gap' => 1, 'unit' => 'business'],
        ],
    ], 0);
    $this->version = resolve(PublishSequence::class)->execute($this->user, $this->sequence, 1);
    $this->sequence = resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 2, true);
});

it('asks which opportunity to follow and creates no tasks for a mixed selection', function (): void {
    $note = Note::factory()->for($this->workspace)->create();
    $choices = Opportunity::factory()->count(2)->for($this->workspace)->create();
    $note->opportunities()->attach($choices);
    $person = People::factory()->for($this->workspace)->create();
    $task = Task::factory()->for($this->workspace)->create();
    Mail::fake();
    Queue::fake();

    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [
        $note->id => 'note', $task->id => 'task', $person->id => 'people',
    ])->assertSee('Choose a record to follow')->assertSee($choices[0]->name)->assertSee($choices[1]->name)
        ->assertSee('Link a person, company or opportunity first.')->assertSee('1 ready')->assertSee('1 needs review')->assertSee('1 skipped');
    $dialog->call('follow', $note->id, 'opportunity:'.$choices[1]->id)->assertSee('2 ready');
    $preview = $dialog->viewData('previews')[$note->id];
    expect($preview->target->is($choices[1]))->toBeTrue()
        ->and($preview->recipient)->toBeNull()->and($preview->address)->toBeNull()->and($preview->sender)->toBeNull()
        ->and($preview->owner->is($this->user))->toBeTrue()
        ->and($preview->dates[$this->second]->toIso8601String())->toBe('2027-03-15T13:00:00+00:00');
    $openTasks = Task::query()->whereKeyNot($task->id)->count();
    expect($openTasks)->toBe(0);
    Mail::assertNothingOutgoing();
    Queue::assertNothingPushed();
});

it('distinguishes same-name opportunities and people without revealing another workspace', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Northwind']);
    $other = Company::factory()->for($this->workspace)->create(['name' => 'Contoso']);
    $hidden = Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['name' => 'Hidden company']);
    $note = Note::factory()->for($this->workspace)->create();
    foreach ([$company, $other, $hidden] as $business) {
        $note->opportunities()->attach(Opportunity::factory()->for($this->workspace)->for($business)->create(['name' => 'Renewal']));
    }
    foreach (['alex@northwind.test', 'kim@northwind.test'] as $address) {
        People::factory()->for($this->workspace)->for($company)->create(['name' => 'Alex Kim', 'custom_attributes' => ['emails' => [$address]]]);
    }
    $namesakes = People::factory()->count(2)->for($this->workspace)->for($company)->create(['name' => 'Lee Park']);

    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$note->id => 'note'])
        ->assertSee('Renewal · Northwind')->assertSee('Renewal · Contoso')->assertDontSee('Hidden company')->assertSee('1 needs review');
    $dialog->call('add', 'company', $company->id)->assertSee('Alex Kim · alex@northwind.test')->assertSee('Alex Kim · kim@northwind.test')
        ->assertSee('2 need review')->set('search', 'Renewal')->assertSee('Renewal · Northwind')->assertSee('Renewal · Contoso')->assertDontSee('Hidden company');
    $people = $dialog->viewData('active')->people;
    expect($people[$namesakes[0]->id])->toContain('Lee Park · Northwind')->not->toBe($people[$namesakes[1]->id]);
});

it('keeps large published notes out of inactive rows and can still remove a row', function (): void {
    $steps = array_map(static fn (int $index): array => [
        'id' => (string) Str::ulid(), 'kind' => 'task', 'title' => "Review $index", 'notes' => str_repeat('a', 10000),
    ], range(1, 10));
    $draft = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial', 'steps' => $steps], 3);
    $version = resolve(PublishSequence::class)->execute($this->user, $draft, 4);
    $ids = People::factory()->count(11)->for($this->workspace)->create()->modelKeys();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: array_fill_keys($ids, 'people'), versionId: $version->id);
    $first = "rows.$ids[0].overrides.{$steps[0]['id']}";
    $dialog->set("$first.title", 'Review terms')->set("$first.gap", '4');
    foreach (array_slice($ids, 1) as $id) {
        $dialog->call('select', $id)->assertSet('selected', $id);
    }

    $this->withHeaders(['X-Livewire' => 'true'])->postJson(Livewire::getUpdateUri(), ['components' => [[
        'snapshot' => json_encode($dialog->snapshot, JSON_THROW_ON_ERROR), 'updates' => [],
        'calls' => [['method' => 'remove', 'params' => [$ids[10]], 'path' => '']],
    ]]])->assertOk()->assertSee('10 ready');
    expect($dialog->get($first))->toHaveCount(2);
    $dialog->call('select', $ids[0])->assertSet("$first.title", 'Review terms')->assertSet("$first.gap", '4')
        ->assertSet("$first.notes", $steps[0]['notes']);
});

it('withholds dates until an invalid title is fixed without losing a four day wait', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])
        ->set("rows.$person->id.overrides.$this->first.gap", '4')->assertSee('2027-03-16T13:00:00')
        ->set("rows.$person->id.overrides.$this->second.title", '')->assertSee('1 needs review');
    expect($dialog->viewData('active')->dates)->toBeEmpty();
    $dialog->assertDontSeeHtml('<time ')->set("rows.$person->id.overrides.$this->second.title", 'Discuss renewal')
        ->assertSee('1 ready')->assertSee('2027-03-16T13:00:00');
});

it('requires a person for company outreach but not for internal work or manual opportunities', function (): void {
    $company = Company::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->for($company)->create();
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $person->id]);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [
        $company->id => 'company', $opportunity->id => 'opportunity',
    ])->assertSee('Choose a person')->assertSee('1 ready')
        ->call('recipient', $company->id, $person->id)->assertSee('2 ready');
    expect($dialog->viewData('previews')[$company->id]->recipient->is($person))->toBeTrue();
    $dialog->call('select', $opportunity->id)->assertSee($person->name)->call('recipient', $opportunity->id, '')->assertSee('2 ready');
    expect($dialog->viewData('previews')[$opportunity->id]->recipient)->toBeNull();

    $internal = resolve(SaveSequence::class)->execute($this->user, null, [
        'name' => 'Review', 'steps' => [['id' => $this->first, 'kind' => 'task', 'title' => 'Read proposal']],
    ], 0);
    $version = resolve(PublishSequence::class)->execute($this->user, $internal, 1);
    resolve(SetSequenceEnabled::class)->execute($this->user, $internal, 2, true);
    $dialog->call('chooseVersion', $version->id)->assertSee('2 ready');
    expect($dialog->viewData('previews')[$company->id]->recipient)->toBeNull();
});

it('never replaces a removed link, person or address with the next match', function (): void {
    $first = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['sales@northwind.test', 'alex@northwind.test']]]);
    $second = People::factory()->for($this->workspace)->create();
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['contact_id' => $first->id]);
    $task = Task::factory()->for($this->workspace)->create();
    $task->opportunities()->attach($opportunity);
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$task->id => 'task'])
        ->call('recipient', $task->id, $first->id)->set("rows.$task->id.address", 'alex@northwind.test')->assertSee('1 ready');
    expect($dialog->viewData('previews')[$task->id]->address)->toBe('alex@northwind.test');
    $first->update(['custom_attributes' => ['emails' => ['sales@northwind.test']]]);
    $dialog->call('$refresh')->assertSee('1 needs review')->assertSee('Choose an address again.');
    expect($dialog->viewData('previews')[$task->id]->address)->toBeNull();
    $opportunity->update(['contact_id' => $second->id]);
    $dialog->call('$refresh')->assertSee('1 needs review');
    expect($dialog->viewData('previews')[$task->id]->recipient)->toBeNull();
    $task->opportunities()->detach();
    $task->people()->attach($second);
    $dialog->call('$refresh')->assertSee('1 needs review');
    expect($dialog->viewData('previews')[$task->id]->target)->toBeNull();
});

it('leaves a person with several addresses open until someone picks one or picks none', function (string $choice, ?string $address): void {
    $create = fn (string ...$emails): People => People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => $emails]]);
    [$person, $single, $bare] = [$create('sales@northwind.test', 'alex@northwind.test'), $create('lee@northwind.test'), $create()];
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: array_fill_keys([$person->id, $single->id, $bare->id], 'people'))
        ->assertSee(['2 ready', '1 needs review', 'Choose an address', 'Enroll 2 of 3'])->call('start')
        ->assertSet("results.$single->id.disposition", 'started')->assertSet("results.$bare->id.disposition", 'started')
        ->assertSet("results.$person->id.disposition", 'review')->assertSet('selected', $person->id)->assertSee('1 needs review');
    expect(Enrollment::query()->pluck('address', 'target_id')->all())->toEqual([$single->id => 'lee@northwind.test', $bare->id => null]);

    $dialog->set("rows.$person->id.address", $choice)->assertSee('1 ready')->call('start')->assertSet("results.$person->id.disposition", 'started');

    expect(Enrollment::query()->where('target_id', $person->id)->sole()->address)->toBe($address);
    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people'])->assertSee(['1 skipped', 'Already included. This will not start a second run.']);
})->with([
    'one of them' => ['alex@northwind.test', 'alex@northwind.test'],
    'none on purpose' => ['', null],
]);

it('rejects changes to authority, unknown steps and invalid waits while keeping the publication intact', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people']);
    foreach ([['policy' => 'ask'], ['mode' => 'send'], ['assignee_id' => $this->user->id], ['gap' => -1], ['title' => '']] as $invalid) {
        $dialog->set("rows.$person->id.overrides", [$this->first => $invalid])->assertSee('1 needs review');
    }
    $dialog->set("rows.$person->id.overrides", ['missing' => ['gap' => 1]])->assertSee('1 needs review')
        ->set("rows.$person->id.overrides", [$this->first => ['title' => 'Ask Alex', 'gap' => 4]])->assertSee('1 ready');
    $preview = $dialog->viewData('previews')[$person->id];
    expect($preview->steps[0]->title)->toBe('Ask Alex')->and($preview->steps[0]->policy)->toBe('required')
        ->and($preview->dates[$this->first]->toDateString())->toBe('2027-03-16')
        ->and($this->version->refresh()->definition->steps[0]->title)->toBe('Check in');
});

it('keeps disabled and superseded versions out of start totals and respects local hours over autumn', function (): void {
    $this->travelTo('2027-11-05 21:00:00');
    $person = People::factory()->for($this->workspace)->create();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$person->id => 'people']);
    expect($dialog->viewData('previews')[$person->id]->dates[$this->first]->toIso8601String())->toBe('2027-11-08T14:00:00+00:00');
    resolve(SetSequenceEnabled::class)->execute($this->user, $this->sequence, 3, false);
    $dialog->call('$refresh')->assertDontSee('1 ready')->assertSee('1 needs review');
    $new = resolve(SaveSequence::class)->execute($this->user, $this->sequence, ['name' => 'Trial', 'days' => [2]], 4);
    $version = resolve(PublishSequence::class)->execute($this->user, $new, 5);
    resolve(SetSequenceEnabled::class)->execute($this->user, $new, 6, true);
    $dialog->call('$refresh')->assertDontSee('1 ready')->call('chooseVersion', $version->id)->assertSee('1 ready');
    expect($dialog->viewData('previews')[$person->id]->dates[$this->first]->toDateString())->toBe('2027-11-09');
});

it('checks workspace, owner, source, links and recipients and reauthorizes on update', function (): void {
    $other = User::factory()->withWorkspace()->create();
    $stranger = People::factory()->for($other->currentWorkspace)->create(['name' => 'Hidden person']);
    $note = Note::factory()->for($this->workspace)->create();
    $note->people()->attach($stranger);
    $person = People::factory()->for($this->workspace)->create();
    $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [
        $person->id => 'people', $note->id => 'note', $stranger->id => 'people',
    ])->assertDontSee('Hidden person')->assertSee('2 skipped')->assertSee('1 ready')
        ->set('search', 'Hidden person')->assertDontSee('Hidden person')
        ->call('recipient', $person->id, $stranger->id)->assertDontSee('1 ready')->assertDontSee('Hidden person')
        ->call('recipient', $person->id, $person->id)->set("rows.$person->id.ownerId", $other->id)->assertDontSee('1 ready');
    $this->user->update(['email_verified_at' => null]);
    $dialog->call('$refresh')->assertForbidden();
});

it('previews at most a page of records at a time', function (): void {
    $sources = array_fill_keys(array_map(static fn (): string => (string) Str::ulid(), range(1, 25)), 'people');
    $extra = People::factory()->for($this->workspace)->create();

    livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: $sources)
        ->call('add', 'people', $extra->id)->assertNotified('Preview up to 25 records at a time.')
        ->assertCount('sources', 25)->assertSet('selected', array_key_first($sources));
});

it('takes up to a thousand selected people from the list', function (): void {
    $rows = People::factory()->count(1001)->make(['workspace_id' => $this->workspace->id, 'creator_id' => $this->user->id])
        ->map(static fn (People $person): array => [...$person->only('name', 'workspace_id', 'creator_id'), 'id' => (string) Str::ulid(), 'creation_source' => 'web', 'created_at' => now(), 'updated_at' => now()]);
    People::query()->insert($rows->all());
    $ids = $rows->pluck('id')->all();

    livewire(ListPeople::class)->callTableBulkAction('previewSequence', $ids)
        ->assertNotified('Enroll up to 1,000 records at a time.')->assertNotDispatched('preview-sequence');
    livewire(ListPeople::class)->callTableBulkAction('previewSequence', array_slice($ids, 1))
        ->assertDispatched('preview-sequence', static fn (string $event, array $params): bool => count($params['sources']) === 1000);
});
