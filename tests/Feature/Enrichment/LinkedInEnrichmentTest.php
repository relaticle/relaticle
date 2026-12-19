<?php

declare(strict_types=1);

use App\Actions\People\UpdatePeople;
use App\Enums\MediaCollection;
use App\Enums\WorkspaceRole;
use App\Features\EmailIntegration;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\Actions\RunEnrichments;
use Relaticle\Enrichment\Actions\StoreEnrichedImage;
use Relaticle\Enrichment\Actions\WriteEnrichedValues;
use Relaticle\Enrichment\Console\Commands\PruneEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Jobs\StoreEnrichedPhoto;
use Relaticle\Enrichment\Kinds\PeopleLinkedIn;
use Relaticle\Enrichment\TregClient;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

mutates(
    EnrichmentAccess::class,
    EnrichmentUsage::class,
    HandleEnrichment::class,
    LookUpEnrichment::class,
    PeopleLinkedIn::class,
    PruneEnrichmentsCommand::class,
    RequestEnrichments::class,
    RunEnrichments::class,
    RunQueuedEnrichmentsCommand::class,
    StoreEnrichedImage::class,
    StoreEnrichedPhoto::class,
    TregClient::class,
    WriteEnrichedValues::class,
);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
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

function linkedInMember(object $test, WorkspaceRole $role = WorkspaceRole::Member): User
{
    $member = User::factory()->create();
    $test->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($test->workspace);

    return $member;
}

it('offers no enrichment page, action, route or tool', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $page = Str::beforeLast(PeopleResource::getUrl('index', ['tenant' => $this->workspace]), '/').'/enrichment';

    expect(fn (): Route => app('router')->getRoutes()->match(HttpRequest::create($page)))->toThrow(NotFoundHttpException::class);
    foreach (['enrich', 'removeEnrichedData'] as $action) {
        livewire(ViewPeople::class, ['record' => $this->person->id])
            ->assertActionDoesNotExist(TestAction::make($action)->schemaComponent('quickActions', schema: 'infolist'));
        livewire(ViewCompany::class, ['record' => $company->id])
            ->assertActionDoesNotExist(TestAction::make($action)->schemaComponent('quickActions', schema: 'infolist'));
    }

    livewire(ViewPeople::class, ['record' => $this->person->id, 'isEmbedded' => true])
        ->assertSchemaComponentDoesNotExist('previewActions', 'content');

    $token = $this->user->createToken('enrichment', ['read', 'update']);
    $token->accessToken->update(['workspace_id' => $this->workspace->id]);
    Filament::setTenant(null);
    TenantContextService::setTenantId(null);
    auth()->forgetGuards();
    $this->withToken($token->plainTextToken);

    $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id]])->assertNotFound();
    $this->getJson('/api/v1/enrichments')->assertNotFound();
    $tools = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => ['per_page' => 100]])
        ->assertOk()->json('result.tools.*.name');

    expect($tools)->not->toBeEmpty()
        ->and(array_filter($tools, fn (string $name): bool => str_contains($name, 'enrichment')))->toBeEmpty();
});

it('saves the link of a matched profile and keeps other attributes', function (): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder']],
    ], ['linkedin_url' => 'https://linkedin.com/in/NORA/?trk=email']);

    $result = enrichNow($this->person);

    expect($result['error'])->toBeNull()
        ->and($result['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(savedLinkedIn($this->person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichedTitle($this->person))->toBe('Director')
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('writes nothing for a field that fails its rule, and keeps no candidate', function (): void {
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
    ]);

    enrichNow($person);

    $row = enrichmentRow($person);
    expect($row->status)->toBe(EnrichmentStatus::Applied)
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichedTitle($person))->toBeNull()
        ->and($person->fresh()->company_id)->toBeNull()
        ->and($row->getAttributes())->not->toHaveKey('candidates');
});

it('never links a person to a company it would create', function (): void {
    $person = enrichablePerson($this->user, 'nora.reyes@example.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes',
        'currentPosition' => [['companyName' => 'Birch Works', 'companyLinkedinUrl' => 'https://www.linkedin.com/company/birch-works']],
    ], ['org_domain' => 'birch-works.test']);

    enrichNow($person);

    expect(Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Birch Works')->exists())->toBeFalse()
        ->and($person->fresh()->company_id)->toBeNull()
        ->and(writtenTargets($person))->not->toContain('company')
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
});

it('never searches by name', function (): void {
    $http = linkedinGateway();
    linkedInAddressMisses($http->fakeSequence('https://treg.to/call/*'));
    $this->person->company()->associate(Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch Works']))->save();

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::NoMatch)
        ->and(array_column(enrichmentCallLog($http), 0))->toBe([
            'getleadsio.people.enrich.from_email', 'descovo.people.identity.resolve', 'descovo.people.identity.resolve',
        ]);

    $unreachable = enrichablePerson($this->user, 'info@example.test', 'Ella Stone');
    $unreachable->company()->associate($this->person->company)->save();

    expect(enrichNow($unreachable))->toMatchArray(['row' => null, 'error' => 'not_eligible'])
        ->and(DB::table('enrichments')->where('record_id', $unreachable->id)->exists())->toBeFalse()
        ->and(enrichmentCalls($http))->toHaveCount(3);
});

it('skips each shared address, keeps every individual one and honors an opt-out on any address', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['sales@example.test', 'invoices@example.test', 'helpdesk@example.test', 'Nora@example.test', 'other@example.test']]]);
    $http = linkedinGateway();
    linkedInAddressMisses(linkedInAddressMisses($http->fakeSequence('https://treg.to/call/*')));
    $asked = fn (): array => array_values(array_unique(array_map(
        fn (array $call): string => $call[1]['email'] ?? $call[1]['items'][0]['email'],
        enrichmentCallLog($http),
    )));

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($asked())->toBe(['nora@example.test', 'other@example.test']);

    DB::table('linkedin_suppressions')->insert(['workspace_id' => $this->workspace->id, 'digest' => linkedInDigest('other@example.test')]);

    expect(enrichNow($this->person)['error'])->toBe('not_eligible')
        ->and(enrichmentCalls($http))->toHaveCount(6)
        ->and($this->usage->value('attempts'))->toBe(0);
});

