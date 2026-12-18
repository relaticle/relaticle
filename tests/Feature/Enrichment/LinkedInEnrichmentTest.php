<?php

declare(strict_types=1);

use App\Actions\People\UpdatePeople;
use App\Enums\CreationSource;
use App\Enums\MediaCollection;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\ApplyEnrichments;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\StoreEnrichedImage;
use Relaticle\Enrichment\Actions\WriteEnrichedValues;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Filament\EnrichAction;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Jobs\StoreEnrichedPhoto;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;
use Relaticle\Enrichment\Kinds\PeopleLinkedInSearch;
use Relaticle\Enrichment\TregClient;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

mutates(
    ApplyEnrichments::class,
    EnrichAction::class,
    EnrichmentUsage::class,
    HandleEnrichment::class,
    LookUpEnrichment::class,
    PeopleLinkedIn::class,
    PeopleLinkedInSearch::class,
    RunQueuedEnrichmentsCommand::class,
    StoreEnrichedImage::class,
    StoreEnrichedPhoto::class,
    TregClient::class,
    WriteEnrichedValues::class,
);

beforeEach(function (): void {
    Http::fake();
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

it('only saves the selected profile after review and keeps other attributes', function (): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'currentPosition' => [['position' => 'Founder']],
    ], ['linkedin_url' => 'https://linkedin.com/in/NORA/?trk=email']);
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

it('lets another member save a match', function (): void {
    $profile = 'https://www.linkedin.com/in/shared-profile';
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'shared-profile');
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSeeHtml($profile);
    expect(DB::table('enrichments')->sole()->candidates)->not->toContain('shared-profile');

    $this->travel(11)->minutes();
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $colleague->switchWorkspace($this->workspace);
    $this->actingAs($colleague);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSeeHtml($profile)
        ->fillForm(['candidate' => '0'])->callMountedAction()->assertNotified(__('enrichment::enrichment.saved'));

    expect(savedLinkedIn($this->person))->toBe([$profile])
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Applied);
});

it('never embeds portraits or loads photos from a search result', function (): void {
    $profile = 'https://www.linkedin.com/in/nora';
    linkedInSearchCalls()
        ->push(linkedInResults($profile), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('nora', [
            'firstName' => 'Nora', 'lastName' => 'R.', 'photo' => 'https://photos.example.test/other.jpg',
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    $html = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->getMountedActionModalHtml();

    expect($html)->toContain($profile, 'Nora R.')
        ->not->toContain('photos.example.test')
        ->not->toContain('data:image/')
        ->not->toContain('<img');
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

it('skips each shared address, keeps every individual one and honors an opt-out on any address', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['sales@example.test', 'invoices@example.test', 'helpdesk@example.test', 'Nora@example.test', 'other@example.test']]]);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    $open()->assertMountedActionModalSee('nora@example.test')->assertMountedActionModalSee('other@example.test')
        ->assertMountedActionModalDontSee('sales@example.test')->assertMountedActionModalDontSee('invoices@example.test')
        ->assertMountedActionModalDontSee('helpdesk@example.test');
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
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'));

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

it('hides the action outside the configured pilot and offers it for a populated link', function (): void {
    $view = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id]);
    config(['enrichment.allowance' => 0]);
    $view()->assertActionDoesNotExist(enrichPerson());

    config(['enrichment.allowance' => 500, 'enrichment.live' => false]);
    $view()->assertActionDoesNotExist(enrichPerson());
    config(['enrichment.live' => true]);
    $this->person->update(['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/in/manual']]]);
    $view()->assertActionVisible(enrichPerson());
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

it('refuses a lookup once the month\'s attempts reach a lowered allowance', function (): void {
    $this->usage->insert([
        'workspace_id' => $this->workspace->id,
        'month' => today('UTC')->startOfMonth()->toDateString(),
        'spend_day' => today('UTC')->toDateString(),
        'attempts' => 3,
    ]);
    config(['enrichment.allowance' => 3]);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());

    $open()->assertMountedActionModalSee(__('enrichment::enrichment.allowance'))->assertMountedActionModalDontSee('nora@example.test');
    expect(DB::table('enrichments')->count())->toBe(0);

    config(['enrichment.allowance' => 4]);

    $open()->assertMountedActionModalSee('nora@example.test');
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Pending);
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

    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.allowance'));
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

it('ranks search results by employer and name, keeps tied results in order and saves an alternative', function (): void {
    $companyUrl = 'https://www.linkedin.com/company/birch';
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Birch Group', 'custom_attributes' => ['linkedin' => [$companyUrl]],
    ]);
    $this->person->company()->associate($company)->save();
    $base = 'https://www.linkedin.com/in/';
    $calls = linkedInSearchCalls()->push(linkedInResults($base.'first', $base.'second', $base.'last', $base.'ignored'), 200, ['X-Treg-Cost-Micro' => '1000']);
    foreach (['first' => 'Nora', 'second' => 'Nóra', 'last' => 'Nora'] as $slug => $name) {
        $calls->push(linkedInProfile($slug, [
            'firstName' => $name, 'lastName' => 'Reyes',
            'experience' => $slug === 'second' ? [['companyLinkedinUrl' => $companyUrl, 'companyName' => 'Birch Works', 'endDate' => ['year' => 2024]]] : [],
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);
    }

    $page = livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => true])
        ->mountAction(enrichPerson(true))->assertMountedActionModalSee('Birch Group')->assertMountedActionModalDontSee($companyUrl)
        ->callMountedAction()->assertMountedActionModalSee('Previously worked at Birch Works.');
    $html = $page->getMountedActionModalHtml();
    expect($html)->toContain($base.'first', $base.'second', $base.'last')->not->toContain($base.'ignored');
    expect(strpos($html, $base.'second'))->toBeLessThan(strpos($html, $base.'first'));
    expect(strpos($html, $base.'first'))->toBeLessThan(strpos($html, $base.'last'));
    $page->callMountedAction()->assertHasActionErrors(['candidate'])
        ->fillForm(['candidate' => '2'])->callMountedAction()->assertNotified(__('enrichment::enrichment.saved'));
    expect(savedLinkedIn($this->person))->toBe([$base.'last'])
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('stops on a miss, failure or restriction and charges no match', function (string $response, string $status): void {
    if ($response === 'empty') {
        linkedInSearchCalls()->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000', 'X-Treg-Result-State' => 'empty']);
    } else {
        $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
        match ($response) {
            'timeout' => $calls->pushFailedConnection(),
            'restricted' => $calls->pushStatus(451),
            default => linkedInEmailMiss($calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
                ->push(['data' => ['data' => [['url' => $response]]]], 200, ['X-Treg-Cost-Micro' => '2000']))
                ->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000', 'X-Treg-Result-State' => 'empty']),
        };
    }
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.'.$status));
    expect($this->usage->value('attempts'))->toBe(0);
})->with([
    'explicit misses' => ['empty', 'no_match'],
    'provider error' => ['timeout', 'failed'],
    'malformed profile' => ['https://www.linkedin.com/in/%2f', 'no_match'],
    'wrong host' => ['https://linkedin.com.example.test/in/nora', 'no_match'],
    'lookalike host' => ['https://evil-linkedin.com/in/nora', 'no_match'],
    'host behind userinfo' => ['https://www.linkedin.com@example.test/in/nora', 'no_match'],
    'not a profile path' => ['https://www.linkedin.com/in/nora/details/experience', 'no_match'],
    'opted out' => ['restricted', 'restricted'],
]);

it('never sends an email placeholder as a name after every address missed', function (): void {
    $this->person->update(['name' => 'Nora Reyes <nora@example.test>']);
    linkedInSearchCalls();
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalDontSee('Nora Reyes')
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.no_match'));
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
    expect($this->usage->value('attempts'))->toBe(0);
});

it('blocks an opted-out candidate without blocking the person', function (): void {
    $profile = 'https://www.linkedin.com/in/nora';
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    linkedInMatch(linkedInSearchCalls()
        ->push(linkedInResults($profile), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->pushStatus(451)
        ->push(linkedInLead('nora', ['linkedin_url' => 'https://linkedin.com/in/NORA?ref=email']), 200, ['X-Treg-Cost-Micro' => '855']), 'nora-reyes');
    $open()->callMountedAction()->assertNotified(__('enrichment::enrichment.no_match'));
    $open()->callMountedAction()->assertNotified(__('enrichment::enrichment.no_match'));
    $open()->callMountedAction()->assertMountedActionModalSeeHtml($profile.'-reyes');
    expect(DB::table('linkedin_suppressions')->sole()->digest)->toBe(linkedInDigest($profile));
});

it('blocks a shared inbox', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['sales@example.test']]]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    expect($this->usage->value('attempts'))->toBeNull();
});

