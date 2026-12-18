<?php

declare(strict_types=1);

use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\Company;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Models\Enrichment;

function enrichPerson(bool $embedded = false): TestAction
{
    return TestAction::make('enrich')->schemaComponent($embedded ? 'previewActions' : 'quickActions', schema: $embedded ? 'content' : 'infolist');
}

function enrichOnPage(People $person): Testable
{
    return livewire(ViewPeople::class, ['record' => $person->id])->mountAction(enrichPerson())->callMountedAction();
}

function removeEnrichedAction(): TestAction
{
    return TestAction::make('removeEnrichedData')->schemaComponent('quickActions', schema: 'infolist');
}

function removeEnrichedOnPage(People $person): Testable
{
    return livewire(ViewPeople::class, ['record' => $person->id])->callAction(removeEnrichedAction());
}

function enrichmentOverApi(User $user): void
{
    Filament::setTenant(null);
    TenantContextService::setTenantId(null);
    auth()->forgetGuards();
    test()->withToken(enrichmentToken($user));
}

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

function linkedInEmailMiss(ResponseSequence $calls): ResponseSequence
{
    return $calls->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '0']);
}

function linkedInLead(?string $slug = 'nora', array $data = [], string $email = 'nora@example.test'): array
{
    return ['ok' => true, 'creditsRemaining' => null, 'results' => [[
        'email' => $email, 'success' => $slug !== null,
        ...($slug === null ? [] : ['data' => ['linkedin_url' => "https://www.linkedin.com/in/{$slug}", ...$data]]),
    ]]];
}

function linkedInProfile(string $slug = 'nora', array $element = []): array
{
    return ['status' => 200, 'element' => ['linkedinUrl' => "https://www.linkedin.com/in/{$slug}", 'publicIdentifier' => $slug, ...$element]];
}

function linkedInResults(string ...$links): array
{
    return ['searchParameters' => ['q' => 'asked'], 'credits' => 1, 'organic' => array_map(
        fn (string $link, int $position): array => ['title' => 'Result', 'link' => $link, 'snippet' => 'Snippet', 'position' => $position + 1],
        $links,
        array_keys($links),
    )];
}

function linkedInAddressMisses(ResponseSequence $calls): ResponseSequence
{
    return linkedInEmailMiss(linkedInEmailMiss($calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])));
}

function linkedInMatch(ResponseSequence $calls, string $slug = 'nora', array $element = [], array $lead = [], ?string $email = null): ResponseSequence
{
    return $calls->pushResponse(fn (Request $request): PromiseInterface => Http::response(
        linkedInLead($slug, $lead, $email ?? $request->data()['items'][0]['email']), 200, ['X-Treg-Cost-Micro' => '855'],
    ))->push(linkedInProfile($slug, $element), 200, ['X-Treg-Cost-Micro' => '4000']);
}

function linkedInSearchCalls(): ResponseSequence
{
    return linkedInAddressMisses(linkedinGateway()->fakeSequence('https://treg.to/call/*'));
}

function linkedInHit(string $slug = 'nora', array $profile = []): array
{
    return ['data' => ['data' => [['url' => "https://linkedin.com/in/{$slug}", ...$profile]]]];
}

function linkedInDigest(string $value): string
{
    $key = hash_hkdf('sha256', Crypt::getKey(), 32, 'relaticle.linkedin.identity.v1');

    return hash_hmac('sha256', $value, $key);
}

/** @return Collection<int, Request> */
function enrichmentCalls(Factory $http): Collection
{
    return $http->recorded()->pluck(0)->filter(fn (Request $request): bool => str_contains($request->url(), '/call/'))->values();
}

/** @return Collection<int, string> */
function enrichmentCallKeys(Factory $http): Collection
{
    return enrichmentCalls($http)->map(fn (Request $request): string => implode(',', $request->header('Idempotency-Key')));
}

/** @return list<array{string, array<string, mixed>}> */
function enrichmentCallLog(Factory $http): array
{
    return enrichmentCalls($http)->map(function (Request $request): array {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return [Str::after(strtok($request->url(), '?'), '/call/'), $request->method() === 'GET' ? $query : $request->data()];
    })->all();
}

function enrichmentRow(People $person): Enrichment
{
    return Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)->where('record_id', $person->getKey())->sole();
}

/** @return list<string> */
function savedLinkedIn(People $person): array
{
    $link = $person->customAttributes()->where('code', 'linkedin')->firstOrFail();

    return $person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($link) ?? [];
}

function enrichedTitle(People $person): ?string
{
    $title = $person->customAttributes()->where('code', 'job_title')->firstOrFail();

    return $person->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($title);
}

/** @return list<string> */
function writtenTargets(People $person): array
{
    return array_column(enrichmentRow($person)->written ?? [], 'target');
}

function profilePhoto(string $name = 'nora.jpg'): string
{
    return UploadedFile::fake()->image($name, 300, 300)->getContent();
}

function linkedInPhotoMatch(mixed $photo, array $element = []): Factory
{
    $http = linkedinGateway();
    $http->fake(['https://media.licdn.com/*' => $photo]);
    resolveHostsTo(['93.184.216.34']);
    linkedInMatch($http->fakeSequence('https://treg.to/call/*'), 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'photo' => 'https://media.licdn.com/dms/image/nora.jpg', ...$element,
    ]);

    return $http;
}

function rerunEnrichment(People $person): TestResponse
{
    test()->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$person->id]])->assertOk();

    return test()->postJson('/api/v1/enrichments/run', ['ids' => [enrichmentRow($person)->id], 'again' => true])->assertOk();
}

/** @return Collection<int, Request> */
function photoRequests(Factory $http): Collection
{
    return $http->recorded()->pluck(0)->reject(fn (Request $request): bool => str_starts_with($request->url(), 'https://treg.to/'))->values();
}

function companyChoicePerson(User $user, Workspace $workspace): People
{
    $employer = 'https://www.linkedin.com/company/birch';
    Company::factory()->recycle([$user, $workspace])->create(['name' => 'Birch Group', 'custom_attributes' => ['linkedin' => [$employer]]]);
    $base = 'https://www.linkedin.com/in/';
    linkedInSearchCalls()->push(linkedInResults($base.'first', $base.'second'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('first', [
            'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['companyName' => 'Birch Group', 'companyLinkedinUrl' => $employer]],
        ]), 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(linkedInProfile('second', [
            'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['companyName' => 'Oak Works']],
        ]), 200, ['X-Treg-Cost-Micro' => '4000']);

    return enrichablePerson($user, 'nora@example.test', 'Nora Reyes');
}

function enrichablePerson(User $user, string $email, string $name = 'Sam Thomas'): People
{
    return resolve(CurrentWorkspace::class)->within(
        $user->currentWorkspace,
        fn (): People => People::factory()->recycle([$user, $user->currentWorkspace])->create([
            'name' => $name, 'custom_attributes' => ['emails' => [$email]],
        ]),
    );
}

function enrichmentToken(User $user, array $abilities = ['read', 'update', 'enrichment:use']): string
{
    $token = $user->createToken('enrichment', $abilities);
    $token->accessToken->update(['workspace_id' => $user->current_workspace_id]);

    return $token->plainTextToken;
}

function enrichmentCall(string $tool, array $arguments): TestResponse
{
    return test()->postJson('/mcp', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => $tool.'-tool', 'arguments' => $arguments === [] ? (object) [] : $arguments],
    ]);
}