it('still finds a profile by email when the employer link is unusable', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/acme_inc']],
    ]);
    $this->person->company()->associate($company)->save();
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(savedLinkedIn($this->person))->toBe(['https://www.linkedin.com/in/nora']);
});

it('refuses a lookup outside the configured pilot', function (array $settings): void {
    config($settings);

    expect(fn (): array => enrichNow($this->person))->toThrow(HttpException::class)
        ->and(DB::table('enrichments')->count())->toBe(0);
})->with([
    'no allowance' => [['enrichment.allowance' => 0]],
    'not live' => [['enrichment.live' => false]],
]);

it('offers access only with an explicit opt-in and complete provider settings', function (): void {
    $offered = fn (): bool => EnrichmentAccess::offered($this->user, $this->workspace->id);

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

it('holds a lookup once the month\'s attempts reach a lowered allowance', function (): void {
    $this->usage->insert([
        'workspace_id' => $this->workspace->id,
        'month' => today('UTC')->startOfMonth()->toDateString(),
        'spend_day' => today('UTC')->toDateString(),
        'attempts' => 3,
    ]);
    config(['enrichment.allowance' => 3]);

    expect(enrichNow($this->person)['error'])->toBe('allowance')
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Expired)
        ->and(enrichmentRow($this->person)->error)->toBe('allowance')
        ->and($this->usage->value('attempts'))->toBe(3);

    config(['enrichment.allowance' => 4]);
    Queue::fake();

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Queued);
});

it('refuses the run when another lookup takes the last attempt after the request', function (): void {
    config(['enrichment.allowance' => 3]);
    $this->usage->insert([
        'workspace_id' => $this->workspace->id,
        'month' => today('UTC')->startOfMonth()->toDateString(),
        'spend_day' => today('UTC')->toDateString(),
        'attempts' => 2,
    ]);
    linkedinGateway();
    $row = requestEnrichment($this->person)['row'];
    $this->usage->update(['attempts' => 3]);

    expect(runEnrichments([$row->id])[0]['error'])->toBe('allowance')
        ->and(enrichmentRow($this->person)->error)->toBe('allowance')
        ->and($this->usage->value('attempts'))->toBe(3);
});

it('keeps the lookup away from viewers', function (): void {
    $viewer = linkedInMember($this, WorkspaceRole::Viewer);

    expect(fn (): array => enrichNow($this->person, $viewer))->toThrow(HttpException::class)
        ->and(DB::table('enrichments')->count())->toBe(0);
});

it('rechecks the member’s current membership before starting a lookup', function (): void {
    $editor = linkedInMember($this);
    $row = requestEnrichment($this->person, $editor)['row'];
    $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);

    expect(fn (): array => runEnrichments([$row->id], $editor))->toThrow(HttpException::class)
        ->and($this->usage->value('attempts'))->toBeNull();
});

it('stops on a miss, failure or restriction and charges no match', function (string $response, string $status): void {
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    match ($response) {
        'empty' => linkedInAddressMisses($calls),
        'timeout' => $calls->pushFailedConnection(),
        'restricted' => $calls->pushStatus(451),
        default => linkedInEmailMiss($calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
            ->push(['data' => ['data' => [['url' => $response]]]], 200, ['X-Treg-Cost-Micro' => '2000'])),
    };

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::from($status))
        ->and($this->usage->value('attempts'))->toBe(0);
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

it('blocks the same opted-out address on a different record without charging again', function (): void {
    linkedinGateway()->fakeSequence('https://treg.to/call/*')->pushStatus(451);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Restricted);

    $other = enrichablePerson($this->user, 'nora@example.test');

    expect(enrichNow($other))->toMatchArray(['row' => null, 'error' => 'not_eligible'])
        ->and($this->usage->value('attempts'))->toBe(0);
});

it('blocks an opted-out profile without blocking the person', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*')
        ->push(linkedInLead(), 200, ['X-Treg-Cost-Micro' => '855'])
        ->pushStatus(451)
        ->push(linkedInLead('nora', ['linkedin_url' => 'https://linkedin.com/in/NORA?ref=email']), 200, ['X-Treg-Cost-Micro' => '855']), 'nora-reyes', ['firstName' => 'Nora', 'lastName' => 'Reyes']);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::NoMatch)
        ->and(enrichAgain($this->person)['row']->status)->toBe(EnrichmentStatus::NoMatch)
        ->and(enrichAgain($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(DB::table('linkedin_suppressions')->sole()->digest)->toBe(linkedInDigest('https://www.linkedin.com/in/nora'))
        ->and(array_column(enrichmentCallLog($http), 0))->toBe([
            'getleadsio.people.enrich.from_email', 'harvestapi.linkedin.user.profile.main',
            'getleadsio.people.enrich.from_email',
            'getleadsio.people.enrich.from_email', 'harvestapi.linkedin.user.profile.main',
        ]);
});

it('blocks a shared inbox', function (): void {
    $this->person->update(['custom_attributes' => ['emails' => ['sales@example.test']]]);

    expect(enrichNow($this->person))->toMatchArray(['row' => null, 'error' => 'not_eligible'])
        ->and($this->usage->value('attempts'))->toBeNull();
});