it('does not save a stale review or spend another lookup', function (string $change): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Ella', 'lastName' => 'Reyes']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.evidence.name_conflict'))
        ->fillForm(['candidate' => '0']);
    $manual = ['https://www.linkedin.com/in/manual'];
    match ($change) {
        'revoked' => DB::table('linkedin_suppressions')->insert(['workspace_id' => $this->workspace->id, 'digest' => linkedInDigest('nora@example.test')]),
        'edited' => $this->person->update(['name' => 'Other Name']),
        'filled' => $this->person->update(['custom_attributes' => ['linkedin' => $manual]]),
    };
    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.stale'));

    expect(savedLinkedIn($this->person))->toBe($change === 'filled' ? $manual : [])
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and($this->usage->value('attempts'))->toBe(1);
})->with(['revoked', 'edited', 'filled']);

it('permits immediate retries and resets the allowance at UTC midnight', function (): void {
    $this->travelTo('2026-12-31 23:59:00 UTC');
    $this->usage->insert([
        'workspace_id' => $this->workspace->id, 'month' => '2026-12-01',
        'attempts' => 498, 'spend_day' => '2026-12-31',
    ]);
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    foreach (['first', 'second', 'third'] as $slug) {
        linkedInMatch($calls, $slug);
    }
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    foreach ([499, 500] as $used) {
        $open()->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'))
            ->callMountedAction(['dismiss' => true]);
        expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Dismissed)
            ->and($this->usage->value('attempts'))->toBe($used);
    }
    $open()->assertMountedActionModalSee(__('enrichment::enrichment.allowance'));
    $this->travel(1)->minute();
    $open()->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect($this->usage->where('month', '2027-01-01')->value('attempts'))->toBe(1);
});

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

