<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\RequestEnrichment;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Filament\EnrichPersonAction;
use Relaticle\Enrichment\LinkedInPilot;
use Relaticle\Enrichment\LinkedInReview;

mutates(EnrichPersonAction::class, HandleEnrichment::class, LinkedInPilot::class);

beforeEach(function (): void {
    Http::fake();
    config(['cache.stores.redis' => ['driver' => 'array']]);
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
    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Nora Reyes',
        'custom_attributes' => ['emails' => ['nora@example.test'], 'job_title' => 'Director'],
    ]);
    $this->usage = DB::table('linkedin_usage')->where('workspace_id', $this->workspace->id);
});

afterEach(function (): void {
    Http::assertNothingSent();
});

function enrichPerson(bool $embedded = false): TestAction
{
    return TestAction::make('enrich')->schemaComponent($embedded ? 'previewActions' : 'quickActions', schema: $embedded ? 'content' : 'infolist');
}

function linkedInEmailMiss(ResponseSequence $calls): ResponseSequence
{
    return $calls->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '0']);
}

function linkedInSearchCalls(): ResponseSequence
{
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInEmailMiss($calls);

    return linkedInEmailMiss($calls);
}

it('only saves the selected profile after review and keeps other attributes', function (): void {
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => [[
        'url' => 'https://linkedin.com/in/NORA/?trk=email', 'name' => 'Nora Reyes',
        'current_job' => ['title' => 'Founder', 'is_current' => true],
    ]]]], 200, ['X-Treg-Cost-Micro' => '19800']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])
        ->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test');
    expect($this->usage->value('attempts'))->toBeNull();
    $page->callMountedAction()->assertMountedActionModalSeeHtml('https://www.linkedin.com/in/nora')->assertMountedActionModalSee('Founder')
        ->assertMountedActionModalDontSee('enrichment::');
    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->refresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBeEmpty();
    $page->fillForm(['candidate' => '0'])->callMountedAction()->assertHasNoActionErrors();
    $title = $this->person->customAttributes()->where('code', 'job_title')->firstOrFail();
    expect($this->person->refresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBe(['https://www.linkedin.com/in/nora'])
        ->and($this->person->getCustomAttributeValue($title))->toBe('Director')
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('expires an abandoned review without leaving candidate details in the database cache', function (): void {
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => [[
        'url' => 'https://linkedin.com/in/abandoned-profile',
    ]]]], 200, ['X-Treg-Cost-Micro' => '19800']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSeeHtml('https://www.linkedin.com/in/abandoned-profile');

    $this->travel(10)->minutes();

    expect(DB::table('cache')->where('value', 'like', '%abandoned-profile%')->exists())->toBeFalse();
    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.expired'));
});

it('never embeds portraits or loads photos from a search result', function (): void {
    $profile = 'https://www.linkedin.com/in/nora';
    linkedInSearchCalls()
        ->push(['status' => 200, 'elements' => [['linkedinUrl' => $profile]]], 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(['status' => 200, 'element' => [
            'linkedinUrl' => $profile, 'firstName' => 'Nora', 'lastName' => 'R.', 'photo' => 'https://photos.example.test/other.jpg',
        ]], 200, ['X-Treg-Cost-Micro' => '6400']);

    $html = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->getMountedActionModalHtml();

    expect($html)->toContain($profile, 'Nora R.')->not->toContain('photos.example.test', 'data:image/', '<img');
});

it('previews a mailbox-created person on both surfaces without a signup or approval', function (bool $embedded): void {
    $this->person->update(['creation_source' => CreationSource::MAILBOX]);
    livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => $embedded])
        ->assertSeeHtml("mountAction('enrich'")
        ->assertActionVisible(enrichPerson($embedded))
        ->mountAction(enrichPerson($embedded))
        ->assertMountedActionModalSee('nora@example.test')
        ->assertMountedActionModalSee('Nora Reyes');
    expect($this->usage->value('attempts'))->toBeNull();
})->with([false, true]);

it('leaves the person preview without an actions row while enrichment is not configured', function (): void {
    config(['enrichment.live' => false]);

    livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => true])
        ->assertSchemaComponentDoesNotExist('previewActions', 'content');
});

it('skips a shared address but honors an opt-out on any address', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['sales@example.test', 'invoices@example.test', 'helpdesk@example.test', 'Nora@example.test', 'other@example.test']]]);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    $open()->assertMountedActionModalSee('nora@example.test')->assertMountedActionModalDontSee('other@example.test');
    DB::table('linkedin_suppressions')->insert(['workspace_id' => $this->workspace->id, 'digest' => linkedInDigest('other@example.test')]);
    $open()->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    expect($this->usage->value('attempts'))->toBeNull();
});

it('still finds a profile by email when the employer link is unusable', function (): void {
    $url = 'https://www.linkedin.com/company/acme_inc';
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['linkedin' => [$url]],
    ]);
    $this->person->company()->associate($company)->save();
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => [[
        'url' => 'https://linkedin.com/in/nora',
    ]]]], 200, ['X-Treg-Cost-Micro' => '19800']);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalDontSee($url)->callMountedAction()->assertMountedActionModalSeeHtml('https://www.linkedin.com/in/nora');
});

it('restricts a rejected name search without blocking coworkers', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/birch']],
    ]);
    $this->person->company()->associate($company)->save();
    $coworker = People::factory()->recycle([$this->user, $this->workspace])->create([
        'company_id' => $company->id, 'name' => 'Sam Thomas', 'custom_attributes' => ['emails' => ['sam@example.test']],
    ]);
    linkedInSearchCalls()->pushStatus(451);
    $open = fn (People $person): Testable => livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson());
    $open($this->person)->callMountedAction()->assertNotified(__('enrichment::enrichment.restricted'));
    $open($this->person)->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    $open($coworker)->assertMountedActionModalSee('sam@example.test');
});

