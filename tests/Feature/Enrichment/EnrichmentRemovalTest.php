<?php

declare(strict_types=1);

use App\Actions\People\UpdatePeople;
use App\Enums\MediaCollection;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\RemoveEnrichedData;
use Relaticle\Enrichment\Console\Commands\PruneEnrichmentsCommand;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Filament\EnrichAction;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Jobs\StoreEnrichedPhoto;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\Enrichment\ProtectEnrichedEdits;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

mutates(
    RemoveEnrichedData::class,
    PruneEnrichmentsCommand::class,
    EnrichAction::class,
    EnrichmentServiceProvider::class,
    EnrichmentUsage::class,
    ProtectEnrichedEdits::class,
    StoreEnrichedPhoto::class,
);

beforeEach(function (): void {
    Http::fake();
    Storage::fake('local');
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    $this->usage = DB::table('linkedin_usage')->where('workspace_id', $this->workspace->id);
    $this->blocks = DB::table('linkedin_suppressions')->where('workspace_id', $this->workspace->id);
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('undoes what enrichment wrote and keeps what a member retyped', function (string $retyped): void {
    $birch = birchEnrichedPerson($this->user, $this->workspace);
    $person = $birch['person'];
    $oak = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Oak Works']);
    resolve(UpdatePeople::class)->execute($this->user, $person->fresh(), match ($retyped) {
        'job_title' => ['custom_attributes' => ['job_title' => 'Advisor']],
        'name' => ['name' => 'Nora R.'],
        'company' => ['company_id' => $oak->id],
    });

    removeEnrichedOnPage($person)->assertNotified(__('enrichment::enrichment.remove.removed'));

    expect($person->fresh()->name)->toBe($retyped === 'name' ? 'Nora R.' : 'nora.reyes@birch.test')
        ->and($person->fresh()->company_id)->toBe($retyped === 'company' ? $oak->id : null)
        ->and(savedLinkedIn($person))->toBeEmpty()
        ->and(enrichedTitle($person))->toBe($retyped === 'job_title' ? 'Advisor' : null)
        ->and(Company::query()->whereKey($birch['company']->id)->exists())->toBeTrue();
})->with(['job_title', 'name', 'company']);

it('hides the remove action once a dismiss leaves nothing to remove', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['currentPosition' => [['position' => 'Founder']]]);
    enrichOnPage($person);
    enrichmentRow($person)->update(['profile' => null]);
    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Review)
        ->and(enrichmentRow($person)->candidates)->not->toBeEmpty();

    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertActionVisible(removeEnrichedAction())
        ->mountAction(enrichPerson())
        ->callMountedAction(['dismiss' => true])
        ->assertActionDoesNotExist(removeEnrichedAction());

    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Dismissed);
});

it('deletes the photo, the profile and any waiting match', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInPhotoMatch(Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']), [
        'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
    ]);
    enrichOnPage($person);
    $before = enrichmentRow($person);

    removeEnrichedOnPage($person);

    $row = enrichmentRow($person);
    expect($before->status)->toBe(EnrichmentStatus::Review)
        ->and($before->profile)->not->toBeNull()
        ->and(Media::query()->count())->toBe(0)
        ->and($person->fresh()->getFirstMedia(MediaCollection::Avatar->value))->toBeNull()
        ->and($row->status)->toBe(EnrichmentStatus::Restricted)
        ->and($row->profile)->toBeNull()
        ->and($row->candidates)->toBeNull()
        ->and($row->written)->toBeNull();
});

it('blocks the person by id, every address and the profile link, never the name', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    $person = People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Nora Reyes', 'custom_attributes' => ['emails' => ['nora@example.test', 'n.reyes@example.test']],
    ]);
    enrichOnPage($person);

    removeEnrichedOnPage($person);

    $digests = $this->blocks->pluck('digest');
    expect($digests)->toContain(
        linkedInDigest($person->id), linkedInDigest('nora@example.test'), linkedInDigest('n.reyes@example.test'), linkedInDigest('https://www.linkedin.com/in/nora'),
    )
        ->and($digests)->not->toContain(linkedInDigest('Nora Reyes'));

    $second = enrichablePerson($this->user, 'n.reyes@example.test', 'Ella Stone');
    livewire(ViewPeople::class, ['record' => $second->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));

    enrichmentOverApi($this->user);
    $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$person->id, $second->id]])->assertOk()
        ->assertJsonPath('data.0.status', 'restricted')
        ->assertJsonPath('data.0.error', 'restricted')
        ->assertJsonPath('data.1.error', 'not_eligible');

    expect(enrichmentCalls($http))->toHaveCount(2);
});