it('confirms the disclosure and maps a native Lite hit when the profile is gone, without HTTP telemetry', function (): void {
    Event::fake([RequestSending::class]);
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(['data' => ['data' => [[
            'name' => 'Nora Reyes', 'url' => 'https://linkedin.com/in/NORA/?ref=lookup',
            'current_job' => ['company_name' => 'Birch Works', 'title' => 'Designer', 'is_current' => true],
            'photo' => 'https://photos.example.test/private.jpg',
        ]]]], 200, ['X-Treg-Cost-Micro' => '19800'])
        ->push(['status' => 404, 'element' => null, 'error' => 'Profile not found'], 200, ['X-Treg-Cost-Micro' => '4000']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test')->assertMountedActionModalSee(__('enrichment::enrichment.live', ['limit' => 500]));
    $http->assertNothingSent();
    $page->callMountedAction()->assertMountedActionModalSee('Designer')->assertMountedActionModalSee('Birch Works')
        ->assertMountedActionModalSee(__('enrichment::enrichment.review'))->assertMountedActionModalDontSeeHtml('photos.example.test');
    $http->assertSentCount(4);
    $http->assertSentInOrder([
        fn (Request $r): bool => $r->url() === 'https://treg.to/orgs/42/settings' && $r->method() === 'GET' && $r->body() === '',
        fn (Request $r): bool => $r->url() === 'https://treg.to/call/getleadsio.people.enrich.from_email' && $r->method() === 'POST'
            && $r->isJson() && $r->data() === ['items' => [['email' => 'nora@example.test']]]
            && $r->hasHeader('X-Treg-Route-Max-Cost', '0.000855') && $r->hasHeader('X-Treg-Token', 'offline-only'),
        fn (Request $r): bool => $r->url() === 'https://treg.to/call/descovo.people.identity.resolve' && $r->method() === 'POST'
            && $r->isJson() && $r->data() === ['email' => 'nora@example.test', 'mode' => 'lite']
            && $r->hasHeader('X-Treg-Route-Max-Cost', '0.0198') && $r->hasHeader('X-Treg-Token', 'offline-only'),
        fn (Request $r): bool => str_starts_with($r->url(), 'https://treg.to/call/harvestapi.linkedin.user.profile.main?') && $r->method() === 'GET'
            && $r->body() === '' && $r->hasHeader('X-Treg-Route-Max-Cost', '0.004') && $r->hasHeader('X-Treg-Token', 'offline-only'),
    ]);
    Event::assertNotDispatched(RequestSending::class);
    $page->fillForm(['candidate' => '0'])->callMountedAction()->assertNotified(__('enrichment::enrichment.saved'));
    expect(savedLinkedIn($this->person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(23800);
});

it('only widens a provider lookup on explicit misses and ranks history in the preview', function (): void {
    $http = linkedinGateway();
    $company = 'https://www.linkedin.com/company/birch';
    $this->person->company()->associate(Company::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Birch Group', 'custom_attributes' => ['linkedin' => [$company]],
    ]))->save();
    $base = 'https://www.linkedin.com/in/';
    linkedInAddressMisses($http->fakeSequence('https://treg.to/call/*'))
        ->push(linkedInResults($base.'gone', $base.'nora'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(['status' => 404, 'element' => null, 'error' => 'Profile not found'], 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(linkedInProfile('nora', [
            'firstName' => 'Nora', 'lastName' => 'Reyes',
            'currentPosition' => [['position' => 'Designer', 'companyName' => 'Current Ltd']],
            'experience' => [['companyName' => 'Birch Works', 'companyLinkedinUrl' => $company, 'endDate' => ['year' => 2024]]],
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => true])->mountAction(enrichPerson(true))
        ->callMountedAction()->assertMountedActionModalSee('Previously worked at Birch Works.')
        ->assertMountedActionModalSee('Current Ltd')->assertMountedActionModalSeeHtml($base.'nora');
    $calls = enrichmentCalls($http);
    expect(enrichmentCallLog($http))->toBe([
        ['getleadsio.people.enrich.from_email', ['items' => [['email' => 'nora@example.test']]]],
        ['descovo.people.identity.resolve', ['email' => 'nora@example.test', 'mode' => 'lite']],
        ['descovo.people.identity.resolve', ['email' => 'nora@example.test', 'mode' => 'standard']],
        ['serper.web.search', ['q' => 'site:linkedin.com/in "Nora Reyes" Birch Group', 'gl' => 'us', 'hl' => 'en']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $base.'gone']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $base.'nora']],
    ])
        ->and($calls->map(fn (Request $request): string => $request->method().' '.$request->header('X-Treg-Route-Max-Cost')[0])->all())
        ->toBe(['POST 0.000855', 'POST 0.0198', 'POST 0.0396', 'POST 0.001', 'GET 0.004', 'GET 0.004'])
        ->and($calls[4]->body().$calls[5]->body())->toBe('')
        ->and(DB::table('linkedin_usage')->sole()->attempts)->toBe(1)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(9000);
});

it('sends no inputs and spends no quota if gateway controls are not confirmed', function (array $settings): void {
    $http = linkedinGateway($settings);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.failed'));
    $http->assertSentCount(1);
    $http->assertSent(fn (Request $r): bool => $r->url() === 'https://treg.to/orgs/42/settings');
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(0);
})->with([
    [['archive' => true]], [['archive_opt_out_at' => null]], [['platform_overflow' => true]], [['own_key_fallback' => null]],
    [['archive_opt_out_at' => 'not a date']], [['archive_opt_out_at' => '2099-02-01T00:00:00Z']],
    [['daily_cap_set_by_team' => null]], [['daily_cap_micro' => 0]], [['daily_cap_micro' => 100001]],
]);

it('stops on ambiguous email responses without widening the search and charges no match', function (string $failure, int $sent, int $spent): void {
    $http = linkedinGateway();
    $calls = $http->fakeSequence('https://treg.to/call/*');
    $empty = ['data' => ['data' => []]];
    $headers = ['X-Treg-Cost-Micro' => '19800', 'X-Treg-Result-State' => 'empty'];
    $paid = ['X-Treg-Cost-Micro' => '855'];
    if (! str_starts_with($failure, 'lead')) {
        $calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']);
    }
    match ($failure) {
        'lead refused' => $calls->push(['ok' => false, 'results' => []], 200, $paid),
        'lead for two people' => $calls->push(['ok' => true, 'results' => [linkedInLead()['results'][0], linkedInLead('sam')['results'][0]]], 200, $paid),
        'lead for another address' => $calls->push(linkedInLead('sam', [], 'Other@example.test'), 200, $paid)->push($empty, 200, ['X-Treg-Cost-Micro' => '19800']),
        'upstream' => $calls->push($empty, 200, $headers + ['X-Treg-Upstream-Failed' => 'true']),
        'ambiguous' => $calls->push($empty, 200, ['X-Treg-Cost-Micro' => '19800']),
        'contradiction' => $calls->push(['data' => ['data' => [['url' => 'https://linkedin.com/in/nora']]]], 200, $headers),
        'nested error' => $calls->push(['data' => ['data' => [], 'error' => 'private']], 200, $headers),
        'failed status' => $calls->push(['success' => false, ...$empty], 200, $headers),
        'unpriced' => $calls->push($empty, 200, ['X-Treg-Result-State' => 'empty']),
        'timeout' => $calls->pushFailedConnection(),
    };
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.failed'));
    $http->assertSentCount($sent);
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(0)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe($spent)
        ->and(array_column(enrichmentCallLog($http), 0))->not->toContain('harvestapi.linkedin.user.profile.main');
})->with([
    ['lead refused', 2, 855], ['lead for two people', 2, 855], ['lead for another address', 3, 20655],
    ['upstream', 3, 19800], ['ambiguous', 3, 19800], ['contradiction', 3, 19800], ['nested error', 3, 19800],
    ['failed status', 3, 19800], ['unpriced', 3, 19800], ['timeout', 3, 19800],
]);

it('stops before Standard when the remaining daily budget cannot cover it', function (): void {
    $http = linkedinGateway(['daily_cap_set_by_team' => 39599, 'daily_cap_micro' => 39599]);
    linkedInEmailMiss($http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']));
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.budget'));
    $http->assertSentCount(3);
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(1)
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Queued);
});

it('persists a gateway opt-out with or without a charge header', function (int $status, array $body, ?string $charged = null): void {
    $http = linkedinGateway();
    Crypt::previousKeys([str_repeat('b', 32)]);
    $http->fakeSequence('https://treg.to/call/*')->push($body, $status, $charged === null ? [] : ['X-Treg-Cost-Micro' => $charged]);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    $open()->callMountedAction()->assertNotified(__('enrichment::enrichment.restricted'));
    $open()->assertMountedActionModalSee(__('enrichment::enrichment.restricted'));
    expect(DB::table('linkedin_suppressions')->sole()->digest)->toBe(linkedInDigest('nora@example.test'))
        ->and(enrichmentRow($this->person)->cost_micro)->toBe((int) $charged)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe($charged === null ? 855 : (int) $charged);
    $http->assertSentCount(2);
})->with([
    [451, ['error' => 'opted_out']], [200, ['status' => 451]], [200, ['data' => ['status' => 451]]],
    'charged' => [451, ['error' => 'opted_out'], '300'],
]);

it('rejects a selection when the permission changes before saving', function (string $change): void {
    $http = linkedinGateway();
    $url = 'https://www.linkedin.com/in/nora';
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'));
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSeeHtml($url)->fillForm(['candidate' => '0']);
    match ($change) {
        'email' => $this->person->update(['custom_attributes' => ['emails' => ['other@example.test']]]),
        'suppressed' => DB::table('linkedin_suppressions')->insert([
            'workspace_id' => $this->workspace->id, 'digest' => linkedInDigest($url),
        ]),
    };
    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.'.($change === 'suppressed' ? 'restricted' : 'stale')));
    expect(savedLinkedIn($this->person))->toBeEmpty();
    $http->assertSentCount(3);
})->with(['email', 'suppressed']);

it('stops before another provider receives data after the editor loses access', function (): void {
    $http = linkedinGateway();
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    $this->actingAs($editor);
    $http->fake(['https://treg.to/call/*' => function () use ($editor): mixed {
        $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);

        return Http::response(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']);
    }]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.stale'));
    $http->assertSentCount(2);
    expect(enrichmentRow($this->person)->error)->toBe('forbidden')
        ->and($this->usage->value('attempts'))->toBe(0);
});

it('accounts for excess charges and resets spending without resetting matches the next UTC day', function (): void {
    $this->travelTo('2026-12-16 23:59:00 UTC');
    $http = linkedinGateway(['daily_cap_set_by_team' => 20000, 'daily_cap_micro' => 20000]);
    linkedInMatch($http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(), 200, ['X-Treg-Cost-Micro' => '20400']), 'sam');
    $second = enrichablePerson($this->user, 'ella@example.test', 'Ella Stone');
    $third = enrichablePerson($this->user, 'sam@example.test');
    $run = fn (People $person): Testable => livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson())->callMountedAction();

    $run($this->person)->assertMountedActionModalSee(__('enrichment::enrichment.budget'));
    $run($second)->assertMountedActionModalSee(__('enrichment::enrichment.budget'));
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(20400)
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Queued)
        ->and(enrichmentRow($second)->status)->toBe(EnrichmentStatus::Queued);

    $this->travel(1)->minute();
    $run($third)->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(3)
        ->and(DB::table('enrichment_spend')->orderBy('day')->pluck('spent_micro', 'day')->all())->toBe(['2026-12-16' => 20400, '2026-12-17' => 4855]);
    $http->assertSentCount(6);
});

it('sends an idempotency key and adds nothing to the daily spend on a replay', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway();
    $replayed = ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true'];
    linkedInEmailMiss($http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']))
        ->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '39600'])
        ->push(linkedInProfile(), 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(linkedInLead(null), 200, $replayed)
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', ...$replayed])
        ->push(linkedInHit(), 200, $replayed)
        ->push(linkedInProfile(), 200, $replayed);
    $run = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())->callMountedAction();

    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(43600);
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Failed, 'candidates' => null]);
    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    $keys = enrichmentCallKeys($http);
    expect($keys)->toHaveCount(8)->each->toMatch('/^[a-f0-9]{64}$/')
        ->and($keys->unique())->toHaveCount(4)
        ->and($keys->slice(4)->values()->all())->toBe($keys->take(4)->all())
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(43600);
});

it('returns a rate limited row to the queue', function (): void {
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(['error' => 'rate_limited', 'retry_after_s' => 30], 429);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.waiting'));

    $http->assertSentCount(2);
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Queued)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(0);
});

it('offers a new lookup when the inputs changed under a review', function (): void {
    $http = linkedinGateway();
    linkedInMatch(linkedInMatch($http->fakeSequence('https://treg.to/call/*')));
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    $this->person->update(['name' => 'Nora Stone']);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('Nora Stone')
        ->assertMountedActionModalDontSee(__('enrichment::enrichment.stale'))
        ->callMountedAction()
        ->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and(enrichmentRow($this->person)->dismissed)->toBeNull()
        ->and(enrichmentCallKeys($http)->unique())->toHaveCount(4);
});

it('lets another member run a lookup that failed when its requester lost access', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'));
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    $this->actingAs($editor);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test');
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Queued]);
    $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);
    LookUpEnrichment::dispatch(enrichmentRow($this->person)->id, $this->workspace->id);
    expect(enrichmentRow($this->person)->error)->toBe('forbidden');
    $http->assertNothingSent();

    $this->actingAs($this->user);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test')
        ->callMountedAction()
        ->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and(enrichmentRow($this->person)->requested_by)->toBe($this->user->id)
        ->and(enrichmentCallKeys($http))->toHaveCount(2);
});

