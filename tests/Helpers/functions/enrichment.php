<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\ResponseSequence;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Relaticle\Enrichment\Models\Enrichment;

function enrichPerson(bool $embedded = false): TestAction
{
    return TestAction::make('enrich')->schemaComponent($embedded ? 'previewActions' : 'quickActions', schema: $embedded ? 'content' : 'infolist');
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

function linkedInSearchCalls(): ResponseSequence
{
    $calls = linkedinGateway()->fakeSequence('https://treg.to/call/*');
    linkedInEmailMiss($calls);

    return linkedInEmailMiss($calls);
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

/** @return Collection<int, string> */
function enrichmentCallKeys(Factory $http): Collection
{
    return $http->recorded()->pluck(0)->filter(fn (Request $request): bool => str_contains($request->url(), '/call/'))
        ->map(fn (Request $request): string => implode(',', $request->header('Idempotency-Key')))->values();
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