it('permits immediate retries and resets the allowance at UTC midnight', function (): void {
    $this->travelTo('2026-12-31 23:59:00 UTC');
    $this->usage->insert([
        'workspace_id' => $this->workspace->id, 'month' => '2026-12-01',
        'attempts' => 498, 'spend_day' => '2026-12-31',
    ]);
    $profile = ['firstName' => 'Nora', 'lastName' => 'Reyes'];
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', $profile)
        ->push(linkedInProfile('nora', $profile), 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(linkedInProfile('nora', $profile), 200, ['X-Treg-Cost-Micro' => '4000']);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and($this->usage->value('attempts'))->toBe(499)
        ->and(enrichAgain($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and($this->usage->value('attempts'))->toBe(500)
        ->and(enrichAgain($this->person)['error'])->toBe('allowance');

    $this->travel(1)->minute();

    expect(enrichAgain($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and($this->usage->where('month', '2027-01-01')->value('attempts'))->toBe(1);
});

it('honors prior opt-outs after application key rotation', function (): void {
    $http = linkedinGateway();
    $digest = linkedInDigest('nora@example.test');

    config([
        'app.previous_keys' => [str_repeat('b', 32), 'base64:'.base64_encode(Crypt::getKey())],
        'app.key' => 'base64:'.base64_encode(str_repeat('c', 32)),
    ]);
    $this->app->forgetInstance('encrypter');
    Crypt::clearResolvedInstance();
    DB::table('linkedin_suppressions')->insert(['workspace_id' => $this->workspace->id, 'digest' => $digest]);

    expect(linkedInDigest('nora@example.test'))->not->toBe($digest)
        ->and(enrichNow($this->person))->toMatchArray(['row' => null, 'error' => 'not_eligible']);
    $http->assertNothingSent();
});

it('saves nothing from a native Lite hit when the profile is gone, without HTTP telemetry', function (): void {
    Event::fake([RequestSending::class]);
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(['data' => ['data' => [[
            'name' => 'Nora Reyes', 'url' => 'https://linkedin.com/in/NORA/?ref=lookup',
            'current_job' => ['company_name' => 'Birch Works', 'title' => 'Designer', 'is_current' => true],
            'photo' => 'https://photos.example.test/private.jpg',
        ]]]], 200, ['X-Treg-Cost-Micro' => '19800'])
        ->push(['status' => 404, 'element' => null, 'error' => 'Profile not found'], 200, ['X-Treg-Cost-Micro' => '4000']);

    $row = enrichNow($this->person)['row'];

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
    expect($row->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($row->written)->toBeNull()
        ->and($row->profile)->toBeNull()
        ->and(savedLinkedIn($this->person))->toBeEmpty()
        ->and($this->usage->value('attempts'))->toBe(0)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(23800);
});

it('sends no inputs and spends no quota if gateway controls are not confirmed', function (array $settings): void {
    $http = linkedinGateway($settings);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Failed);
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

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Failed);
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

    $row = enrichNow($this->person)['row'];

    $http->assertSentCount(3);
    expect($row->status)->toBe(EnrichmentStatus::Queued)
        ->and($row->error)->toBe('budget')
        ->and(DB::table('linkedin_usage')->sole()->attempts)->toBe(1);
});

it('persists a gateway opt-out with or without a charge header', function (int $status, array $body, ?string $charged = null): void {
    $http = linkedinGateway();
    Crypt::previousKeys([str_repeat('b', 32)]);
    $http->fakeSequence('https://treg.to/call/*')->push($body, $status, $charged === null ? [] : ['X-Treg-Cost-Micro' => $charged]);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Restricted)
        ->and(enrichNow($this->person)['error'])->toBe('restricted')
        ->and(DB::table('linkedin_suppressions')->sole()->digest)->toBe(linkedInDigest('nora@example.test'))
        ->and(enrichmentRow($this->person)->cost_micro)->toBe((int) $charged)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe($charged === null ? 855 : (int) $charged);
    $http->assertSentCount(2);
})->with([
    [451, ['error' => 'opted_out']], [200, ['status' => 451]], [200, ['data' => ['status' => 451]]],
    'charged' => [451, ['error' => 'opted_out'], '300'],
]);

it('stops before another provider receives data after the member loses access', function (): void {
    $http = linkedinGateway();
    $editor = linkedInMember($this);
    $http->fake(['https://treg.to/call/*' => function () use ($editor): mixed {
        $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);

        return Http::response(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']);
    }]);

    enrichNow($this->person, $editor);

    $http->assertSentCount(2);
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed)
        ->and(enrichmentRow($this->person)->error)->toBe('forbidden')
        ->and($this->usage->value('attempts'))->toBe(0);
});

it('accounts for excess charges and resets spending without resetting matches the next UTC day', function (): void {
    $this->travelTo('2026-12-16 23:59:00 UTC');
    $http = linkedinGateway(['daily_cap_set_by_team' => 20000, 'daily_cap_micro' => 20000]);
    linkedInMatch($http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(), 200, ['X-Treg-Cost-Micro' => '20400']), 'sam', ['firstName' => 'Sam', 'lastName' => 'Thomas']);
    $second = enrichablePerson($this->user, 'ella@example.test', 'Ella Stone');
    $third = enrichablePerson($this->user, 'sam@example.test');

    expect(enrichNow($this->person)['row']->error)->toBe('budget')
        ->and(enrichNow($second)['row']->error)->toBe('budget')
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(20400)
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Queued)
        ->and(enrichmentRow($second)->status)->toBe(EnrichmentStatus::Queued);

    $this->travel(1)->minute();

    expect(enrichNow($third)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(DB::table('linkedin_usage')->sole()->attempts)->toBe(3)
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

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::NoMatch)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(43600);

    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Failed]);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::NoMatch);
    $keys = enrichmentCallKeys($http);
    expect($keys)->toHaveCount(8)->each->toMatch('/^[a-f0-9]{64}$/')
        ->and($keys->unique())->toHaveCount(4)
        ->and($keys->slice(4)->values()->all())->toBe($keys->take(4)->all())
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(43600);
});

it('returns a rate limited row to the queue', function (): void {
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(['error' => 'rate_limited', 'retry_after_s' => 30], 429);

    $row = enrichNow($this->person)['row'];

    $http->assertSentCount(2);
    expect($row->status)->toBe(EnrichmentStatus::Queued)
        ->and($row->error)->toBe('rate_limited')
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(0);
});