it('polls the row while its lookup is queued', function (): void {
    Queue::fake();
    $http = linkedinGateway();

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()
        ->assertMountedActionModalSee(__('enrichment::enrichment.waiting'))
        ->assertMountedActionModalSeeHtml('wire:poll');

    Queue::assertPushedOn('imports', LookUpEnrichment::class);
    $http->assertNothingSent();
});

it('runs from the record page without a token and refuses a token without the permission', function (): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'));

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and(enrichmentRow($this->person)->source)->toBe(CreationSource::WEB);

    Filament::setTenant(null);
    TenantContextService::setTenantId(null);
    auth()->forgetGuards();
    $this->withToken(enrichmentToken($this->user, ['read', 'update']));

    $this->getJson('/api/v1/enrichments')->assertForbidden();
    $this->postJson('/api/v1/enrichments/run', ['ids' => [enrichmentRow($this->person)->id]])->assertForbidden();
    enrichmentCall('list-enrichments', [])->assertBadRequest()->assertJsonPath('error.code', -32602);
});

it('counts the daily cap once for the install', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway(['daily_cap_set_by_team' => 80000, 'daily_cap_micro' => 80000]);
    $calls = linkedInEmailMiss($http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']))
        ->push(linkedInHit('nora', ['name' => 'Nora Reyes']), 200, ['X-Treg-Cost-Micro' => '39600'])
        ->push(linkedInProfile('nora'), 200, ['X-Treg-Cost-Micro' => '4000']);
    linkedInEmailMiss($calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']));
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(43600);

    $other = User::factory()->withWorkspace()->create();
    $this->actingAs($other);
    Filament::setTenant($other->currentWorkspace);
    TenantContextService::setTenantId($other->currentWorkspace->getKey());
    $person = People::factory()->recycle([$other, $other->currentWorkspace])->create([
        'name' => 'Sam Thomas', 'custom_attributes' => ['emails' => ['sam@example.test']],
    ]);
    livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.budget'));

    $http->assertSentCount(8);
    $last = $http->recorded()->pluck(0)->last();
    expect($last->data())->toBe(['email' => 'sam@example.test', 'mode' => 'lite'])
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(43600);
});

it('lets production reach every endpoint in the enum and nothing else', function (): void {
    $this->app['env'] = 'production';
    $this->app->forgetInstance('enrichment.http');
    $send = fn (string $method, string $url): int => resolve('enrichment.http')
        ->setHandler(fn (): PromiseInterface => Create::promiseFor(new Psr7Response(204)))
        ->send($method, $url, $method === 'GET' ? ['query' => ['q' => 'x']] : ['json' => ['q' => 'x']])->status();

    expect(TregEndpoint::cases())->toHaveCount(7);
    foreach (TregEndpoint::cases() as $endpoint) {
        expect($send($endpoint->method(), $endpoint->url()))->toBe(204);
    }

    expect($send('GET', 'https://media.licdn.com/dms/image/nora.jpg'))->toBe(204)
        ->and(fn (): int => $send('GET', 'https://photos.example.test/nora.jpg'))->toThrow(StrayRequestException::class)
        ->and(fn (): int => $send('GET', 'https://treg.to/call/unknown.endpoint'))->toThrow(StrayRequestException::class)
        ->and(fn (): int => $send('POST', 'https://treg.to/call/unknown.endpoint'))->toThrow(StrayRequestException::class);
});

it('charges the allowance for a match and nothing for a miss', function (): void {
    $missed = enrichablePerson($this->user, 'sam@example.test');
    linkedInAddressMisses(linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*')))
        ->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000', 'X-Treg-Result-State' => 'empty']);
    $run = fn (People $person): Testable => livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson())->callMountedAction();

    $run($this->person)->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and($this->usage->value('attempts'))->toBe(1);

    $run($missed)->assertNotified(__('enrichment::enrichment.no_match'));
    expect(enrichmentRow($missed)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('queues a row the daily cap cannot pay and runs it the next day', function (): void {
    $this->travelTo('2026-12-16 12:00:00 UTC');
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'));
    DB::table('enrichment_spend')->insert(['day' => '2026-12-16', 'spent_micro' => 100000]);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.budget'));
    $this->artisan('enrichment:run')->assertSuccessful();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Queued)
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(enrichmentCallKeys($http))->toBeEmpty();

    $this->travelTo('2026-12-17 00:30:00 UTC');
    $this->artisan('enrichment:run')->assertSuccessful();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(DB::table('enrichment_spend')->where('day', '2026-12-17')->value('spent_micro'))->toBe(4855)
        ->and(enrichmentCallKeys($http))->toHaveCount(2);
});

it('expires a row nobody ran within 7 days and runs it again on request', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'));
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());
    $open()->assertMountedActionModalSee('nora@example.test');

    $this->travel(6)->days();
    $this->person->update(['name' => 'Nora Stone']);
    $open()->assertMountedActionModalSee('Nora Stone');

    $this->travel(2)->days();
    $this->artisan('enrichment:run')->assertSuccessful();
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Pending);

    $this->travel(6)->days();
    $this->artisan('enrichment:run')->assertSuccessful();
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Expired);
    $http->assertNothingSent();

    $open()->assertMountedActionModalSee('nora@example.test')
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('returns a missed match to the month that reserved it', function (): void {
    $this->travelTo('2026-12-31 12:00:00 UTC');
    linkedInAddressMisses(linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'sam'))
        ->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000', 'X-Treg-Result-State' => 'empty']);
    DB::table('enrichment_spend')->insert(['day' => '2026-12-31', 'spent_micro' => 100000]);
    $january = enrichablePerson($this->user, 'sam@example.test');
    $run = fn (People $person): Testable => livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson())->callMountedAction();
    $matches = fn (): array => DB::table('linkedin_usage')->orderBy('month')->pluck('attempts', 'month')->all();

    $run($this->person)->assertMountedActionModalSee(__('enrichment::enrichment.budget'));
    expect($matches())->toBe(['2026-12-01' => 1]);

    $this->travelTo('2027-01-01 00:30:00 UTC');
    $run($january)->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    $this->artisan('enrichment:run')->assertSuccessful();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and(enrichmentRow($january)->status)->toBe(EnrichmentStatus::Review)
        ->and($matches())->toBe(['2026-12-01' => 0, '2027-01-01' => 1]);
});

it('says the allowance is spent when a failed row cannot reserve a match', function (): void {
    config(['enrichment.allowance' => 1]);
    $other = enrichablePerson($this->user, 'sam@example.test');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*')->pushFailedConnection(), 'sam');
    $open = fn (People $person): Testable => livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson());
    $open($this->person)->callMountedAction()->assertNotified(__('enrichment::enrichment.failed'));
    $page = $open($this->person)->assertMountedActionModalSee('nora@example.test');
    $open($other)->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    $page->callMountedAction()->assertNotified(__('enrichment::enrichment.allowance'));
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed)
        ->and($this->usage->value('attempts'))->toBe(1);

    Filament::setTenant(null);
    TenantContextService::setTenantId(null);
    auth()->forgetGuards();
    $this->withToken(enrichmentToken($this->user));
    $this->getJson('/api/v1/enrichments/'.enrichmentRow($this->person)->id)->assertOk()
        ->assertJsonPath('data.status', 'failed')->assertJsonPath('data.error', 'allowance');
});