it('never runs a removed row again', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    enrichOnPage($person);
    Queue::fake([LookUpEnrichment::class]);
    enrichOnPage($person);
    $queued = enrichmentRow($person);

    removeEnrichedOnPage($person);

    livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.removed'));
    $this->artisan('enrichment:run')->assertSuccessful();
    enrichmentOverApi($this->user);
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$queued->id], 'again' => true])->assertOk()
        ->assertJsonPath('data.0.error', 'restricted');

    expect($queued->status)->toBe(EnrichmentStatus::Queued)
        ->and(Queue::pushed(LookUpEnrichment::class))->toHaveCount(1)
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Restricted)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('leaves nothing behind when removal runs during the photo download', function (): void {
    Queue::fake([StoreEnrichedPhoto::class]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => function () use ($person): PromiseInterface {
        removeEnrichedOnPage($person);

        return Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']);
    }]);
    resolveHostsTo(['93.184.216.34']);
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg',
    ]);
    enrichOnPage($person);

    app()->call([Queue::pushed(StoreEnrichedPhoto::class)->sole(), 'handle']);

    expect(photoRequests($http))->toHaveCount(1)
        ->and(Media::query()->count())->toBe(0)
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Restricted)
        ->and(enrichmentRow($person)->written)->toBeNull();
});

it('offers removal only to a member who may edit a record with enriched data', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionDoesNotExist(removeEnrichedAction());
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    enrichOnPage($person);
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionVisible(removeEnrichedAction());

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionDoesNotExist(removeEnrichedAction());

    $this->actingAs($this->user);
    removeEnrichedOnPage($person);
    livewire(ViewPeople::class, ['record' => $person->id])->assertActionDoesNotExist(removeEnrichedAction());
});

it('removes the photo and the row on a permanent delete and keeps the block', function (): void {
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg'])]);
    resolveHostsTo(['93.184.216.34']);
    $calls = $http->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg']);
    linkedInMatch($calls, 'ella', ['firstName' => 'Ella', 'lastName' => 'Stone']);
    $kept = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $removed = enrichablePerson($this->user, 'ella@example.test', 'Ella Stone');
    enrichOnPage($kept);
    enrichOnPage($removed);
    removeEnrichedOnPage($removed);
    $blocks = $this->blocks->count();
    $rows = Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $this->workspace->id);
    $kept->delete();
    $removed->delete();
    $softDeleted = [$rows->count(), Media::query()->count()];

    livewire(ListPeople::class)
        ->filterTable('trashed', false)
        ->selectTableRecords([$kept, $removed])
        ->callAction([['name' => 'forceDelete', 'context' => ['table' => true, 'bulk' => true]]]);

    expect($softDeleted)->toBe([2, 1])
        ->and($rows->count())->toBe(0)
        ->and(Media::query()->count())->toBe(0)
        ->and($blocks)->toBeGreaterThan(0)
        ->and($this->blocks->count())->toBe($blocks);
    livewire(ViewPeople::class, ['record' => enrichablePerson($this->user, 'ella@example.test', 'Ella Stone')->id])
        ->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
});

it('clears a stored profile 12 months after its lookup', function (): void {
    $this->travelTo('2026-12-10 10:00:00');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Founder at Birch Works',
    ]);
    enrichOnPage($person);

    $this->travelTo('2027-12-10 09:59:00');
    $this->artisan('enrichment:prune')->assertSuccessful();
    $kept = enrichmentRow($person)->profile;
    $this->travelTo('2027-12-10 10:01:00');
    $this->artisan('enrichment:prune')->assertSuccessful();

    expect($kept)->toMatchArray(['headline' => 'Founder at Birch Works'])
        ->and(enrichmentRow($person)->profile)->toBeNull()
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
});

it('expires a review left waiting for 30 days', function (): void {
    $this->travelTo('2026-12-01 10:00:00');
    $person = enrichablePerson($this->user, 'nora.reyes@birch.test', 'Nora Reyes');
    linkedInSearchCalls()->push(linkedInResults('https://www.linkedin.com/in/nora'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']), 200, ['X-Treg-Cost-Micro' => '4000']);
    enrichOnPage($person);

    $this->travelTo('2026-12-31 09:59:00');
    $this->artisan('enrichment:prune')->assertSuccessful();
    $waiting = enrichmentRow($person);
    $this->travelTo('2026-12-31 10:01:00');
    $this->artisan('enrichment:prune')->assertSuccessful();

    expect($waiting->status)->toBe(EnrichmentStatus::Review)
        ->and($waiting->candidates)->toHaveCount(1)
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Expired)
        ->and(enrichmentRow($person)->candidates)->toBeNull();
});

it('keeps the row while the record exists', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    enrichOnPage($person);
    $this->travel(3)->years();

    $this->artisan('enrichment:prune')->assertSuccessful();
    $this->artisan('enrichment:prune')->expectsOutput('Cleared 0 stored profile(s) and expired 0 review(s).')->assertSuccessful();

    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied)
        ->and(writtenTargets($person))->toBe(['linkedin']);
});