it('hides the action outside the configured pilot and for a populated link', function (): void {
    $view = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id]);
    config(['enrichment.allowance' => 0]);
    $view()->assertActionDoesNotExist(enrichPerson());

    config(['enrichment.allowance' => 500, 'enrichment.live' => false]);
    $view()->assertActionDoesNotExist(enrichPerson());
    config(['enrichment.live' => true]);
    $this->person->update(['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/in/manual']]]);
    $view()->assertActionDoesNotExist(enrichPerson());
});

it('offers access only with an explicit opt-in and complete provider settings', function (): void {
    $offered = fn (): bool => $this->user->can('offer-enrichment', $this->workspace->id);

    $this->app['env'] = 'local';
    expect($offered())->toBeFalse();

    $this->app['env'] = 'production';
    expect($offered())->toBeTrue();

    foreach (['live', 'treg.token', 'treg.org', 'treg.daily_micro'] as $setting) {
        $value = config("enrichment.{$setting}");
        config(["enrichment.{$setting}" => null]);
        expect($offered())->toBeFalse();
        config(["enrichment.{$setting}" => $value]);
    }

    config(['enrichment.allowance' => 0]);
    expect($offered())->toBeFalse();
});

it('keeps the review key a deploy can still read', function (): void {
    resolve(RequestEnrichment::class)->execute($this->user, $this->person);

    expect(Cache::store('redis')->has(
        "enrichment:{$this->workspace->id}:{$this->user->id}:panel:people.linkedin:person:{$this->person->id}"
    ))->toBeTrue();
});

it('refuses a lookup once the month\'s attempts reach a lowered allowance', function (): void {
    $this->usage->insert([
        'workspace_id' => $this->workspace->id,
        'month' => today('UTC')->startOfMonth()->toDateString(),
        'spend_day' => today('UTC')->toDateString(),
        'attempts' => 3,
    ]);
    config(['enrichment.allowance' => 3]);

    expect(fn () => resolve(RequestEnrichment::class)->execute($this->user, $this->person))
        ->toThrow(DomainException::class, 'limit');

    config(['enrichment.allowance' => 4]);

    expect(resolve(RequestEnrichment::class)->execute($this->user, $this->person)->status)->toBe('pending');
});

it('refuses the run when another lookup takes the last attempt after the review opens', function (): void {
    config(['enrichment.allowance' => 3]);
    $this->usage->insert([
        'workspace_id' => $this->workspace->id,
        'month' => today('UTC')->startOfMonth()->toDateString(),
        'spend_day' => today('UTC')->toDateString(),
        'attempts' => 2,
    ]);
    linkedinGateway();
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    $this->usage->update(['attempts' => 3]);

    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.limit'));
    expect($this->usage->value('attempts'))->toBe(3);
});

it('keeps the lookup away from viewers', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(ViewPeople::class, ['record' => $this->person->id])->assertActionDoesNotExist(enrichPerson());
});

it('rechecks the editor’s current membership before starting a lookup', function (): void {
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    $this->actingAs($editor);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test');
    $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);
    $page->callMountedAction();

    expect($this->usage->value('attempts'))->toBeNull();
});

it('ranks both searches by employer and name, keeps tied results in order and saves an alternative', function (): void {
    $companyUrl = 'https://www.linkedin.com/company/birch';
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['linkedin' => [$companyUrl]],
    ]);
    $this->person->company()->associate($company)->save();
    $base = 'https://www.linkedin.com/in/';
    $calls = linkedInSearchCalls();
    foreach ([['first', 'second', 'last', 'ignored'], ['filtered']] as $slugs) {
        $calls->push(['status' => 200, 'elements' => array_map(fn (string $slug): array => ['linkedinUrl' => $base.$slug], $slugs)], 200, ['X-Treg-Cost-Micro' => '4000']);
    }
    foreach (['filtered' => 'Nora', 'first' => 'Nora', 'second' => 'Nóra', 'last' => 'Ella'] as $slug => $name) {
        $calls->push(['status' => 200, 'element' => [
            'linkedinUrl' => $base.$slug, 'firstName' => $name, 'lastName' => 'Reyes',
            'experience' => $slug === 'second' ? [['companyLinkedinUrl' => $companyUrl, 'companyName' => 'Birch Works', 'endDate' => ['year' => 2024]]] : [],
        ]], 200, ['X-Treg-Cost-Micro' => '6400']);
    }

    $page = livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => true])
        ->mountAction(enrichPerson(true))->assertMountedActionModalSee($companyUrl)
        ->callMountedAction()->assertMountedActionModalSee('Previously worked at Birch Works.');
    $html = $page->getMountedActionModalHtml();
    expect($html)->toContain($base.'filtered', $base.'first', $base.'second')->not->toContain($base.'last');
    expect(strpos($html, $base.'second'))->toBeLessThan(strpos($html, $base.'filtered'));
    expect(strpos($html, $base.'filtered'))->toBeLessThan(strpos($html, $base.'first'));
    $page->callMountedAction()->assertHasActionErrors(['candidate'])
        ->fillForm(['candidate' => '2'])->callMountedAction()->assertNotified(__('enrichment::enrichment.saved'));
    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBe([$base.'first'])
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('stops on a miss, failure or restriction and counts only the dispatched attempt', function (string $response, string $status): void {
    if ($response === 'empty') {
        linkedInSearchCalls()->push(['status' => 200, 'elements' => []], 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty']);
    } else {
        $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
        match ($response) {
            'timeout' => $calls->pushFailedConnection(),
            'restricted' => $calls->pushStatus(451),
            default => $calls->push(['data' => ['data' => [['url' => $response]]]], 200, ['X-Treg-Cost-Micro' => '19800']),
        };
    }
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.'.$status));
    expect($this->usage->value('attempts'))->toBe(1);
})->with([
    'explicit misses' => ['empty', 'empty'],
    'provider error' => ['timeout', 'failed'],
    'malformed profile' => ['https://www.linkedin.com/in/%2f', 'failed'],
    'wrong host' => ['https://linkedin.com.example.test/in/nora', 'failed'],
    'opted out' => ['restricted', 'restricted'],
]);

it('never sends an email placeholder as a name after both email misses', function (): void {
    $this->person->update(['name' => 'Nora Reyes <nora@example.test>']);
    linkedInSearchCalls();
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalDontSee('Nora Reyes')
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.empty'));
});

it('blocks the same opted-out address on a different record without charging again', function (): void {
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->pushStatus(451);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.restricted'));

    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['emails' => ['nora@example.test']],
    ]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    expect($this->usage->value('attempts'))->toBe(1);
});