it('asks the three email providers in order and stops at the first hit', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['nora@example.test', 'nora@birch.test']]]);
    $http = linkedinGateway();
    linkedInEmailMiss($http->fakeSequence('https://treg.to/call/*')->push(['ok' => true, 'results' => [[
        'email' => 'nora@example.test', 'success' => true, 'data' => ['full_name' => 'Nora Reyes', 'linkedin_url' => 'https://www.linkedin.com/company/birch'],
    ]]], 200, ['X-Treg-Cost-Micro' => '855']))
        ->push(linkedInHit('nora', ['name' => 'Nora Reyes']), 200, ['X-Treg-Cost-Micro' => '39600'])
        ->push(linkedInProfile('nora', [
            'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee('Founder')
        ->assertMountedActionModalSee(__('enrichment::enrichment.evidence.email'));

    expect(enrichmentCallLog($http))->toBe([
        ['getleadsio.people.enrich.from_email', ['items' => [['email' => 'nora@example.test']]]],
        ['descovo.people.identity.resolve', ['email' => 'nora@example.test', 'mode' => 'lite']],
        ['descovo.people.identity.resolve', ['email' => 'nora@example.test', 'mode' => 'standard']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => 'https://www.linkedin.com/in/nora']],
    ])
        ->and(enrichmentCalls($http)->map(fn (Request $request): string => $request->method().' '.$request->header('X-Treg-Route-Max-Cost')[0])->all())
        ->toBe(['POST 0.000855', 'POST 0.0198', 'POST 0.0396', 'GET 0.004'])
        ->and(enrichmentCallKeys($http)->unique())->toHaveCount(4)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(44455)
        ->and(enrichmentRow($this->person)->lookups)->toBe(4)
        ->and(enrichmentCalls($http)->map(fn (Request $request): string => $request->url().$request->body())->implode(' '))->not->toContain('birch.test');
});

it('tries the second address when the first misses everywhere', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['nora@example.test', 'nora@birch.test']]]);
    $http = linkedinGateway();
    linkedInMatch(linkedInAddressMisses($http->fakeSequence('https://treg.to/call/*')), 'nora', [], ['linkedin_url' => 'https://uk.linkedin.com/in/Nora/en?trk=lead'], 'Nora@Birch.test');

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('nora@example.test')->assertMountedActionModalSee('nora@birch.test')
        ->callMountedAction()->assertMountedActionModalSeeHtml('https://www.linkedin.com/in/nora');

    expect(enrichmentCallLog($http))->toBe([
        ['getleadsio.people.enrich.from_email', ['items' => [['email' => 'nora@example.test']]]],
        ['descovo.people.identity.resolve', ['email' => 'nora@example.test', 'mode' => 'lite']],
        ['descovo.people.identity.resolve', ['email' => 'nora@example.test', 'mode' => 'standard']],
        ['getleadsio.people.enrich.from_email', ['items' => [['email' => 'nora@birch.test']]]],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => 'https://www.linkedin.com/in/nora']],
    ]);
});

it('makes one profile call for a person who already has a link', function (): void {
    $this->person->update(['custom_attributes' => ['linkedin' => ['https://linkedin.com/in/Nora/'], 'job_title' => 'Director']]);
    $typed = savedLinkedIn($this->person);
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInProfile('nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
    ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('https://www.linkedin.com/in/nora')
        ->assertMountedActionModalDontSee('nora@example.test')
        ->callMountedAction()
        ->assertMountedActionModalSee('Founder')
        ->assertMountedActionModalSee(__('enrichment::enrichment.evidence.link'))
        ->assertMountedActionModalSee(__('enrichment::enrichment.company_create', ['company' => 'Birch Works']))
        ->fillForm(['candidate' => '0'])->callMountedAction()->assertNotified(__('enrichment::enrichment.unchanged'));

    $row = enrichmentRow($this->person);
    expect(enrichmentCallLog($http))->toBe([['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => 'https://www.linkedin.com/in/nora']]])
        ->and($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->written)->toBeNull()
        ->and($typed)->not->toBeEmpty()
        ->and(savedLinkedIn($this->person))->toBe($typed)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('searches by name after every address missed', function (string $email, string $query): void {
    $this->person->update(['custom_attributes' => ['emails' => [$email]]]);
    $http = linkedinGateway();
    $base = 'https://www.linkedin.com/in/';
    $calls = linkedInAddressMisses($http->fakeSequence('https://treg.to/call/*'))->push(linkedInResults(
        'https://uk.linkedin.com/in/Nora-Reyes/en?trk=public', 'https://www.linkedin.com/company/birch', $base.'nora-reyes',
        'https://linkedin.com.example.test/in/other', $base.'ella-r', $base.'n-reyes', $base.'fourth',
    ), 200, ['X-Treg-Cost-Micro' => '1000']);
    foreach (['nora-reyes' => 'Nora', 'ella-r' => 'Ella', 'n-reyes' => 'Nora'] as $slug => $first) {
        $calls->push(linkedInProfile($slug, ['firstName' => $first, 'lastName' => 'Reyes']), 200, ['X-Treg-Cost-Micro' => '4000']);
    }

    $html = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())->callMountedAction()
        ->assertMountedActionModalDontSee(__('enrichment::enrichment.evidence.email'))->getMountedActionModalHtml();

    expect(array_slice(enrichmentCallLog($http), 3))->toBe([
        ['serper.web.search', ['q' => $query, 'gl' => 'us', 'hl' => 'en']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $base.'nora-reyes']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $base.'ella-r']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $base.'n-reyes']],
    ])
        ->and($html)->toContain($base.'nora-reyes', $base.'ella-r', $base.'n-reyes')->not->toContain($base.'fourth')
        ->and(strpos($html, $base.'n-reyes'))->toBeLessThan(strpos($html, $base.'ella-r'))
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Review)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(13000);
})->with([
    'a company address' => ['nora@example.test', 'site:linkedin.com/in "Nora Reyes" example'],
    'a public mail address' => ['nora@gmail.com', 'site:linkedin.com/in "Nora Reyes"'],
]);

it('searches by name and company without an address', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['info@example.test']]]);
    $this->person->company()->associate(Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch Works']))->save();
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')
        ->push(linkedInResults('https://www.linkedin.com/in/nora-reyes'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('nora-reyes', ['firstName' => 'Nora', 'lastName' => 'Reyes']), 200, ['X-Treg-Cost-Micro' => '4000']);

    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->assertMountedActionModalSee('Birch Works')->assertMountedActionModalDontSee('info@example.test')
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.evidence.name_match'));

    expect(enrichmentCallLog($http))->toBe([
        ['serper.web.search', ['q' => 'site:linkedin.com/in "Nora Reyes" Birch Works', 'gl' => 'us', 'hl' => 'en']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => 'https://www.linkedin.com/in/nora-reyes']],
    ])->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(5000);
});

it('keys a profile call by its link and not by its place in the results', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway();
    $base = 'https://www.linkedin.com/in/';
    $calls = $http->fakeSequence('https://treg.to/call/*');
    foreach ([['first', 'second'], ['second', 'first']] as $slugs) {
        linkedInAddressMisses($calls)->push(linkedInResults($base.$slugs[0], $base.$slugs[1]), 200, ['X-Treg-Cost-Micro' => '1000']);
        foreach ($slugs as $slug) {
            $calls->push(linkedInProfile($slug, ['firstName' => 'Nora', 'lastName' => 'Reyes']), 200, ['X-Treg-Cost-Micro' => '4000']);
        }
    }
    $run = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())->callMountedAction();

    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Failed, 'candidates' => null]);
    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    $keys = enrichmentCalls($http)->filter(fn (Request $request): bool => str_contains($request->url(), 'user.profile.main'))
        ->mapToGroups(fn (Request $request): array => [Str::afterLast(urldecode($request->url()), '/in/') => $request->header('Idempotency-Key')[0]]);
    expect($keys['first'])->toHaveCount(2)
        ->and($keys['first']->unique())->toHaveCount(1)
        ->and($keys['second']->unique())->toHaveCount(1)
        ->and($keys['first'][0])->not->toBe($keys['second'][0]);
});

it('tells the member when a lookup stopped at its cost ceiling', function (): void {
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '19800']);
    $open = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson());

    $open()->callMountedAction()->assertNotified(__('enrichment::enrichment.ceiling'));
    $open()->assertMountedActionModalSee(__('enrichment::enrichment.ceiling'))->assertMountedActionModalSee('nora@example.test');

    expect(__('enrichment::enrichment.ceiling'))->not->toBe('enrichment::enrichment.ceiling')
        ->and(enrichmentRow($this->person)->error)->toBe('ceiling')
        ->and(enrichmentCalls($http))->toHaveCount(2)
        ->and($this->usage->value('attempts'))->toBe(0);
});

