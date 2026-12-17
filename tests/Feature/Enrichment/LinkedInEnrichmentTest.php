<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Filament\EnrichAction;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;

mutates(
    EnrichAction::class,
    EnrichmentUsage::class,
    HandleEnrichment::class,
    LookUpEnrichment::class,
    PeopleLinkedIn::class,
    RunQueuedEnrichmentsCommand::class,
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

it('lets another member save a match', function (): void {
    $profile = 'https://www.linkedin.com/in/shared-profile';
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->push(linkedInHit('shared-profile'), 200, ['X-Treg-Cost-Micro' => '19800']);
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

it('stops on a miss, failure or restriction and charges no match', function (string $response, string $status): void {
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
    expect($this->usage->value('attempts'))->toBe(0);
})->with([
    'explicit misses' => ['empty', 'no_match'],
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
    linkedInSearchCalls()
        ->push(['status' => 200, 'elements' => [['linkedinUrl' => $profile]]], 200, ['X-Treg-Cost-Micro' => '4000'])
        ->pushStatus(451)
        ->push(['data' => ['data' => [['url' => 'https://linkedin.com/in/NORA?ref=email']]]], 200, ['X-Treg-Cost-Micro' => '19800'])
        ->push(['data' => ['data' => [['url' => $profile.'-reyes']]]], 200, ['X-Treg-Cost-Micro' => '19800']);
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
    linkedInEmailMiss(linkedinGateway()->fakeSequence('https://treg.to/call/*'))
        ->push(linkedInHit('nora', ['name' => 'Ella Reyes']), 200, ['X-Treg-Cost-Micro' => '39600']);
    $page = livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.evidence.name_conflict'))
        ->fillForm(['candidate' => '0']);
    $manual = ['https://www.linkedin.com/in/manual'];
    match ($change) {
        'revoked' => DB::table('linkedin_suppressions')->insert(['workspace_id' => $this->workspace->id, 'digest' => linkedInDigest('nora@example.test')]),
        'edited' => $this->person->update(['name' => 'Other Name']),
        'filled' => $this->person->update(['custom_attributes' => ['linkedin' => $manual]]),
    };
    $page->callMountedAction();
    if ($change !== 'filled') {
        $page->assertNotified(__('enrichment::enrichment.stale'));
    }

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
        $calls->push(linkedInHit($slug), 200, ['X-Treg-Cost-Micro' => '19800']);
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
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(0);
})->with([
    [['archive' => true]], [['archive_opt_out_at' => null]], [['platform_overflow' => true]], [['own_key_fallback' => null]],
    [['archive_opt_out_at' => 'not a date']], [['archive_opt_out_at' => '2099-02-01T00:00:00Z']],
    [['daily_cap_set_by_team' => null]], [['daily_cap_micro' => 0]], [['daily_cap_micro' => 100001]],
]);

it('stops on ambiguous email responses without widening the search and charges no match', function (string $failure): void {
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
    }]);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.failed'));
    $http->assertSentCount(2);
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(0)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(19800);
})->with(['upstream', 'ambiguous', 'contradiction', 'nested error', 'failed status', 'unpriced', 'timeout']);

it('stops before Standard when the remaining daily budget cannot cover it', function (): void {
    $http = linkedinGateway(['daily_cap_set_by_team' => 39599, 'daily_cap_micro' => 39599]);
    $http->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '0']);
    livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.budget'));
    $http->assertSentCount(2);
    expect(DB::table('linkedin_usage')->sole()->attempts)->toBe(1)
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Queued);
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
    $url = 'https://www.linkedin.com/in/nora';
    $http->fakeSequence('https://treg.to/call/*')->push(['data' => ['data' => [['url' => $url]]]], 200, ['X-Treg-Cost-Micro' => '19800']);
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
    $http->assertSentCount(2);
})->with(['email', 'suppressed']);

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
        ->callMountedAction()->assertNotified(__('enrichment::enrichment.stale'));
    $http->assertSentCount(2);
    expect(enrichmentRow($this->person)->error)->toBe('forbidden')
        ->and($this->usage->value('attempts'))->toBe(0);
});

it('accounts for excess charges and resets spending without resetting matches the next UTC day', function (): void {
    $this->travelTo('2026-12-16 23:59:00 UTC');
    $http = linkedinGateway(['daily_cap_set_by_team' => 20000, 'daily_cap_micro' => 20000]);
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '20400'])
        ->push(linkedInHit('sam'), 200, ['X-Treg-Cost-Micro' => '19800']);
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
        ->and(DB::table('enrichment_spend')->orderBy('day')->pluck('spent_micro', 'day')->all())->toBe(['2026-12-16' => 20400, '2026-12-17' => 19800]);
    $http->assertSentCount(5);
});

it('sends an idempotency key and adds nothing to the daily spend on a replay', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway();
    $replayed = ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true'];
    linkedInEmailMiss($http->fakeSequence('https://treg.to/call/*'))
        ->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '39600'])
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', ...$replayed])
        ->push(linkedInHit(), 200, $replayed);
    $run = fn (): Testable => livewire(ViewPeople::class, ['record' => $this->person->id])->mountAction(enrichPerson())->callMountedAction();

    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));
    expect(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(39600);
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Failed, 'candidates' => null]);
    $run()->assertMountedActionModalSee(__('enrichment::enrichment.save'));

    $keys = enrichmentCallKeys($http);
    expect($keys)->toHaveCount(4)->each->toMatch('/^[a-f0-9]{64}$/')
        ->and($keys->unique())->toHaveCount(2)
        ->and([$keys[2], $keys[3]])->toBe([$keys[0], $keys[1]])
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(39600);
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
    $http->fakeSequence('https://treg.to/call/*')
        ->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '19800'])
        ->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '19800']);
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
        ->and(enrichmentCallKeys($http)->unique())->toHaveCount(2);
});

it('lets another member run a lookup that failed when its requester lost access', function (): void {
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '19800']);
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
        ->and(enrichmentCallKeys($http))->toHaveCount(1);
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
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '19800']);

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
        ->callMountedAction()->assertMountedActionModalSee(__('enrichment::enrichment.budget'));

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

it('charges the allowance for a match and nothing for a miss', function (): void {
    $missed = enrichablePerson($this->user, 'sam@example.test');
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*')->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '19800']);
    linkedInEmailMiss(linkedInEmailMiss($calls))
        ->push(['status' => 200, 'elements' => []], 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty']);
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
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '19800']);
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
        ->and(DB::table('enrichment_spend')->where('day', '2026-12-17')->value('spent_micro'))->toBe(19800)
        ->and(enrichmentCallKeys($http))->toHaveCount(1);
});

it('expires a row nobody ran within 7 days and runs it again on request', function (): void {
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '19800']);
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
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*')->push(linkedInHit('sam'), 200, ['X-Treg-Cost-Micro' => '19800']);
    linkedInEmailMiss(linkedInEmailMiss($calls))
        ->push(['status' => 200, 'elements' => []], 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty']);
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
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->pushFailedConnection()
        ->push(linkedInHit('sam'), 200, ['X-Treg-Cost-Micro' => '19800']);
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