it('blocks an opted-out candidate without blocking the person', function (): void {
    $profile = 'https://www.linkedin.com/in/nora';
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    linkedInSearchCalls()
        ->push(['status' => 200, 'elements' => [['linkedinUrl' => $profile]]], 200, ['X-Treg-Cost-Micro' => '4000'])
        ->pushStatus(451)
        ->push(['data' => ['data' => [['url' => 'https://linkedin.com/in/NORA?ref=email']]]], 200, ['X-Treg-Cost-Micro' => '19800'])
        ->push(['data' => ['data' => [['url' => $profile.'-reyes']]]], 200, ['X-Treg-Cost-Micro' => '19800']);
    $open()->callMountedAction()->assertNotified(__('enrichment::enrichment.restricted'));
    $open()->callMountedAction()->assertNotified(__('enrichment::enrichment.restricted'));
    $open()->callMountedAction()->assertMountedActionModalSeeHtml($profile.'-reyes');
});

it('blocks a shared inbox', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['sales@example.test']]]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    expect($this->usage->value('attempts'))->toBeNull();
});

it('does not save a stale review or spend another lookup', function (string $change): void {
    linkedInEmailMiss(linkedinGateway()->fakeSequence('https://treg.to/call/*'))
        ->push(['data' => ['data' => [['url' => 'https://linkedin.com/in/nora', 'name' => 'Ella Reyes']]]], 200, ['X-Treg-Cost-Micro' => '39600']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.evidence.name_conflict'))
        ->fillForm(['candidate' => '0']);
    $manual = ['https://www.linkedin.com/in/manual'];
    match ($change) {
        'expired' => $this->travel(11)->minutes(),
        'revoked' => DB::table('linkedin_suppressions')->insert(['workspace_id' => $this->workspace->id, 'digest' => linkedInDigest('nora@example.test')]),
        'edited' => $this->person->update(['name' => 'Other Name']),
        'filled' => $this->person->update(['custom_attributes' => ['linkedin' => $manual]]),
        'superseded' => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson()),
    };
    $page->callMountedAction();
    if ($change !== 'filled') {
        $status = in_array($change, ['revoked', 'edited'], true) ? 'changed' : 'expired';
        $page->assertNotified(__('enrichment::enrichment.'.$status));
    }

    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link) ?? [])->toBe($change === 'filled' ? $manual : [])
        ->and($this->usage->value('attempts'))->toBe(1);
})->with(['expired', 'revoked', 'edited', 'filled', 'superseded']);

it('rejects a competing start, permits immediate retries and resets the allowance at UTC midnight', function (): void {
    $this->travelTo('2026-12-31 23:59:00 UTC');
    $this->usage->insert([
        'workspace_id' => $this->workspace->id, 'month' => '2026-12-01',
        'attempts' => 498, 'spend_day' => '2026-12-31',
    ]);
    linkedinGateway()->fake(['https://treg.to/call/*' => Http::response(['data' => ['data' => [['url' => 'https://linkedin.com/in/nora']]]], 200, ['X-Treg-Cost-Micro' => '19800'])]);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    LinkedInReview::lock($this->person)->get(fn (): Testable => $open()->assertMountedActionModalSee(__('enrichment::enrichment.busy')));
    expect($this->usage->value('attempts'))->toBe(498);
    foreach ([499, 500] as $used) {
        $page = $open()->callMountedAction();
        $id = $page->get('mountedActions.0.data.run');
        $page->callMountedAction(['dismiss' => true]);
        expect(LinkedInReview::get($this->user, $this->person, $id))->toBeNull()
            ->and($this->usage->value('attempts'))->toBe($used);
    }
    $open()->assertMountedActionModalSee(__('enrichment::enrichment.limit'));
    $this->travel(1)->minute();
    $open()->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect($this->usage->where('month', '2027-01-01')->value('attempts'))->toBe(1);
});

function linkedinGateway(array $settings = []): Factory
{
    $http = resolve('enrichment.http');
    expect($http->preventingStrayRequests())->toBeTrue();
    $http->fake(['https://treg.to/orgs/42/settings' => Http::response([
        'archive' => false, 'archive_opt_out_at' => '2026-12-01T00:00:00Z',
        'platform_overflow' => false, 'own_key_fallback' => false,
        'daily_cap_set_by_team' => 100000, 'daily_cap_micro' => 100000,
        ...$settings,
    ])]);

    return $http;
}