it('saves the link and name on a name match and waits on a conflict', function (): void {
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    linkedInMatch($calls, 'ella', ['firstName' => 'Ella', 'lastName' => 'Stone']);
    $address = enrichablePerson($this->user, 'nora.reyes@example.test', 'nora.reyes@example.test');
    $other = enrichablePerson($this->user, 'sam@example.test');

    enrichOnPage($address);
    enrichOnPage($other);

    expect(savedLinkedIn($address))->toBe(['https://www.linkedin.com/in/nora'])
        ->and($address->fresh()->name)->toBe('Nora Reyes')
        ->and(writtenTargets($address))->toBe(['linkedin', 'name'])
        ->and(array_column(enrichmentRow($address)->written, 'rule'))->toBe(['address', 'address'])
        ->and(enrichmentRow($address)->status)->toBe(EnrichmentStatus::Applied)
        ->and(savedLinkedIn($other))->toBeEmpty()
        ->and($other->fresh()->name)->toBe('Sam Thomas')
        ->and(enrichmentRow($other)->written)->toBeNull()
        ->and(enrichmentRow($other)->status)->toBe(EnrichmentStatus::Review);
});

it('accepts a last name of four letters before the @ and not three', function (string $email, string $last, array $saved): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'eleanor', ['firstName' => 'Eleanor', 'lastName' => $last]);
    $person = enrichablePerson($this->user, $email, "Ella {$last}");

    enrichOnPage($person);

    expect(savedLinkedIn($person))->toBe($saved);
})->with([
    'four letters' => ['ewolf@example.test', 'Wolf', ['https://www.linkedin.com/in/eleanor']],
    'three letters' => ['efox@example.test', 'Fox', []],
    'surname in the domain' => ['ella@reyes.test', 'Reyes', []],
]);

it('saves the job title only when the employer agrees', function (string $email, array $company, array $position, array $lead, ?string $title): void {
    $person = enrichablePerson($this->user, $email, 'Nora Reyes');
    if ($company !== []) {
        $person->company()->associate(Company::factory()->recycle([$this->user, $this->workspace])->create($company))->save();
    }

    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works', ...$position]],
    ], $lead);

    enrichOnPage($person);

    expect(enrichedTitle($person))->toBe($title)
        ->and(in_array('job_title', writtenTargets($person), true))->toBe($title !== null)
        ->and(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora']);
})->with([
    'domain' => ['nora@birch.test', [], [], ['org_domain' => 'birch.test'], 'Founder'],
    'linkedin url' => [
        'nora@example.test', ['name' => 'Birch Group', 'custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/birch']]],
        ['companyLinkedinUrl' => 'https://linkedin.com/company/Birch/'], [], 'Founder',
    ],
    'equal name' => ['nora@example.test', ['name' => 'Birch Works, Inc.'], ['companyName' => 'birch works inc'], [], 'Founder'],
    'free-mail domain' => ['nora@gmail.com', [], [], ['org_domain' => 'gmail.com'], null],
    'nothing to compare' => ['nora@example.test', [], [], [], null],
    'company domain' => ['nora@example.test', ['name' => 'Birch Group', 'custom_attributes' => ['domains' => ['birch.test']]], [], ['org_domain' => 'birch.test'], 'Founder'],
]);

it('replaces a name only while it is an address', function (string $name, string $after, array $targets): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    $person = enrichablePerson($this->user, 'nora.reyes@example.test', $name);

    enrichOnPage($person);

    expect($person->fresh()->name)->toBe($after)
        ->and(writtenTargets($person))->toBe($targets);
})->with([
    'an address' => ['nora.reyes@example.test', 'Nora Reyes', ['linkedin', 'name']],
    'a name' => ['Nora R', 'Nora R', ['linkedin']],
]);

it('links a company on an exact match and never on a name alone', function (string $email, array $company, array $position, array $lead, bool $linked): void {
    Feature::deactivate(EmailIntegration::class);
    $birch = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch Group', ...$company]);
    $person = enrichablePerson($this->user, $email, 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works', ...$position]],
    ], $lead);

    enrichOnPage($person);

    expect($person->fresh()->company_id)->toBe($linked ? $birch->id : null)
        ->and(in_array('company', writtenTargets($person), true))->toBe($linked)
        ->and(enrichmentRow($person)->status)->toBe($linked ? EnrichmentStatus::Applied : EnrichmentStatus::Review);
})->with([
    'linkedin url and an agreeing address' => [
        'nora@birch.test', ['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/birch']]],
        ['companyLinkedinUrl' => 'https://www.linkedin.com/company/birch'], ['org_domain' => 'birch.test'], true,
    ],
    'domain' => ['nora@birch.test', ['custom_attributes' => ['domains' => ['birch.test']]], [], ['org_domain' => 'birch.test'], true],
    'linkedin url and nothing to compare' => [
        'nora@example.test', ['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/birch']]],
        ['companyLinkedinUrl' => 'https://www.linkedin.com/company/birch'], [], false,
    ],
    'linkedin url and a free-mail address' => [
        'nora@gmail.com', ['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/birch']]],
        ['companyLinkedinUrl' => 'https://www.linkedin.com/company/birch'], [], false,
    ],
    'name alone' => ['nora@example.test', ['name' => 'Birch Works'], [], [], false],
]);

it('creates a company only after review', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['companyName' => 'Birch Works']],
    ]);
    $companies = Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Birch Works');

    enrichOnPage($person);

    $row = enrichmentRow($person);
    expect($row->status)->toBe(EnrichmentStatus::Review)
        ->and($companies->exists())->toBeFalse();

    enrichmentOverApi($this->user);
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $row->id, 'company' => ['action' => 'create']]]])
        ->assertOk()->assertJsonPath('data.0.status', 'applied');

    expect($person->fresh()->company_id)->toBe($companies->sole()->id)
        ->and(writtenTargets($person))->toBe(['linkedin', 'company'])
        ->and(enrichmentRow($person)->written[1]['rule'])->toBe('review');
});

it('holds every field of a name search match for review', function (): void {
    $person = enrichablePerson($this->user, 'nora.reyes@birch.test', 'Nora Reyes');
    linkedInSearchCalls()->push(linkedInResults('https://www.linkedin.com/in/nora'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('nora', [
            'firstName' => 'Nora', 'lastName' => 'Reyes',
            'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works', 'companyLinkedinUrl' => 'https://www.linkedin.com/company/birch']],
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichOnPage($person)->assertMountedActionModalSee('Founder');

    $row = enrichmentRow($person);
    expect($row->status)->toBe(EnrichmentStatus::Review)
        ->and($row->written)->toBeNull()
        ->and($row->profile)->toBeNull()
        ->and(savedLinkedIn($person))->toBeEmpty()
        ->and(enrichedTitle($person))->toBeNull();
});

it('keeps a value typed while the lookup ran', function (): void {
    $person = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    linkedinGateway()->fakeSequence('https://treg.to/call/*')
        ->push(linkedInLead('nora', ['org_domain' => 'birch.test'], 'nora@birch.test'), 200, ['X-Treg-Cost-Micro' => '855'])
        ->pushResponse(function () use ($person): PromiseInterface {
            resolve(UpdatePeople::class)->execute($this->user, $person->fresh(), ['custom_attributes' => ['job_title' => 'Advisor']]);

            return Http::response(linkedInProfile('nora', [
                'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder']],
            ]), 200, ['X-Treg-Cost-Micro' => '4000']);
        });

    enrichOnPage($person);

    expect(enrichedTitle($person))->toBe('Advisor')
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
});

it('stays in review while a field waits and saves one field on request', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
    ]);

    enrichOnPage($person);

    $id = enrichmentRow($person)->id;
    expect(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Review);

    enrichmentOverApi($this->user);
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'fields' => ['job_title']]]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.written', ['linkedin', 'job_title']);
    expect(enrichedTitle($person))->toBe('Founder')
        ->and($person->fresh()->company_id)->toBeNull();

    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'company' => ['action' => 'none']]]])->assertOk()
        ->assertJsonPath('data.0.status', 'applied');
    expect($person->fresh()->company_id)->toBeNull()
        ->and(writtenTargets($person))->toBe(['linkedin', 'job_title']);
});