it('runs a missed lookup again with new keys after its inputs change', function (): void {
    $http = linkedinGateway();
    linkedInMatch(linkedInAddressMisses($http->fakeSequence('https://treg.to/call/*')), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::NoMatch);

    $this->person->update(['custom_attributes' => ['emails' => ['nora@birch.test']]]);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentCallKeys($http))->toHaveCount(5)
        ->and(enrichmentCallKeys($http)->unique())->toHaveCount(5)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('lets another member run a lookup that failed when its requester lost access', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    $editor = linkedInMember($this);
    $row = requestEnrichment($this->person, $editor)['row'];
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Queued]);
    $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);

    LookUpEnrichment::dispatch($row->id, $this->workspace->id);

    expect(enrichmentRow($this->person)->error)->toBe('forbidden');
    $http->assertNothingSent();

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentRow($this->person)->requested_by)->toBe($this->user->id)
        ->and(enrichmentCallKeys($http))->toHaveCount(2);
});

it('queues each lookup on the enrichment queue', function (): void {
    Queue::fake();
    $http = linkedinGateway();

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Queued);

    Queue::assertPushedOn('enrichment', LookUpEnrichment::class);
    $http->assertNothingSent();
});

it('counts the daily cap once for the install', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway(['daily_cap_set_by_team' => 80000, 'daily_cap_micro' => 80000]);
    $calls = linkedInEmailMiss($http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']))
        ->push(linkedInHit('nora', ['name' => 'Nora Reyes']), 200, ['X-Treg-Cost-Micro' => '39600'])
        ->push(linkedInProfile('nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']), 200, ['X-Treg-Cost-Micro' => '4000']);
    linkedInEmailMiss($calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']));

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(43600);

    $other = User::factory()->withWorkspace()->create();
    $this->actingAs($other);
    Filament::setTenant($other->currentWorkspace);
    TenantContextService::setTenantId($other->currentWorkspace->getKey());
    $person = People::factory()->recycle([$other, $other->currentWorkspace])->create([
        'name' => 'Sam Thomas', 'custom_attributes' => ['emails' => ['sam@example.test']],
    ]);

    expect(enrichNow($person, $other)['row']->error)->toBe('budget');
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

    expect(TregEndpoint::cases())->toHaveCount(6);
    foreach (TregEndpoint::cases() as $endpoint) {
        expect($send($endpoint->method(), $endpoint->url()))->toBe(204);
    }

    expect($send('GET', 'https://media.licdn.com/dms/image/nora.jpg'))->toBe(204)
        ->and(fn (): int => $send('GET', 'https://photos.example.test/nora.jpg'))->toThrow(StrayRequestException::class)
        ->and(fn (): int => $send('POST', 'https://treg.to/call/serper.web.search'))->toThrow(StrayRequestException::class)
        ->and(fn (): int => $send('GET', 'https://treg.to/call/unknown.endpoint'))->toThrow(StrayRequestException::class)
        ->and(fn (): int => $send('POST', 'https://treg.to/call/unknown.endpoint'))->toThrow(StrayRequestException::class);
});