function linkedInDigest(string $value): string
{
    $key = hash_hkdf('sha256', Crypt::getKey(), 32, 'relaticle.linkedin.identity.v1');

    return hash_hmac('sha256', $value, $key);
}

function seedPreviousLinkedInApproval(People $person): void
{
    DB::table('linkedin_approvals')->insert([
        'workspace_id' => $person->workspace_id, 'person_id' => $person->id,
        'participant' => 'volunteer-1', 'evidence' => 'submission-1',
        'approved_at' => now()->subDay(), 'expires_at' => now()->addDay(),
        'email' => linkedInDigest('nora@example.test'),
        'name' => linkedInDigest('Nora Reyes'),
    ]);
}

it('honors prior opt-outs after application key rotation', function (): void {
    $http = linkedinGateway();
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    $digest = linkedInDigest('nora@example.test');

    config([
        'app.previous_keys' => [str_repeat('b', 32), 'base64:'.base64_encode(Crypt::getKey())],
        'app.key' => 'base64:'.base64_encode(str_repeat('c', 32)),
    ]);
    $this->app->forgetInstance('encrypter');
    Crypt::clearResolvedInstance();

    expect(linkedInDigest('nora@example.test'))->not->toBe($digest);
    $open()->assertMountedActionModalSee('nora@example.test')->assertMountedActionModalSee('Nora Reyes');
    DB::table('linkedin_suppressions')->insert(['workspace_id' => $this->workspace->id, 'digest' => $digest]);
    $open()->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    $http->assertNothingSent();
});

it('confirms the disclosure and maps a native Lite hit without HTTP telemetry or a second request', function (): void {
    Event::fake([RequestSending::class]);
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => [[
        'name' => 'Nora Reyes', 'url' => 'https://linkedin.com/in/NORA/?ref=lookup',
        'current_job' => ['company_name' => 'Birch Works', 'title' => 'Designer', 'is_current' => true],
        'photo' => 'https://photos.example.test/private.jpg',
    ]]]], 200, ['X-Treg-Cost-Micro' => '19800']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test')->assertMountedActionModalSee(__('enrichment::enrichment.live', ['limit' => 500]));
    $http->assertNothingSent();
    $page->callMountedAction()->assertMountedActionModalSee('Designer')->assertMountedActionModalSee('Birch Works')
        ->assertMountedActionModalSee(__('enrichment::enrichment.review'))->assertMountedActionModalDontSeeHtml('photos.example.test');
    $http->assertSentCount(2);
    $http->assertSentInOrder([
        fn (Request $r): bool => $r->url() === 'https://treg.to/orgs/42/settings' && $r->method() === 'GET' && $r->body() === '',
        fn (Request $r): bool => $r->url() === 'https://treg.to/call/descovo.people.identity.resolve' && $r->method() === 'POST'
            && $r->isJson() && $r->data() === ['email' => 'nora@example.test', 'mode' => 'lite']
            && $r->hasHeader('X-Treg-Route-Max-Cost', '0.0198') && $r->hasHeader('X-Treg-Token', 'offline-only'),
    ]);
    Event::assertNotDispatched(RequestSending::class);
    $page->fillForm(['candidate' => '0'])->callMountedAction()->assertNotified(__('enrichment::enrichment.saved'));
    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBe(['https://www.linkedin.com/in/nora']);
});

it('only widens a provider lookup on explicit misses and ranks history in the preview', function (): void {
    $http = linkedinGateway();
    $company = 'https://www.linkedin.com/company/birch';
    $this->person->company()->associate(Company::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['linkedin' => [$company]],
    ]))->save();
    $base = 'https://www.linkedin.com/in/';
    $empty = ['X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty'];
    $search = ['X-Treg-Cost-Micro' => '4000'];
    $http->fakeSequence('https://treg.to/call/*')
        ->push(['data' => ['data' => []]], 200, $empty)->push(['data' => ['data' => []]], 200, $empty)
        ->push(['status' => 200, 'elements' => [['hidden' => true, 'linkedinUrl' => null], ['linkedinUrl' => $base.'nora']]], 200, $search)
        ->push(['status' => 200, 'elements' => [['linkedinUrl' => $base.'gone']]], 200, $search)
        ->push(['status' => 404, 'element' => null, 'error' => 'Profile not found'], 200, $search)
        ->push(['status' => 200, 'element' => [
            'linkedinUrl' => $base.'nora', 'firstName' => 'Nora', 'lastName' => 'Reyes',
            'currentPosition' => [['position' => 'Designer', 'companyName' => 'Current Ltd']],
            'experience' => [['companyName' => 'Birch Works', 'companyLinkedinUrl' => $company, 'endDate' => ['year' => 2024]]],
        ]], 200, ['X-Treg-Cost-Micro' => '6400']);

    livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => true])->mountAction(enrichPerson(true))
        ->callMountedAction()->assertMountedActionModalSee('Previously worked at Birch Works.')
        ->assertMountedActionModalSee('Current Ltd')->assertMountedActionModalSeeHtml($base.'nora');
    $calls = $http->recorded()->pluck(0)->skip(1)->values();
    expect($calls)->toHaveCount(6)
        ->and($calls[1]->data())->toBe(['email' => 'nora@example.test', 'mode' => 'standard'])
        ->and($calls[1]->header('X-Treg-Route-Max-Cost'))->toBe(['0.0396']);
    foreach ([['search' => 'Nora Reyes', 'page' => '1'], ['search' => 'Nora Reyes', 'page' => '1', 'currentCompany' => $company], ['url' => $base.'gone'], ['url' => $base.'nora']] as $i => $query) {
        $request = $calls[$i + 2];
        parse_str(parse_url($request->url(), PHP_URL_QUERY), $params);
        expect($request->method())->toBe('GET')->and($request->body())->toBe('')->and($params)->toBe($query)
            ->and(strtok($request->url(), '?'))->toBe('https://treg.to/call/harvestapi.linkedin.'.($i < 2 ? 'profile.search' : 'user.profile'))
            ->and($request->header('X-Treg-Route-Max-Cost'))->toBe([$i < 2 ? '0.004' : '0.0064']);
    }
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(1)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(18400);
});