it('never refills a field a member cleared', function (): void {
    $employer = 'https://www.linkedin.com/company/birch';
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $person->company()->associate(Company::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Birch Group', 'custom_attributes' => ['linkedin' => [$employer]],
    ]))->save();
    $profile = ['firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyLinkedinUrl' => $employer]]];
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', $profile)
        ->push(linkedInProfile('nora', $profile), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichOnPage($person);
    expect(enrichedTitle($person))->toBe('Founder')
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);

    resolve(UpdatePeople::class)->execute($this->user, $person->fresh(), ['custom_attributes' => ['job_title' => null]]);
    enrichOnPage($person);

    $row = enrichmentRow($person);
    expect(enrichedTitle($person))->toBeNull()
        ->and(writtenTargets($person))->toBe(['linkedin', 'job_title'])
        ->and($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->attempt)->toBe(1);
});

it('stores eleven profile fields and nothing else', function (): void {
    $person = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Founder at Birch Works', 'about' => 'Builds furniture.',
        'location' => ['parsed' => ['city' => 'Lisbon', 'state' => 'Lisboa', 'country' => 'Portugal']],
        'currentPosition' => [[
            'position' => 'Founder', 'companyName' => 'Birch Works', 'companyLinkedinUrl' => 'https://www.linkedin.com/company/birch',
            'startDate' => ['year' => 2021, 'month' => 'March'],
        ]],
        'connectionsCount' => 500, 'photo' => 'https://media.licdn.com/dms/image/nora.jpg',
        'emails' => ['found.profile@example.test'], 'phoneNumbers' => ['+351 900 000 000'],
    ], ['org_domain' => 'birch.test', 'work_email' => 'found.lead@example.test', 'phone' => '+351 911 111 111']);

    enrichOnPage($person);

    $row = enrichmentRow($person);
    expect(array_keys($row->profile))->toBe([
        'headline', 'about', 'city', 'region', 'country', 'employer', 'employer_url', 'employer_domain', 'job_start_date', 'seniority', 'connections',
    ])
        ->and($row->profile)->toMatchArray([
            'city' => 'Lisbon', 'employer' => 'Birch Works', 'employer_url' => 'https://www.linkedin.com/company/birch',
            'employer_domain' => 'birch.test', 'job_start_date' => '2021-03', 'connections' => 500,
        ])
        ->and(json_encode([$row->profile, $row->candidates, $row->written]))
        ->not->toContain('found.')
        ->not->toContain('+351')
        ->not->toContain('licdn')
        ->not->toContain('emails')
        ->not->toContain('phone');
});

it('resets the company choice when the member switches profiles', function (): void {
    $person = companyChoicePerson($this->user, $this->workspace);

    enrichOnPage($person)->fillForm(['candidate' => '0'])->fillForm(['company' => 'link'])->fillForm(['candidate' => '1'])
        ->assertSchemaStateSet(['company' => 'none'], 'mountedActionSchema0')
        ->callMountedAction()->assertHasNoActionErrors();

    expect(Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Oak Works')->exists())->toBeFalse()
        ->and($person->fresh()->company_id)->toBeNull()
        ->and(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/second'])
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
});

it('refuses a company choice the chosen profile does not offer', function (): void {
    $person = companyChoicePerson($this->user, $this->workspace);

    enrichOnPage($person)->fillForm(['candidate' => '1', 'company' => 'link'])->callMountedAction()->assertHasActionErrors(['company']);

    expect(Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Oak Works')->exists())->toBeFalse()
        ->and(savedLinkedIn($person))->toBeEmpty()
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Review);
});

it('says nothing new was saved when this click wrote nothing', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['companyName' => 'Birch Works']],
    ]);
    $page = enrichOnPage($person);
    expect(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Review);

    $page->fillForm(['candidate' => '0', 'company' => 'none'])->callMountedAction()
        ->assertNotified(__('enrichment::enrichment.unchanged'));

    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied)
        ->and($person->fresh()->company_id)->toBeNull();
});

it('saves the details that pass on the record page and keeps the rest waiting', function (): void {
    $title = $this->person->customAttributes()->where('code', 'job_title')->firstOrFail();
    $title->update(['settings' => [...$title->settings->toArray(), 'unique_per_entity_type' => true]]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Ella', 'lastName' => 'Stone', 'currentPosition' => [['position' => 'Director']],
    ]);
    $page = enrichOnPage($person);

    $page->fillForm(['candidate' => '0'])->callMountedAction()->assertNotified(__('enrichment::enrichment.invalid'));

    expect(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichedTitle($person))->toBeNull()
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Review)
        ->and(enrichmentRow($person)->error)->toBe('invalid');
});

it('saves the link by itself when a title it would save breaks a rule', function (): void {
    $title = $this->person->customAttributes()->where('code', 'job_title')->firstOrFail();
    $title->update(['settings' => [...$title->settings->toArray(), 'unique_per_entity_type' => true]]);
    $person = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Director']],
    ], ['org_domain' => 'birch.test']);

    enrichOnPage($person);

    expect(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichedTitle($person))->toBeNull()
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Review);
});

it('refuses a photo it cannot trust', function (string $photo, int $status, string $body, array $headers, int $sent): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $content = match ($body) {
        'jpeg' => profilePhoto(),
        'oversized' => str_pad(profilePhoto(), 1_048_577, "\0"),
        'gif' => profilePhoto('nora.gif'),
        default => $body,
    };
    $http = linkedInPhotoMatch(function (Request $request, array $options) use ($body, $content, $status, $headers): PromiseInterface {
        if ($body === 'streamed past the cap') {
            ($options['progress'] ?? static fn (): null => null)(1_048_577, 0, 0, 0);

            return Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']);
        }

        if ($body === 'chunked past the cap') {
            ($options['progress'] ?? static fn (): null => null)(0, 1_048_577, 0, 0);

            return Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']);
        }

        return str_ends_with($request->url(), 'moved.jpg')
            ? Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg'])
            : Http::response($content, $status, $headers);
    }, ['photo' => $photo]);

    enrichOnPage($person);

    expect(Media::query()->count())->toBe(0)
        ->and(photoRequests($http))->toHaveCount($sent)
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
})->with([
    'another host' => ['https://photos.example.test/nora.jpg', 200, 'jpeg', ['Content-Type' => 'image/jpeg'], 0],
    'a redirect' => ['https://media.licdn.com/dms/image/nora.jpg', 302, '', ['Location' => 'https://media.licdn.com/dms/image/moved.jpg'], 1],
    '1 MB plus one byte' => ['https://media.licdn.com/dms/image/nora.jpg', 200, 'oversized', ['Content-Type' => 'image/jpeg'], 1],
    'a stream that passes 1 MB' => ['https://media.licdn.com/dms/image/nora.jpg', 200, 'streamed past the cap', [], 0],
    'a chunked stream with no declared size that passes 1 MB' => ['https://media.licdn.com/dms/image/nora.jpg', 200, 'chunked past the cap', [], 0],
    'a GIF' => ['https://media.licdn.com/dms/image/nora.jpg', 200, 'gif', ['Content-Type' => 'image/gif'], 1],
    'HTML sent as image/jpeg' => ['https://media.licdn.com/dms/image/nora.jpg', 200, '<html><body>Nora</body></html>', ['Content-Type' => 'image/jpeg'], 1],
]);

it('saves the other fields when the photo fails', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora.reyes@example.test', 'nora.reyes@example.test');
    $http = linkedInPhotoMatch(Http::failedConnection());

    enrichOnPage($person);

    $row = enrichmentRow($person);
    expect(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and($person->fresh()->name)->toBe('Nora Reyes')
        ->and(writtenTargets($person))->toBe(['linkedin', 'name'])
        ->and($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->error)->toBeNull()
        ->and(photoRequests($http))->toHaveCount(1)
        ->and(Media::query()->count())->toBe(0);
});