it('charges the allowance for a match and nothing for a miss', function (): void {
    $missed = enrichablePerson($this->user, 'sam@example.test');
    linkedInAddressMisses(linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']));

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(enrichNow($missed)['row']->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('queues a row the daily cap cannot pay and runs it the next day', function (): void {
    $this->travelTo('2026-12-16 12:00:00 UTC');
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    DB::table('enrichment_spend')->insert(['day' => '2026-12-16', 'spent_micro' => 100000]);

    expect(enrichNow($this->person)['row']->error)->toBe('budget');
    $this->artisan('enrichment:run')->assertSuccessful();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Queued)
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(enrichmentCallKeys($http))->toBeEmpty();

    $this->travelTo('2026-12-17 00:30:00 UTC');
    $this->artisan('enrichment:run')->assertSuccessful();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Applied)
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(DB::table('enrichment_spend')->where('day', '2026-12-17')->value('spent_micro'))->toBe(4855)
        ->and(enrichmentCallKeys($http))->toHaveCount(2);
});

it('returns a missed match to the month that reserved it', function (): void {
    $this->travelTo('2026-12-31 12:00:00 UTC');
    linkedInAddressMisses(linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'sam', ['firstName' => 'Sam', 'lastName' => 'Thomas']));
    DB::table('enrichment_spend')->insert(['day' => '2026-12-31', 'spent_micro' => 100000]);
    $january = enrichablePerson($this->user, 'sam@example.test');
    $matches = fn (): array => DB::table('linkedin_usage')->orderBy('month')->pluck('attempts', 'month')->all();

    expect(enrichNow($this->person)['row']->error)->toBe('budget')
        ->and($matches())->toBe(['2026-12-01' => 1]);

    $this->travelTo('2027-01-01 00:30:00 UTC');

    expect(enrichNow($january)['row']->status)->toBe(EnrichmentStatus::Applied);
    $this->artisan('enrichment:run')->assertSuccessful();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and(enrichmentRow($january)->status)->toBe(EnrichmentStatus::Applied)
        ->and($matches())->toBe(['2026-12-01' => 0, '2027-01-01' => 1]);
});

it('says the allowance is spent when a failed row cannot reserve a match', function (): void {
    config(['enrichment.allowance' => 1]);
    $other = enrichablePerson($this->user, 'sam@example.test');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*')->pushFailedConnection(), 'sam', ['firstName' => 'Sam', 'lastName' => 'Thomas']);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Failed);

    $row = requestEnrichment($this->person)['row'];

    expect(enrichNow($other)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(runEnrichments([$row->id])[0]['error'])->toBe('allowance')
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed)
        ->and(enrichmentRow($this->person)->error)->toBe('allowance')
        ->and($this->usage->value('attempts'))->toBe(1);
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

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentCallLog($http))->toBe([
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
    linkedInMatch(linkedInAddressMisses($http->fakeSequence('https://treg.to/call/*')), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes'], ['linkedin_url' => 'https://uk.linkedin.com/in/Nora/en?trk=lead'], 'Nora@Birch.test');

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentCallLog($http))->toBe([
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

    $row = enrichNow($this->person)['row'];

    expect(enrichmentCallLog($http))->toBe([['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => 'https://www.linkedin.com/in/nora']]])
        ->and($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->written)->toBeNull()
        ->and($typed)->not->toBeEmpty()
        ->and(savedLinkedIn($this->person))->toBe($typed)
        ->and(enrichedTitle($this->person))->toBe('Director')
        ->and(Company::query()->withoutGlobalScope(WorkspaceScope::class)->where('name', 'Birch Works')->exists())->toBeFalse()
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('tells the member when a lookup stopped at its cost ceiling', function (): void {
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '19800']);

    $row = enrichNow($this->person)['row'];

    expect($row->status)->toBe(EnrichmentStatus::Failed)
        ->and($row->error)->toBe('ceiling')
        ->and(enrichmentCalls($http))->toHaveCount(2)
        ->and($this->usage->value('attempts'))->toBe(0);
});

it('saves the link and name on a name match and writes nothing on a conflict', function (): void {
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    linkedInMatch($calls, 'ella', ['firstName' => 'Ella', 'lastName' => 'Stone']);
    $address = enrichablePerson($this->user, 'nora.reyes@example.test', 'nora.reyes@example.test');
    $other = enrichablePerson($this->user, 'sam@example.test');

    enrichNow($address);
    enrichNow($other);

    expect(savedLinkedIn($address))->toBe(['https://www.linkedin.com/in/nora'])
        ->and($address->fresh()->name)->toBe('Nora Reyes')
        ->and(writtenTargets($address))->toBe(['linkedin', 'name'])
        ->and(array_column(enrichmentRow($address)->written, 'rule'))->toBe(['address', 'address'])
        ->and(enrichmentRow($address)->status)->toBe(EnrichmentStatus::Applied)
        ->and(savedLinkedIn($other))->toBeEmpty()
        ->and($other->fresh()->name)->toBe('Sam Thomas')
        ->and(enrichmentRow($other)->written)->toBeNull()
        ->and(enrichmentRow($other)->profile)->toBeNull()
        ->and(enrichmentRow($other)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('counts no match for a profile it cannot confirm and looks the person up again once an address is added', function (): void {
    $http = linkedinGateway();
    $http->fake([
        'https://treg.to/call/'.TregEndpoint::GetLeadsPerson->value.'*' => function (Request $request): PromiseInterface {
            $email = $request->data()['items'][0]['email'];

            return Http::response(linkedInLead($email === 'sam@example.test' ? 'ella' : 'sam-thomas', [], $email), 200, ['X-Treg-Cost-Micro' => '855']);
        },
        'https://treg.to/call/'.TregEndpoint::HarvestProfile->value.'*' => fn (Request $request): PromiseInterface => str_contains($request->url(), 'ella')
            ? Http::response(linkedInProfile('ella', ['firstName' => 'Ella', 'lastName' => 'Stone']), 200, ['X-Treg-Cost-Micro' => '4000'])
            : Http::response(linkedInProfile('sam-thomas', ['firstName' => 'Sam', 'lastName' => 'Thomas']), 200, ['X-Treg-Cost-Micro' => '4000']),
    ]);
    $sam = enrichablePerson($this->user, 'sam@example.test');

    $missed = enrichNow($sam)['row'];

    expect($missed->status)->toBe(EnrichmentStatus::NoMatch)
        ->and($missed->profile)->toBeNull()
        ->and($missed->written)->toBeNull()
        ->and($missed->reserved_month)->toBeNull()
        ->and($this->usage->value('attempts'))->toBe(0);

    resolve(UpdatePeople::class)->execute($this->user, $sam->fresh(), ['custom_attributes' => ['emails' => ['sam@example.test', 'sam.thomas@birch.test']]]);

    expect(enrichNow($sam)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentRow($sam)->id)->toBe($missed->id)
        ->and(savedLinkedIn($sam))->toBe(['https://www.linkedin.com/in/sam-thomas'])
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(array_column(enrichmentCallLog($http), 0))->toBe([
            'getleadsio.people.enrich.from_email', 'harvestapi.linkedin.user.profile.main',
            'getleadsio.people.enrich.from_email', 'harvestapi.linkedin.user.profile.main',
        ])
        ->and(enrichmentCallLog($http)[2][1])->toBe(['items' => [['email' => 'sam.thomas@birch.test']]])
        ->and(enrichmentCallKeys($http)->unique())->toHaveCount(4);
});

it('accepts a last name of four letters before the @ and not three', function (string $email, string $last, array $saved): void {
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'eleanor', ['firstName' => 'Eleanor', 'lastName' => $last]);
    $person = enrichablePerson($this->user, $email, "Ella {$last}");

    enrichNow($person);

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

    enrichNow($person);

    expect(enrichedTitle($person))->toBe($title)
        ->and(in_array('job_title', writtenTargets($person), true))->toBe($title !== null)
        ->and(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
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

    enrichNow($person);

    expect($person->fresh()->name)->toBe($after)
        ->and(writtenTargets($person))->toBe($targets);
})->with([
    'an address' => ['nora.reyes@example.test', 'Nora Reyes', ['linkedin', 'name']],
    'a name' => ['Nora R', 'Nora R', ['linkedin']],
]);

it('never links a matching company from another workspace', function (): void {
    Feature::deactivate(EmailIntegration::class);
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    resolve(CurrentWorkspace::class)->within($otherUser->currentWorkspace, function () use ($otherUser): void {
        Company::factory()->recycle([$otherUser, $otherUser->currentWorkspace])->create([
            'name' => 'Birch Group',
            'custom_attributes' => [
                'domains' => ['birch.test'],
                'linkedin' => ['https://www.linkedin.com/company/birch'],
            ],
        ]);
    });
    $person = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora',
        'lastName' => 'Reyes',
        'currentPosition' => [[
            'position' => 'Founder',
            'companyName' => 'Birch Works',
            'companyLinkedinUrl' => 'https://www.linkedin.com/company/birch',
        ]],
    ], ['org_domain' => 'birch.test']);

    enrichNow($person);

    expect($person->fresh()->company_id)->toBeNull()
        ->and(in_array('company', writtenTargets($person), true))->toBeFalse()
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
});

it('links a company on an exact match and never on a name alone', function (string $email, array $company, array $position, array $lead, bool $linked): void {
    Feature::deactivate(EmailIntegration::class);
    $birch = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch Group', ...$company]);
    $person = enrichablePerson($this->user, $email, 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works', ...$position]],
    ], $lead);

    enrichNow($person);

    expect($person->fresh()->company_id)->toBe($linked ? $birch->id : null)
        ->and(in_array('company', writtenTargets($person), true))->toBe($linked)
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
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

    enrichNow($person);

    expect(enrichedTitle($person))->toBe('Advisor')
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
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

    enrichNow($person);
    expect(enrichedTitle($person))->toBe('Founder')
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);

    resolve(UpdatePeople::class)->execute($this->user, $person->fresh(), ['custom_attributes' => ['job_title' => null]]);
    enrichAgain($person);

    $row = enrichmentRow($person);
    expect(enrichedTitle($person))->toBeNull()
        ->and(writtenTargets($person))->toBe(['linkedin', 'job_title'])
        ->and($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->attempt)->toBe(1);
});

it('never fills a job title or company a member cleared before any lookup', function (): void {
    Feature::deactivate(EmailIntegration::class);
    $birch = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch Group', 'custom_attributes' => ['domains' => ['birch.test']]]);
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    $lookUp = function (People $person) use ($calls): void {
        linkedInMatch($calls, 'nora', [
            'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
        ], ['org_domain' => 'birch.test']);
        enrichNow($person);
    };
    $untouched = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    $lookUp($untouched);
    expect(enrichedTitle($untouched))->toBe('Founder')
        ->and($untouched->fresh()->company_id)->toBe($birch->id);

    $cleared = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    resolve(UpdatePeople::class)->execute($this->user, $cleared->fresh(), ['company_id' => $birch->id, 'custom_attributes' => ['job_title' => 'Director']]);
    resolve(UpdatePeople::class)->execute($this->user, $cleared->fresh(), ['company_id' => null, 'custom_attributes' => ['job_title' => null]]);
    $lookUp($cleared);

    expect(enrichedTitle($cleared))->toBeNull()
        ->and($cleared->fresh()->company_id)->toBeNull()
        ->and(writtenTargets($cleared))->toBe(['linkedin'])
        ->and(enrichmentRow($cleared)->status)->toBe(EnrichmentStatus::Applied);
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

    enrichNow($person);

    $row = enrichmentRow($person);
    expect(array_keys($row->profile))->toBe([
        'headline', 'about', 'city', 'region', 'country', 'employer', 'employer_url', 'employer_domain', 'job_start_date', 'seniority', 'connections',
    ])
        ->and($row->profile)->toMatchArray([
            'city' => 'Lisbon', 'employer' => 'Birch Works', 'employer_url' => 'https://www.linkedin.com/company/birch',
            'employer_domain' => 'birch.test', 'job_start_date' => '2021-03', 'connections' => 500,
        ])
        ->and(json_encode([$row->profile, $row->written]))
        ->not->toContain('found.')
        ->not->toContain('+351')
        ->not->toContain('licdn')
        ->not->toContain('emails')
        ->not->toContain('phone');
});

it('saves the link by itself when a title it would save breaks a rule', function (): void {
    $title = $this->person->customAttributes()->where('code', 'job_title')->firstOrFail();
    $title->update(['settings' => [...$title->settings->toArray(), 'unique_per_entity_type' => true]]);
    $person = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Director']],
    ], ['org_domain' => 'birch.test']);

    enrichNow($person);

    expect(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichedTitle($person))->toBeNull()
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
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
    $http->fake(['https://photos.example.test/*' => Http::response($content, $status, $headers)]);

    enrichNow($person);

    expect(Media::query()->count())->toBe(0)
        ->and(photoRequests($http))->toHaveCount($sent)
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
})->with([
    'another host' => ['https://photos.example.test/nora.jpg', 200, 'jpeg', ['Content-Type' => 'image/jpeg'], 0],
    'a URL with a password component' => ['https://:secret@media.licdn.com/dms/image/nora.jpg', 200, 'jpeg', ['Content-Type' => 'image/jpeg'], 0],
    'a URL with control characters' => ["https://media.licdn.com/dms/image/nora.jpg\r\nX-Test: 1", 200, 'jpeg', ['Content-Type' => 'image/jpeg'], 0],
    'a URL with no path' => ['https://media.licdn.com', 200, 'jpeg', ['Content-Type' => 'image/jpeg'], 0],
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

    enrichNow($person);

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

    enrichNow($person);

    $avatar = $person->fresh()->getFirstMedia(MediaCollection::Avatar->value);
    $row = enrichmentRow($person);
    expect(writtenTargets($person))->toBe(['linkedin', 'photo'])
        ->and($row->written[1])->toMatchArray(['before' => null, 'after' => $avatar->uuid, 'rule' => 'full_name'])
        ->and($avatar->workspace_id)->toBe($person->workspace_id)
        ->and(json_encode($row->only(['profile', 'written'])))->not->toContain('licdn');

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

    enrichNow($person);

    expect($person->fresh()->getFirstMedia(MediaCollection::Avatar->value)->uuid)->toBe($own->uuid)
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and(photoRequests($http))->toBeEmpty();
});

it('names a stored photo by its content and not by its header', function (): void {
    Storage::fake('local');
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    linkedInPhotoMatch(Http::response(profilePhoto(), 200, ['Content-Type' => 'image/png']));

    enrichNow($person);

    expect($person->fresh()->getFirstMedia(MediaCollection::Avatar->value))
        ->file_name->toBe('avatar.jpg')
        ->mime_type->toBe('image/jpeg');
});

it('drops a photo the image library cannot read and saves it on the next run', function (): void {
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

    enrichNow($person);

    $row = enrichmentRow($person);
    expect(Media::query()->count())->toBe(0)
        ->and(savedLinkedIn($person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(writtenTargets($person))->toBe(['linkedin'])
        ->and($row->status)->toBe(EnrichmentStatus::Applied)
        ->and($row->error)->toBeNull();
    Exceptions::assertReportedCount(1);

    expect(enrichAgain($person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(writtenTargets($person))->toBe(['linkedin', 'photo'])
        ->and($person->fresh()->getFirstMedia(MediaCollection::Avatar->value)->uuid)->toBe(enrichmentRow($person)->written[1]['after'])
        ->and($downloads)->toBe(2);
});

it('offers a photo again once its download has been lost for an hour', function (): void {
    Storage::fake('local');
    Queue::fake([StoreEnrichedPhoto::class, EnrichNewRecord::class]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $element = ['firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg'];
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', $element)
        ->push(linkedInProfile('nora', $element), 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(linkedInProfile('nora', $element), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichNow($person);
    $lost = enrichmentRow($person)->written[1];
    $this->travel(30)->minutes();
    enrichAgain($person);

    expect(enrichmentRow($person)->written[1])->toBe($lost);
    Queue::assertPushed(StoreEnrichedPhoto::class, 1);

    $this->travel(2)->hours();
    enrichAgain($person);

    $written = enrichmentRow($person)->written;
    expect(array_column($written, 'target'))->toBe(['linkedin', 'photo'])
        ->and($written[1]['candidate'])->not->toBe($lost['candidate'])
        ->and($written[1]['after'])->toBeNull();
    Queue::assertPushed(StoreEnrichedPhoto::class, 2);
});

it('deletes a photo whose entry was replaced while it downloaded', function (): void {
    Storage::fake('local');
    $queue = Queue::getFacadeRoot();
    Queue::fake([StoreEnrichedPhoto::class, EnrichNewRecord::class]);
    $person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $element = ['firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg'];
    $downloads = 0;
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => function () use (&$downloads, $person): PromiseInterface {
        if (++$downloads === 1) {
            $this->travel(2)->hours();
            enrichAgain($person, $this->user);
        }

        return Http::response(profilePhoto(), 200, ['Content-Type' => 'image/jpeg']);
    }]);
    resolveHostsTo(['93.184.216.34']);
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', $element)
        ->push(linkedInProfile('nora', $element), 200, ['X-Treg-Cost-Micro' => '4000']);

    enrichNow($person);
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

it('sends the same key and pays nothing again when a row runs after its worker died', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway();
    $http->fakeSequence('https://treg.to/call/*')
        ->push(linkedInLead(), 200, ['X-Treg-Cost-Micro' => '855'])
        ->pushResponse(fn (): never => throw new RuntimeException('worker died'))
        ->push(linkedInLead(), 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true'])
        ->push(linkedInProfile('nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']), 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true']);
    $keys = fn (string $endpoint): array => enrichmentCalls($http)
        ->filter(fn (Request $request): bool => str_contains($request->url(), $endpoint))
        ->map(fn (Request $request): string => $request->header('Idempotency-Key')[0])->unique()->values()->all();

    expect(fn (): array => enrichNow($this->person))->toThrow(RuntimeException::class, 'worker died');
    $spent = DB::table('enrichment_spend')->sole()->spent_micro;
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed)
        ->and(enrichmentRow($this->person)->error)->toBe('failed')
        ->and(enrichmentRow($this->person)->attempt)->toBe(0)
        ->and($this->usage->value('attempts'))->toBe(0);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and($keys('getleadsio'))->toHaveCount(1)
        ->and($keys('harvestapi'))->toHaveCount(1)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe($spent)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('asks for a new key after the provider lost a paid answer', function (int $status): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*')->push(['error' => 'idempotency_result_gone'], $status, ['X-Treg-Error' => '1']), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes',
    ]);

    expect(enrichNow($this->person)['row'])->status->toBe(EnrichmentStatus::Failed)->error->toBe('failed')
        ->and(enrichmentRow($this->person)->attempt)->toBe(1)
        ->and(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied);

    $keys = enrichmentCallKeys($http);
    expect($keys)->toHaveCount(3)->and($keys[1])->not->toBe($keys[0]);
})->with([410, 422]);

it('keeps the key when a provider refuses the request', function (array $headers): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*')->push(['error' => 'invalid_request'], 422, ['X-Treg-Cost-Micro' => '0', ...$headers]), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes',
    ]);

    expect(enrichNow($this->person)['row'])->status->toBe(EnrichmentStatus::Failed)->error->toBe('failed')
        ->and(enrichmentRow($this->person)->attempt)->toBe(0)
        ->and(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied);

    $keys = enrichmentCallKeys($http);
    expect($keys)->toHaveCount(3)->and($keys[1])->toBe($keys[0]);
})->with([
    'from the provider' => [[]],
    'from the gateway without an idempotency code' => [['X-Treg-Error' => '1']],
]);

it('fails a row lost while running, returns its match and keeps its key', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $http = linkedinGateway();
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $row = enrichNow($this->person)['row'];
    Queue::swap($queue);
    $row->update(['status' => EnrichmentStatus::Running]);

    $this->travel(9)->minutes();
    $this->artisan('enrichment:run')->expectsOutput('Failed 0, dispatched 0 and resumed 0 enrichment(s).')->assertSuccessful();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Running)
        ->and($this->usage->value('attempts'))->toBe(1);

    $this->travel(2)->minutes();
    $this->artisan('enrichment:run')->expectsOutput('Failed 1, dispatched 0 and resumed 0 enrichment(s).')->assertSuccessful();

    expect(enrichmentRow($this->person))->status->toBe(EnrichmentStatus::Failed)->error->toBe('failed')->attempt->toBe(0)
        ->and($this->usage->value('attempts'))->toBe(0);

    $key = enrichmentRow($this->person)->callKey(TregEndpoint::GetLeadsPerson, 'nora@example.test');
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);

    expect(enrichNow($this->person)['row']->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentCallKeys($http)->first())->toBe($key)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('dispatches one job per row and none on a second run', function (): void {
    Queue::fake();
    $http = linkedinGateway();
    $second = enrichablePerson($this->user, 'sam@example.test');
    $ids = [requestEnrichment($this->person)['row']->id, requestEnrichment($second)['row']->id];

    $first = runEnrichments($ids);
    $again = runEnrichments($ids);

    expect(array_map(fn (array $item): EnrichmentStatus => $item['row']->status, [...$first, ...$again]))->each->toBe(EnrichmentStatus::Queued)
        ->and(array_column($again, 'error'))->toBe([null, null])
        ->and($this->usage->value('attempts'))->toBe(2);
    Queue::assertPushed(LookUpEnrichment::class, 2);
    $http->assertNothingSent();
});

it('ends a queued row without a call when its person or its requester is gone', function (string $change, string $error): void {
    $http = linkedinGateway();
    $editor = linkedInMember($this);
    $row = requestEnrichment($this->person, $editor)['row'];
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Queued]);
    match ($change) {
        'person' => $this->person->delete(),
        'requester' => $editor->delete(),
    };

    LookUpEnrichment::dispatch($row->id, $this->workspace->id);

    expect(enrichmentRow($this->person))->status->toBe(EnrichmentStatus::Failed)->error->toBe($error)
        ->and($this->usage->value('attempts'))->toBeNull();
    $http->assertNothingSent();
})->with([['person', 'record_missing'], ['requester', 'forbidden']]);

it('fails a row whose person is deleted while its match saves and returns the match', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes']);
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $row = enrichNow($this->person)['row'];
    Queue::swap($queue);
    $deleted = false;
    DB::listen(function (QueryExecuted $query) use (&$deleted): void {
        if (! $deleted && str_contains($query->sql, 'from "enrichments"') && str_contains($query->sql, 'for update')) {
            $deleted = true;
            $this->person->delete();
        }
    });

    LookUpEnrichment::dispatch($row->id, $this->workspace->id);

    expect(enrichmentRow($this->person))->status->toBe(EnrichmentStatus::Failed)->error->toBe('record_missing')
        ->profile->toBeNull()->reserved_month->toBeNull()
        ->and($deleted)->toBeTrue()
        ->and($this->usage->value('attempts'))->toBe(0)
        ->and(enrichmentCalls($http))->toHaveCount(2);
});

it('refuses a queued lookup as stale when its inputs change before it runs', function (): void {
    $http = linkedinGateway();
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $row = enrichNow($this->person)['row'];
    Queue::swap($queue);
    $this->person->update(['custom_attributes' => ['emails' => ['nora.reyes@example.test']]]);

    LookUpEnrichment::dispatch($row->id, $this->workspace->id);

    expect(enrichmentRow($this->person))->status->toBe(EnrichmentStatus::Failed)->error->toBe('stale')
        ->and($this->usage->value('attempts'))->toBe(0);
    $http->assertNothingSent();
});

it('runs a queued lookup after its person is renamed and asks the addresses in the new order', function (): void {
    $http = linkedinGateway();
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'sam-thomas', ['firstName' => 'Sam', 'lastName' => 'Thomas']);
    $sam = enrichablePerson($this->user, 'sam@example.test');
    $sam->update(['custom_attributes' => ['emails' => ['sam@example.test', 'sam.thomas@birch.test']]]);
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $row = enrichNow($sam)['row'];
    Queue::swap($queue);
    resolve(UpdatePeople::class)->execute($this->user, $sam->fresh(), ['name' => 'Sam Lee']);

    LookUpEnrichment::dispatch($row->id, $this->workspace->id);

    expect(enrichmentRow($sam))->status->toBe(EnrichmentStatus::Applied)->error->toBeNull()
        ->and(savedLinkedIn($sam))->toBe(['https://www.linkedin.com/in/sam-thomas'])
        ->and(enrichmentCallLog($http)[0][1])->toBe(['items' => [['email' => 'sam@example.test']]]);
});

it('clears a stored profile 12 months after its lookup and keeps the row', function (): void {
    $this->travelTo('2026-12-10 10:00:00');
    linkedInMatch(linkedinGateway()->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'headline' => 'Founder at Birch Works',
    ]);
    enrichNow($this->person);

    $this->travelTo('2027-12-10 09:59:00');
    $this->artisan('enrichment:prune')->expectsOutput('Cleared 0 stored profile(s).')->assertSuccessful();
    $kept = enrichmentRow($this->person)->profile;
    $this->travelTo('2027-12-10 10:01:00');
    $this->artisan('enrichment:prune')->expectsOutput('Cleared 1 stored profile(s).')->assertSuccessful();

    expect($kept)->toMatchArray(['headline' => 'Founder at Birch Works'])
        ->and(enrichmentRow($this->person)->profile)->toBeNull()
        ->and(writtenTargets($this->person))->toBe(['linkedin'])
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Applied);
});