it('sends no inputs and spends no quota if gateway controls are not confirmed', function (array $settings): void {
    $http = linkedinGateway($settings);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.failed'));
    $http->assertSentCount(1);
    $http->assertSent(fn (Request $r): bool => $r->url() === 'https://treg.to/orgs/42/settings');
    expect(DB::table('linkedin_usage')->count())->toBe(0);
})->with([
    [['archive' => true]], [['archive_opt_out_at' => null]], [['platform_overflow' => true]], [['own_key_fallback' => null]],
    [['archive_opt_out_at' => 'not a date']], [['archive_opt_out_at' => '2099-02-01T00:00:00Z']],
    [['daily_cap_set_by_team' => null]], [['daily_cap_micro' => 0]], [['daily_cap_micro' => 100001]],
]);

it('stops on ambiguous email responses without widening the search or losing the reservation', function (string $failure): void {
    $http = linkedinGateway();
    $empty = ['data' => ['data' => []]];
    $headers = ['X-Treg-Cost-Micro' => '19800', 'X-Treg-Result-State' => 'empty'];
    $http->fake(['https://treg.to/call/*' => match ($failure) {
        'upstream' => Http::response($empty, 200, $headers + ['X-Treg-Upstream-Failed' => 'true']),
        'ambiguous' => Http::response($empty, 200, ['X-Treg-Cost-Micro' => '19800']),
        'contradiction' => Http::response(['data' => ['data' => [['url' => 'https://linkedin.com/in/nora']]]], 200, $headers),
        'nested error' => Http::response(['data' => ['data' => [], 'error' => 'private']], 200, $headers),
        'failed status' => Http::response(['success' => false, ...$empty], 200, $headers),
        'unpriced' => Http::response($empty, 200, ['X-Treg-Result-State' => 'empty']),
        'timeout' => Http::failedConnection('nora@example.test'),
        'throttled' => Http::response($empty, 429, $headers),
    }]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.failed'));
    $http->assertSentCount(2);
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(1)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(19800);
})->with(['upstream', 'ambiguous', 'contradiction', 'nested error', 'failed status', 'unpriced', 'timeout', 'throttled']);

it('stops before Standard when the remaining daily budget cannot cover it', function (): void {
    $http = linkedinGateway(['daily_cap_set_by_team' => 39599, 'daily_cap_micro' => 39599]);
    $http->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '0']);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.budget'));
    $http->assertSentCount(2);
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(1);
});

it('does not dispatch or charge when approval expires while waiting for the quota lock', function (): void {
    $http = linkedinGateway();
    seedPreviousLinkedInApproval($this->person);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    DB::listen(function (QueryExecuted $query): void {
        if (str_contains($query->sql, 'linkedin_usage') && str_contains($query->sql, 'for update')) {
            DB::table('linkedin_approvals')->update(['expires_at' => now()]);
        }
    });
    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.changed'));
    $http->assertSentCount(1);
    expect(DB::table('linkedin_usage')->count())->toBe(0);
});

it('honors a withdrawal during a provider lookup and on duplicate records', function (): void {
    $http = linkedinGateway();
    seedPreviousLinkedInApproval($this->person);
    $http->fake(['https://treg.to/call/*' => function (): mixed {
        DB::table('linkedin_approvals')->update(['withdrawn_at' => now()]);

        return Http::response(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '0']);
    }]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.changed'));
    $other = People::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['emails' => ['nora@example.test']],
    ]);
    livewire(ViewPeople::class, ['record' => $other->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    $http->assertSentCount(2);
});

it('persists a gateway opt-out even without a charge header', function (int $status, array $body): void {
    $http = linkedinGateway();
    Crypt::previousKeys([str_repeat('b', 32)]);
    $http->fakeSequence('https://treg.to/call/*')->push($body, $status);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    $open()->callMountedAction()->assertNotified(__('enrichment::enrichment.restricted'));
    $open()->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    expect(DB::table('linkedin_suppressions')->sole()->digest)->toBe(linkedInDigest('nora@example.test'));
    $http->assertSentCount(2);
})->with([[451, ['error' => 'opted_out']], [200, ['status' => 451]], [200, ['data' => ['status' => 451]]]]);