it('removes what a row kept after the provider restricted a run again', function (): void {
    $person = enrichablePerson($this->user, 'nora.reyes@example.test', 'nora.reyes@example.test');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Founder at Birch Works',
    ])->pushStatus(451);
    enrichOnPage($person);
    enrichOnPage($person);
    $restricted = enrichmentRow($person);

    livewire(ViewPeople::class, ['record' => $person->id])->assertActionVisible(removeEnrichedAction());
    removeEnrichedOnPage($person);

    $row = enrichmentRow($person);
    expect($restricted->status)->toBe(EnrichmentStatus::Restricted)
        ->and(array_column($restricted->written, 'target'))->toBe(['linkedin', 'name'])
        ->and($restricted->profile)->not->toBeNull()
        ->and($row->written)->toBeNull()
        ->and($row->profile)->toBeNull()
        ->and($row->candidates)->toBeNull()
        ->and($person->fresh()->name)->toBe('nora.reyes@example.test')
        ->and(savedLinkedIn($person))->toBeEmpty();
});

it('keeps removed fields removed when an edit form opened before the removal is saved unchanged', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $person = birchEnrichedPerson($this->user, $this->workspace)['person'];
    $form = livewire(ViewPeople::class, ['record' => $person->id])
        ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'));

    removeEnrichedOnPage($person);
    $form->callMountedAction()->assertHasNoFormErrors();

    expect($person->fresh()->name)->toBe('nora.reyes@birch.test')
        ->and($person->fresh()->company_id)->toBeNull()
        ->and(enrichedTitle($person))->toBeNull()
        ->and(savedLinkedIn($person))->toBeEmpty();
});

it('blocks the profile link of a waiting address match', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Ella', 'lastName' => 'Stone']);
    $person = enrichablePerson($this->user, 'sam@example.test');
    enrichOnPage($person);
    $waiting = enrichmentRow($person);

    removeEnrichedOnPage($person);

    $second = People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Ella Stone', 'custom_attributes' => ['linkedin' => ['https://www.linkedin.com/in/nora']],
    ]);
    livewire(ViewPeople::class, ['record' => $second->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    enrichmentOverApi($this->user);
    $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$second->id]])->assertOk()
        ->assertJsonPath('data.0.error', 'not_eligible');

    expect($waiting->status)->toBe(EnrichmentStatus::Review)
        ->and($waiting->written)->toBeNull()
        ->and($this->blocks->pluck('digest'))->toContain(linkedInDigest('https://www.linkedin.com/in/nora'))
        ->and(enrichmentCalls($http))->toHaveCount(2);
});

it('offers removal while enrichment is not configured', function (): void {
    $person = enrichablePerson($this->user, 'nora.reyes@example.test', 'nora.reyes@example.test');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    enrichOnPage($person);
    config(['enrichment.live' => false]);

    livewire(ViewPeople::class, ['record' => $person->id])
        ->assertActionDoesNotExist(enrichPerson())
        ->assertActionVisible(removeEnrichedAction());
    removeEnrichedOnPage($person)->assertNotified(__('enrichment::enrichment.remove.removed'));

    expect($person->fresh()->name)->toBe('nora.reyes@example.test')
        ->and(savedLinkedIn($person))->toBeEmpty()
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Restricted);
});

it('keeps removed fields removed when a stale edit form is saved while enrichment is off', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $person = birchEnrichedPerson($this->user, $this->workspace)['person'];
    config(['enrichment.live' => false, 'enrichment.allowance' => 0]);
    $form = livewire(ViewPeople::class, ['record' => $person->id])
        ->mountAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'));

    removeEnrichedOnPage($person);
    $form->callMountedAction()->assertHasNoFormErrors();

    expect($person->fresh()->name)->toBe('nora.reyes@birch.test')
        ->and($person->fresh()->company_id)->toBeNull()
        ->and(enrichedTitle($person))->toBeNull()
        ->and(savedLinkedIn($person))->toBeEmpty();
});

it('returns a reserved match when the person is deleted permanently', function (): void {
    Queue::fake([LookUpEnrichment::class]);
    linkedinGateway();
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    enrichOnPage($person);
    $queued = enrichmentRow($person);
    $reserved = $this->usage->value('attempts');
    $person->delete();

    livewire(ListPeople::class)
        ->filterTable('trashed', false)
        ->selectTableRecords([$person])
        ->callAction([['name' => 'forceDelete', 'context' => ['table' => true, 'bulk' => true]]]);

    expect($queued->status)->toBe(EnrichmentStatus::Queued)
        ->and($queued->reserved_month)->not->toBeNull()
        ->and($reserved)->toBe(1)
        ->and($this->usage->value('attempts'))->toBe(0)
        ->and(Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->whereKey($queued->id)->exists())->toBeFalse();
});

/** @return array{person: People, company: Company} */
function birchEnrichedPerson(User $user, Workspace $workspace): array
{
    Feature::deactivate(EmailIntegration::class);
    $birch = Company::factory()->recycle([$user, $workspace])->create([
        'name' => 'Birch Group', 'custom_attributes' => ['domains' => ['birch.test']],
    ]);
    $person = enrichablePerson($user, 'nora.reyes@birch.test', 'nora.reyes@birch.test');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
    ], ['org_domain' => 'birch.test']);
    enrichOnPage($person);
    expect(writtenTargets($person))->toBe(['linkedin', 'job_title', 'name', 'company'])
        ->and($person->fresh()->company_id)->toBe($birch->id);

    return ['person' => $person, 'company' => $birch];
}