it('matches a percent-encoded company LinkedIn slug and normalized provider domain', function (): void {
    $cafe = Company::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Cafe Sol',
        'custom_attributes' => [
            'linkedin' => ['https://www.linkedin.com/company/caf%C3%A9'],
            'domains' => ['https://cafesol.test:443/about'],
        ],
    ]);
    $person = enrichablePerson($this->user, 'nora@cafesol.test', 'Nora Reyes');
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'nora', [
        'firstName' => 'Nora',
        'lastName' => 'Reyes',
        'currentPosition' => [['companyName' => 'Other', 'companyLinkedinUrl' => 'https://www.linkedin.com/company/café']],
    ], ['org_domain' => 'https://www.cafesol.test/team']);

    enrichNow($person);

    expect($person->fresh()->company_id)->toBe($cafe->getKey())
        ->and(enrichmentRow($person)->status)->toBe(EnrichmentStatus::Applied);
});

it('ignores role addresses when checking surname evidence on a multi-email person', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'sam@example.test',
        'custom_attributes' => ['emails' => ['sam@example.test', 'support@example.test']],
    ]);
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInMatch($calls, 'alex-support', ['firstName' => 'Alex', 'lastName' => 'Support']);

    enrichNow($person);

    expect(enrichmentRow($person)->status)->toBe(EnrichmentStatus::NoMatch)
        ->and(savedLinkedIn($person))->toBe([])
        ->and($person->fresh()->name)->toBe('sam@example.test');
});