it('rejects a selection when the permission changes before saving', function (string $change): void {
    $http = linkedinGateway();
    seedPreviousLinkedInApproval($this->person);
    $url = 'https://www.linkedin.com/in/nora';
    $http->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => [['url' => $url]]]], 200, ['X-Treg-Cost-Micro' => '19800']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSeeHtml($url)->fillForm(['candidate' => '0']);
    match ($change) {
        'expired' => DB::table('linkedin_approvals')->update(['expires_at' => now()]),
        'withdrawn' => DB::table('linkedin_approvals')->update(['withdrawn_at' => now()]),
        'email' => $this->person->update(['custom_attributes' => ['emails' => ['other@example.test']]]),
        'suppressed' => DB::table('linkedin_suppressions')->insert([
            'workspace_id' => $this->workspace->id, 'digest' => linkedInDigest($url),
        ]),
    };
    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.changed'));
    $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
    expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link))->toBeEmpty();
    $http->assertSentCount(2);
})->with(['expired', 'withdrawn', 'email', 'suppressed']);

it('stops before another provider receives data after the editor loses access', function (): void {
    $http = linkedinGateway();
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    $this->actingAs($editor);
    $http->fake(['https://treg.to/call/*' => function () use ($editor): mixed {
        $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);

        return Http::response(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '0']);
    }]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.changed'));
    $http->assertSentCount(2);
});

it('accounts for excess charges and resets spending without resetting attempts the next UTC day', function (): void {
    $this->travelTo('2026-12-16 23:59:00 UTC');
    $http = linkedinGateway(['daily_cap_set_by_team' => 20000, 'daily_cap_micro' => 20000]);
    $hit = ['data' => ['data' => [['url' => 'https://linkedin.com/in/nora']]]];
    $http->fakeSequence('https://treg.to/call/*')->push($hit, 200, ['X-Treg-Cost-Micro' => '20400'])
        ->push($hit, 200, ['X-Treg-Cost-Micro' => '19800']);
    $run = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())->callMountedAction();
    $run()->assertNotified(__('enrichment::enrichment.budget'));
    $run()->assertNotified(__('enrichment::enrichment.budget'));
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(20400);
    $this->travel(1)->minute();
    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(2)
        ->and(DB::table('enrichment_spend')->orderBy('day')->pluck('spent_micro', 'day')->all())->toBe(['2026-12-16' => 20400, '2026-12-17' => 19800]);
    $http->assertSentCount(5);
});

it('sends an idempotency key and adds nothing to the daily spend on a replay', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway();
    $hit = ['data' => ['data' => [['url' => 'https://linkedin.com/in/nora']]]];
    linkedInEmailMiss($http->fakeSequence('https://treg.to/call/*'))
        ->push($hit, 200, ['X-Treg-Cost-Micro' => '39600'])
        ->push($hit, 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true']);
    $run = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())->callMountedAction();

    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(39600);
    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    $keys = $http->recorded()->pluck(0)->filter(fn (Request $r): bool => str_contains($r->url(), '/call/'))
        ->map(fn (Request $r): string => implode(',', $r->header('Idempotency-Key')))->values();
    expect($keys)->toHaveCount(3)->each->toMatch('/^[a-f0-9]{64}$/')
        ->and($keys->unique())->toHaveCount(3)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(39600);
});

it('stops on a rate limit without spending', function (): void {
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(['error' => 'rate_limited', 'retry_after_s' => 30], 429);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.failed'));

    $http->assertSentCount(2);
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(0);
});

it('counts the daily cap once for the install', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway();
    $base = 'https://www.linkedin.com/in/';
    $miss = fn (string $cost): array => [['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => $cost]];
    $calls = $http->fakeSequence('https://treg.to/call/*')->push(...$miss('19800'))->push(...$miss('39600'))
        ->push(['status' => 200, 'elements' => [['linkedinUrl' => $base.'a'], ['linkedinUrl' => $base.'b'], ['linkedinUrl' => $base.'c']]], 200, ['X-Treg-Cost-Micro' => '4000']);
    foreach (['a' => '6400', 'b' => '6400', 'c' => '3800'] as $slug => $cost) {
        $calls->push(['status' => 200, 'element' => ['linkedinUrl' => $base.$slug, 'firstName' => 'Nora', 'lastName' => 'Reyes']], 200, ['X-Treg-Cost-Micro' => $cost]);
    }
    $calls->push(...$miss('0'));
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(80000);

    $other = User::factory()->withWorkspace()->create();
    $this->actingAs($other);
    Filament::setTenant($other->currentWorkspace);
    TenantContextService::setTenantId($other->currentWorkspace->getKey());
    $person = People::factory()->recycle([$other, $other->currentWorkspace])->create([
        'name' => 'Sam Thomas', 'custom_attributes' => ['emails' => ['sam@example.test']],
    ]);
    livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.budget'));

    $http->assertSentCount(9);
    $last = $http->recorded()->pluck(0)->last();
    expect($last->data())->toBe(['email' => 'sam@example.test', 'mode' => 'lite'])
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(80000);
});

it('lets production reach every endpoint in the enum and nothing else', function (): void {
    $this->app['env'] = 'production';
    $this->app->forgetInstance('enrichment.http');
    $send = fn (string $method, string $url): int => resolve('enrichment.http')
        ->setHandler(fn (): PromiseInterface => Create::promiseFor(new Psr7Response(204)))
        ->send($method, $url, $method === 'GET' ? ['query' => ['q' => 'x']] : ['json' => ['q' => 'x']])->status();

    expect(TregEndpoint::cases())->toHaveCount(9);
    foreach (TregEndpoint::cases() as $endpoint) {
        expect($send($endpoint->method(), $endpoint->url()))->toBe(204);
    }

    expect(fn (): int => $send('GET', 'https://treg.to/call/unknown.endpoint'))->toThrow(StrayRequestException::class)
        ->and(fn (): int => $send('POST', 'https://treg.to/call/unknown.endpoint'))->toThrow(StrayRequestException::class);
});

function enrichmentToken(User $user, array $abilities = ['read', 'update', 'enrichment:use']): string
{
    $token = $user->createToken('enrichment', $abilities);
    $token->accessToken->update(['workspace_id' => $user->current_workspace_id]);

    return $token->plainTextToken;
}

function enrichmentCall(string $operation, array $arguments): TestResponse
{
    return test()->postJson('/mcp', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => $operation.'-enrichment-tool', 'arguments' => $arguments],
    ]);
}