it('serves the avatar as a private day-long cache', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInPhotoMatch(Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']));

    enrichOnPage($person);

    $avatar = $person->fresh()->getFirstMedia(MediaCollection::Avatar->value);
    $row = enrichmentRow($person);
    expect(writtenTargets($person))->toBe(['linkedin', 'photo'])
        ->and($row->written[1])->toMatchArray(['before' => null, 'after' => $avatar->uuid, 'rule' => 'full_name'])
        ->and($avatar->workspace_id)->toBe($person->workspace_id)
        ->and(json_encode($row->only(['candidates', 'profile', 'written'])))->not->toContain('licdn');

    $this->get($person->fresh()->getFilamentAvatarUrl())->assertOk()
        ->assertHeader('Cache-Control', 'immutable, max-age=86400, private')
        ->assertHeader('Content-Type', 'image/jpeg');
});

it('keeps an avatar the person already has', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $own = $person->addMedia(UploadedFile::fake()->image('own.jpg'))->withAttributes(['workspace_id' => $person->workspace_id])
        ->toMediaCollection(MediaCollection::Avatar->value);
    $http = linkedInPhotoMatch(Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']));

    enrichOnPage($person);

    expect($person->fresh()->getFirstMedia(MediaCollection::Avatar->value)->uuid)->toBe($own->uuid)
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(photoRequests($http))->toBeEmpty();
});

it('stores the photo of a name search match only when a member applies it', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora.reyes@birch.test', 'Nora Reyes');
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg'])]);
    resolveHostsTo(['93.184.216.34']);
    linkedInSearchCalls()->push(linkedInResults('https://www.linkedin.com/in/nora'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('nora', [
            'firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg',
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichOnPage($person);

    $id = enrichmentRow($person)->id;
    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Review)
        ->and(photoRequests($http))->toBeEmpty()
        ->and(Media::query()->count())->toBe(0);

    enrichmentOverApi($this->user);
    $this->getJson("/api/v1/enrichments/{$id}")->assertOk()->assertDontSee('licdn');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id]]])->assertOk()
        ->assertJsonPath('data.0.status', 'applied')
        ->assertJsonPath('data.0.written', ['linkedin', 'photo']);

    expect($person->fresh()->getFirstMedia(MediaCollection::Avatar->value)->uuid)->toBe(enrichmentRow($person)->written[1]['after'])
        ->and(enrichmentRow($person)->written[1]['rule'])->toBe('review')
        ->and(photoRequests($http))->toHaveCount(1);
});

it('leaves a failed photo out of the apply receipt', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora.reyes@birch.test', 'Nora Reyes');
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => Http::failedConnection()]);
    resolveHostsTo(['93.184.216.34']);
    linkedInSearchCalls()->push(linkedInResults('https://www.linkedin.com/in/nora'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('nora', [
            'firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg',
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichOnPage($person);
    enrichmentOverApi($this->user);
    $written = $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => enrichmentRow($person)->id]]])->assertOk()
        ->assertJsonPath('data.0.status', 'applied')
        ->json('data.0.written');

    expect($written)->toBe(['linkedin'])
        ->and($written)->not->toContain('photo')
        ->and(photoRequests($http))->toHaveCount(1)
        ->and(Media::query()->count())->toBe(0);
});

it('names a stored photo by its content and not by its header', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInPhotoMatch(Http::response(profilePhoto(), 200, ['Content-Type' => 'image/png']));

    enrichOnPage($person);

    expect($person->fresh()->getFirstMedia(MediaCollection::Avatar->value))
        ->file_name->toBe('avatar.jpg')
        ->mime_type->toBe('image/jpeg');
});

it('drops a photo the image library cannot read and offers it again', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $element = ['firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg'];
    $downloads = 0;
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => function () use (&$downloads): PromiseInterface {
        return Http::response(++$downloads === 1 ? "\xFF\xD8\xFF\xE0".str_repeat('broken', 200) : profilePhoto(), 200, ['Content-Type' => 'image/jpeg']);
    }]);
    resolveHostsTo(['93.184.216.34']);
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', $element)
        ->push(linkedInProfile('nora', $element), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichOnPage($person);

    $row = enrichmentRow($person);
    expect(Media::query()->count())->toBe(0)
        ->and(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->error)->toBeNull();
    Exceptions::assertReportedCount(1);

    enrichmentOverApi($this->user);
    rerunEnrichment($person)->assertJsonPath('data.0.status', 'applied');

    expect(writtenTargets($person))->toBe(['linkedin', 'photo'])
        ->and($person->fresh()->getFirstMedia(MediaCollection::Avatar->value)->uuid)->toBe(enrichmentRow($person)->written[1]['after'])
        ->and($downloads)->toBe(2);
});

it('queues each photo of a batch apply instead of downloading it in the request', function (): void {
    Storage::fake('local');
    Queue::fake([StoreEnrichedPhoto::class]);
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg'])]);
    resolveHostsTo(['93.184.216.34']);
    $calls = $http->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'nora', ['photo' => 'https://media.licdn.com/dms/image/nora.jpg']);
    linkedInMatch($calls, 'ella', ['photo' => 'https://media.licdn.com/dms/image/ella.jpg']);
    $people = [enrichablePerson($this->user, 'sam@example.test'), enrichablePerson($this->user, 'lee@example.test', 'Lee Park')];
    foreach ($people as $person) {
        enrichOnPage($person);
    }

    enrichmentOverApi($this->user);
    $this->postJson('/api/v1/enrichments/apply', ['items' => array_map(fn (People $person): array => ['id' => enrichmentRow($person)->id], $people)])
        ->assertOk()
        ->assertJsonPath('data.0.written', ['linkedin', 'photo'])
        ->assertJsonPath('data.1.written', ['linkedin', 'photo']);

    Queue::assertPushed(StoreEnrichedPhoto::class, 2);
    expect(photoRequests($http))->toBeEmpty()
        ->and(Media::query()->count())->toBe(0)
        ->and(array_column(enrichmentRow($people[0])->written, 'after'))->toBe(['https://www.linkedin.com/in/nora', null]);
});

it('offers a photo again once its download has been lost for an hour', function (): void {
    Storage::fake('local');
    Queue::fake([StoreEnrichedPhoto::class]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $element = ['firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg'];
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', $element)
        ->push(linkedInProfile('nora', $element), 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(linkedInProfile('nora', $element), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichOnPage($person);
    $lost = enrichmentRow($person)->written[1];
    enrichmentOverApi($this->user);
    $this->travel(30)->minutes();
    rerunEnrichment($person);

    expect(enrichmentRow($person)->written[1])->toBe($lost);
    Queue::assertPushed(StoreEnrichedPhoto::class, 1);

    $this->travel(2)->hours();
    rerunEnrichment($person);

    $written = enrichmentRow($person)->written;
    expect(array_column($written, 'target'))->toBe(['linkedin', 'photo'])
        ->and($written[1]['candidate'])->not->toBe($lost['candidate'])
        ->and($written[1]['after'])->toBeNull();
    Queue::assertPushed(StoreEnrichedPhoto::class, 2);
});

it('deletes a photo whose entry was replaced while it downloaded', function (): void {
    Storage::fake('local');
    $queue = Queue::getFacadeRoot();
    Queue::fake([StoreEnrichedPhoto::class]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $element = ['firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg'];
    $downloads = 0;
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => function () use (&$downloads, $person): PromiseInterface {
        if (++$downloads === 1) {
            $this->travel(2)->hours();
            rerunEnrichment($person);
        }

        return Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']);
    }]);
    resolveHostsTo(['93.184.216.34']);
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', $element)
        ->push(linkedInProfile('nora', $element), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichOnPage($person);
    enrichmentOverApi($this->user);
    app()->call([Queue::pushed(StoreEnrichedPhoto::class)->sole(), 'handle']);

    $replaced = Queue::pushed(StoreEnrichedPhoto::class)->last();
    expect(Media::query()->count())->toBe(0)
        ->and(enrichmentRow($person)->written[1]['after'])->toBeNull()
        ->and(Queue::pushed(StoreEnrichedPhoto::class))->toHaveCount(2);

    Queue::swap($queue);
    dispatch_sync($replaced);

    expect($person->fresh()->getFirstMedia(MediaCollection::Avatar->value)->uuid)->toBe(enrichmentRow($person)->written[1]['after'])
        ->and($downloads)->toBe(2);
});