describe('remote enrichment', function (): void {
    beforeEach(function (): void {
        $this->http = linkedinGateway();
        $this->http->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => [[
            'url' => 'https://linkedin.com/in/NORA/?ref=lookup', 'name' => 'Nora Reyes', 'photo' => 'private.jpg',
        ]]]], 200, ['X-Treg-Cost-Micro' => '19800']);
        $this->payload = ['kind' => 'people.linkedin', 'record_id' => $this->person->id];
        $this->token = enrichmentToken($this->user);
        Filament::setTenant(null);
        TenantContextService::setTenantId(null);
        auth()->forgetGuards();
        $this->withToken($this->token);
    });

    it('recovers a REST lookup and applies a suggestion once without create permission', function (): void {
        $request = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
            ->assertJsonPath('data.disclosure.notice', __('enrichment::enrichment.live', ['limit' => 500]))
            ->assertJsonPath('data.disclosure.email', 'nora@example.test')->assertDontSee('submission-1')->json('data');
        $this->postJson('/api/v1/enrichments', $this->payload)->assertExactJson(['data' => $request]);
        $this->http->assertNothingSent();
        $path = '/api/v1/enrichments/'.$request['id'];
        $review = $this->postJson($path.'/run')->assertOk()->assertDontSee('private.jpg')
            ->assertJsonPath('data.id', $request['id'])->assertJsonPath('data.suggestions.0.url', 'https://www.linkedin.com/in/nora')->json('data');
        $this->postJson($path.'/run')->assertExactJson(['data' => $review]);
        $read = $this->getJson($path)->assertExactJson(['data' => $review]);
        expect($read->headers->get('Cache-Control'))->toContain('no-store');
        $this->postJson($path.'/apply', ['suggestion_id' => (string) Str::uuid()])->assertConflict();
        $this->postJson($path.'/apply', ['url' => 'https://linkedin.com/in/other'])->assertUnprocessable();
        $field = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
        expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($field))->toBeEmpty();
        $choice = ['suggestion_id' => $review['suggestions'][0]['id']];
        $receipt = $this->postJson($path.'/apply', $choice)->assertOk()->assertJsonPath('data.status', 'applied')
            ->assertJsonMissingPath('data.suggestions')->json();
        $this->postJson($path.'/apply', $choice)->assertExactJson($receipt);
        $this->getJson($path)->assertExactJson($receipt);
        expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($field))->toBe(['https://www.linkedin.com/in/nora'])
            ->and($this->usage->value('attempts'))->toBe(1);
    });

    it('discovers and completes the whole MCP workflow with no web session', function (): void {
        $list = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools.*.name');
        foreach (['request', 'get', 'run', 'apply', 'dismiss'] as $operation) {
            expect($list)->toContain($operation.'-enrichment-tool');
        }
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => ['per_page' => 7]])
            ->assertJsonCount(7, 'result.tools')->assertJsonStructure(['result' => ['nextCursor']]);
        $start = enrichmentCall('request', $this->payload)->assertJsonPath('result.structuredContent.disclosure.monthly_limit', 500)
            ->assertJsonPath('result.structuredContent.disclosure.notice', __('enrichment::enrichment.live', ['limit' => 500]));
        $id = ['id' => $start->json('result.structuredContent.id')];
        $this->http->assertNothingSent();
        $review = enrichmentCall('run', $id)->assertDontSee('private.jpg')->json('result.structuredContent');
        $read = enrichmentCall('get', $id)->assertJsonPath('result.structuredContent', $review);
        expect($read->headers->get('Cache-Control'))->toContain('no-store');
        enrichmentCall('apply', $id + ['suggestion_id' => $review['suggestions'][0]['id']])->assertJsonPath('result.structuredContent.status', 'applied');
        enrichmentCall('get', $id)->assertDontSee('linkedin.com/in/nora')->assertJsonPath('result.structuredContent.status', 'applied');
        expect($this->usage->value('attempts'))->toBe(1);
    });

    it('drops the enrichment tools and keeps the CRM tools for a workspace with no allowance', function (): void {
        config(['enrichment.allowance' => 0]);
        auth()->forgetGuards();

        $names = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools.*.name');

        expect($names)->toContain('list-people-tool')
            ->not->toContain('request-enrichment-tool')
            ->not->toContain('run-enrichment-tool')
            ->not->toContain('apply-enrichment-tool');
    });

    it('requires an explicit grant on a pinned editor credential on both transports', function (array $abilities, bool $pinned): void {
        $this->withToken($pinned ? enrichmentToken($this->user, $abilities) : $this->user->createToken('unbound', $abilities)->plainTextToken);
        $this->postJson('/api/v1/enrichments', $this->payload)->assertForbidden();
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertDontSee('request-enrichment-tool');
        enrichmentCall('request', $this->payload)->assertBadRequest()->assertJsonPath('error.code', -32602)->assertDontSee('nora@example.test');
        $this->http->assertNothingSent();
    })->with([[['*'], true], [['read', 'update'], true], [['read', 'enrichment:use'], true], [['read', 'update', 'enrichment:use'], false]]);

    it('reports the same access in account context and tool discovery', function (string $credential, bool $allowed): void {
        if ($credential === 'oauth') {
            $this->withoutToken();
            actAsOAuthClient($this->user, ['mcp:use', 'enrichment:use'], $this->workspace);
        } elseif ($credential === 'unpinned') {
            $this->withToken($this->user->createToken('unbound', ['read', 'update', 'enrichment:use'])->plainTextToken);
        } elseif ($credential === 'read-only') {
            $this->withToken(enrichmentToken($this->user, ['read', 'enrichment:use']));
        }

        $abilities = $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'who-ami-tool', 'arguments' => (object) []],
        ])->assertOk()->json('result.structuredContent.token_abilities');
        $tools = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])->assertOk()->json('result.tools.*.name');
        expect(in_array('enrichment:use', $abilities, true))->toBe($allowed)
            ->and(in_array('run-enrichment-tool', $tools, true))->toBe($allowed);
    })->with([['oauth', true], ['pinned', true], ['unpinned', false], ['read-only', false]]);

    it('keeps OAuth grants scoped to the approved transport and stops on revocation', function (): void {
        $this->withoutToken();
        actAsOAuthClient($this->user, ['mcp:use', 'enrichment:use'], $this->workspace);
        $id = enrichmentCall('request', $this->payload)->assertOk()->json('result.structuredContent.id');
        $this->getJson('/api/v1/enrichments/'.$id)->assertForbidden();
        DB::table('oauth_access_tokens')->where('user_id', $this->user->id)->update(['revoked' => true]);
        enrichmentCall('run', ['id' => $id])->assertBadRequest()->assertJsonPath('error.code', -32602);
        $this->http->assertNothingSent();
    });

    it('refuses a lookup after demotion or a lost allowance', function (string $change): void {
        $editor = User::factory()->create();
        $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
        $editor->switchWorkspace($this->workspace);
        $this->withToken(enrichmentToken($editor));
        $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.id');
        if ($change === 'role') {
            $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);
        } else {
            config(['enrichment.allowance' => 0]);
        }

        auth()->forgetGuards();
        $this->postJson('/api/v1/enrichments/'.$id.'/run')->assertForbidden();
        $this->http->assertNothingSent();
    })->with(['role', 'allowance']);

    it('withholds review data and prevents a write after eligibility changes', function (string $change): void {
        seedPreviousLinkedInApproval($this->person);
        $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.id');
        $path = '/api/v1/enrichments/'.$id;
        $choice = $this->postJson($path.'/run')->assertOk()->json('data.suggestions.0.id');
        match ($change) {
            'withdrawn' => DB::table('linkedin_approvals')->where('person_id', $this->person->id)->update(['withdrawn_at' => now()]),
            'edited' => $this->putJson('/api/v1/people/'.$this->person->id, ['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/in/manual']]])->assertOk(),
            'suppressed' => DB::table('linkedin_suppressions')->insert([
                'workspace_id' => $this->workspace->id, 'digest' => linkedInDigest('https://www.linkedin.com/in/nora'),
            ]),
            'expired' => $this->travel(10)->minutes(),
        };
        $status = $change === 'expired' ? 404 : 409;
        $this->getJson($path)->assertStatus($status)->assertDontSee('Nora');
        $this->postJson($path.'/apply', ['suggestion_id' => $choice])->assertStatus($status);
        $link = $this->person->customAttributes()->where('code', 'linkedin')->firstOrFail();
        expect($this->person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link) ?? [])->toBe($change === 'edited' ? ['https://www.linkedin.com/in/manual'] : []);
    })->with(['withdrawn', 'edited', 'suppressed', 'expired']);

    it('dismisses a preview without spending and never repeats an uncertain provider call', function (): void {
        $first = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.id');
        $this->postJson('/api/v1/enrichments/'.$first.'/dismiss')->assertJsonPath('data.status', 'dismissed');
        $this->postJson('/api/v1/enrichments/'.$first.'/run')->assertJsonPath('data.status', 'dismissed');
        $this->http->assertNothingSent();
        $this->http->fakeSequence('https://treg.to/call/*')->pushFailedConnection();
        $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.id');
        $path = '/api/v1/enrichments/'.$id;
        $receipt = $this->postJson($path.'/run')->assertJsonPath('data.status', 'failed')->assertDontSee('nora@example.test')->json();
        $this->postJson($path.'/run')->assertExactJson($receipt);
        $this->getJson($path)->assertExactJson($receipt);
        expect($this->usage->value('attempts'))->toBe(1);
    });

    it('isolates connections and expires dismissed reviews without spending twice', function (): void {
        $this->postJson('/api/v1/enrichments', $this->payload + ['email' => 'other@example.test'])->assertUnprocessable();
        $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.id');
        $path = '/api/v1/enrichments/'.$id;
        $this->postJson($path.'/run')->assertOk();
        auth()->forgetGuards();
        $this->withToken(enrichmentToken($this->user))->getJson($path)->assertNotFound();
        $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->assertJsonMissing(['id' => $id]);
        auth()->forgetGuards();
        $this->withToken($this->token);
        enrichmentCall('dismiss', ['id' => $id])->assertJsonPath('result.structuredContent.status', 'dismissed');
        $this->postJson($path.'/run')->assertJsonPath('data.status', 'dismissed')->assertDontSee('linkedin.com/in/nora');
        $this->travel(11)->minutes();
        $this->getJson($path)->assertNotFound();
        expect($this->usage->value('attempts'))->toBe(1);
    });
});
