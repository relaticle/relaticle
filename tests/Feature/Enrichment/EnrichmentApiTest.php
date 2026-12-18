<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Mcp\Tools\Enrichment\ListEnrichmentsTool;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Actions\ApplyEnrichments;
use Relaticle\Enrichment\Actions\DismissEnrichments;
use Relaticle\Enrichment\Actions\HandleEnrichment;
use Relaticle\Enrichment\Actions\RequestEnrichments;
use Relaticle\Enrichment\Actions\RunEnrichments;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\EnrichmentUsage;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Http\Controllers\EnrichmentController;
use Relaticle\Enrichment\Jobs\LookUpEnrichment;
use Relaticle\Enrichment\Queries\EnrichmentsQuery;

mutates(
    ApplyEnrichments::class,
    DismissEnrichments::class,
    EnrichmentController::class,
    EnrichmentsQuery::class,
    EnrichmentUsage::class,
    HandleEnrichment::class,
    ListEnrichmentsTool::class,
    LookUpEnrichment::class,
    RequestEnrichments::class,
    RunEnrichments::class,
    RunQueuedEnrichmentsCommand::class,
);

beforeEach(function (): void {
    Http::fake();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    $this->person = enrichablePerson($this->user, 'nora@example.test', 'Nora Reyes');
    $this->usage = DB::table('linkedin_usage')->where('workspace_id', $this->workspace->id);
    $this->http = linkedinGateway();
    $this->calls = $this->http->fakeSequence('https://treg.to/call/*');
    $this->replay = ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true'];
    $this->payload = ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id]];
    $this->token = enrichmentToken($this->user);
    Filament::setTenant(null);
    TenantContextService::setTenantId(null);
    auth()->forgetGuards();
    $this->withToken($this->token);
});

afterEach(function (): void {
    Http::assertNothingSent();
});

it('runs a REST lookup and applies a candidate once without create permission', function (): void {
    linkedInMatch($this->calls, 'nora', ['photo' => 'https://media.licdn.com/private.jpg'], [
        'linkedin_url' => 'https://linkedin.com/in/NORA/?ref=lookup',
    ]);
    $item = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.record_id', $this->person->id)
        ->assertJsonPath('data.0.disclosure.notice', __('enrichment::enrichment.live', ['limit' => 500]))
        ->assertJsonPath('data.0.disclosure.emails', ['nora@example.test'])
        ->assertJsonPath('data.0.disclosure.name', 'Nora Reyes')
        ->assertJsonPath('data.0.disclosure.recipients', ['GetLeads via Treg', 'Descovo via Treg', 'Serper via Treg', 'HarvestAPI via Treg'])
        ->assertJsonPath('data.0.disclosure.ceiling_micro', 53455)
        ->assertJsonPath('data.0.disclosure.monthly_limit', 500)
        ->json('data.0');
    $this->http->assertNothingSent();
    $ids = ['ids' => [$item['id']]];
    $path = '/api/v1/enrichments/'.$item['id'];

    $review = $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()->assertDontSee('private.jpg')
        ->assertJsonPath('data.0.id', $item['id'])
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values.linkedin', 'https://www.linkedin.com/in/nora')
        ->assertJsonPath('data.0.candidates.0.evidence.0', __('enrichment::enrichment.evidence.email'))
        ->json('data.0');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertExactJson(['data' => [$review]]);
    $read = $this->getJson($path)->assertExactJson(['data' => $review]);
    expect($read->headers->get('Cache-Control'))->toContain('no-store');

    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $item['id'], 'candidate_id' => (string) Str::uuid()]]])
        ->assertOk()->assertJsonPath('data.0.error', 'stale')->assertJsonPath('data.0.status', 'review');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $item['id'], 'url' => 'https://linkedin.com/in/other']]])
        ->assertUnprocessable();
    expect(savedLinkedIn($this->person))->toBeEmpty();

    $choice = ['items' => [['id' => $item['id'], 'candidate_id' => $review['candidates'][0]['id']]]];
    $receipt = $this->postJson('/api/v1/enrichments/apply', $choice)->assertOk()
        ->assertJsonPath('data.0.status', 'applied')->assertJsonMissingPath('data.0.candidates')->json('data.0');
    $this->postJson('/api/v1/enrichments/apply', $choice)->assertExactJson(['data' => [$receipt]]);
    $this->getJson($path)->assertExactJson(['data' => $receipt]);

    expect(savedLinkedIn($this->person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichmentRow($this->person)->source)->toBe(CreationSource::API)
        ->and(enrichmentRow($this->person)->written[0]['target'])->toBe('linkedin')
        ->and($this->usage->value('attempts'))->toBe(1);
    $this->http->assertSentCount(3);
});

it('discovers and completes the whole MCP workflow with no web session', function (): void {
    linkedInMatch($this->calls, 'nora', ['photo' => 'https://media.licdn.com/private.jpg'], [
        'linkedin_url' => 'https://linkedin.com/in/NORA/?ref=lookup',
    ]);
    $list = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools.*.name');
    expect($list)->toContain(
        'request-enrichment-tool', 'run-enrichment-tool', 'get-enrichment-tool',
        'list-enrichments-tool', 'apply-enrichment-tool', 'dismiss-enrichment-tool',
    );
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => ['per_page' => 7]])
        ->assertJsonCount(7, 'result.tools')->assertJsonStructure(['result' => ['nextCursor']]);

    $start = enrichmentCall('request-enrichment', $this->payload)
        ->assertJsonPath('result.structuredContent.items.0.disclosure.monthly_limit', 500)
        ->assertJsonPath('result.structuredContent.items.0.disclosure.notice', __('enrichment::enrichment.live', ['limit' => 500]));
    $id = $start->json('result.structuredContent.items.0.id');
    $this->http->assertNothingSent();

    $review = enrichmentCall('run-enrichment', ['ids' => [$id]])->assertDontSee('private.jpg')
        ->assertJsonPath('result.structuredContent.items.0.status', 'review')
        ->json('result.structuredContent.items.0');
    $read = enrichmentCall('get-enrichment', ['id' => $id])->assertJsonPath('result.structuredContent', $review);
    expect($read->headers->get('Cache-Control'))->toContain('no-store');

    enrichmentCall('apply-enrichment', ['items' => [['id' => $id, 'candidate_id' => $review['candidates'][0]['id']]]])
        ->assertJsonPath('result.structuredContent.items.0.status', 'applied');
    enrichmentCall('get-enrichment', ['id' => $id])->assertDontSee('linkedin.com/in/nora')
        ->assertJsonPath('result.structuredContent.status', 'applied');

    expect(enrichmentRow($this->person)->source)->toBe(CreationSource::MCP)
        ->and(savedLinkedIn($this->person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('answers each record with its own result', function (): void {
    $second = enrichablePerson($this->user, 'sam@example.test');
    $foreign = enrichablePerson(User::factory()->withWorkspace()->create(), 'ella@example.test', 'Ella Stone');

    $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $foreign->id, $second->id]])
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.record_id', $this->person->id)
        ->assertJsonPath('data.1', ['record_id' => $foreign->id, 'error' => 'not_found'])
        ->assertJsonPath('data.2.status', 'pending')
        ->assertJsonPath('data.2.record_id', $second->id);

    expect(DB::table('enrichments')->pluck('record_id')->sort()->values()->all())
        ->toBe(collect([$this->person->id, $second->id])->sort()->values()->all());
    $this->http->assertNothingSent();
});

it('returns the same row for a second request', function (): void {
    $first = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data');

    $this->postJson('/api/v1/enrichments', $this->payload)->assertExactJson(['data' => $first]);
    enrichmentCall('request-enrichment', $this->payload)->assertJsonPath('result.structuredContent.items.0.id', $first[0]['id']);

    expect(DB::table('enrichments')->count())->toBe(1);
    $this->http->assertNothingSent();
});

it('refuses more than 50 records', function (): void {
    $many = ['kind' => 'people.linkedin', 'record_ids' => array_map(fn (): string => (string) Str::ulid(), range(1, 51))];

    $this->postJson('/api/v1/enrichments', $many)->assertUnprocessable()->assertJsonValidationErrors(['record_ids']);
    $this->postJson('/api/v1/enrichments/run', ['ids' => $many['record_ids']])->assertUnprocessable()->assertJsonValidationErrors(['ids']);
    $this->postJson('/api/v1/enrichments/apply', ['items' => array_map(static fn (string $id): array => ['id' => $id], $many['record_ids'])])
        ->assertUnprocessable()->assertJsonValidationErrors(['items']);
    $this->postJson('/api/v1/enrichments/dismiss', ['ids' => $many['record_ids']])->assertUnprocessable()->assertJsonValidationErrors(['ids']);
    enrichmentCall('request-enrichment', $many)->assertOk()->assertJsonPath('result.isError', true);

    expect(DB::table('enrichments')->count())->toBe(0);
    $this->http->assertNothingSent();
});

it('rejects arguments it does not know and a repeat run of several rows', function (): void {
    $this->postJson('/api/v1/enrichments', $this->payload + ['email' => 'other@example.test'])->assertUnprocessable();
    $this->postJson('/api/v1/enrichments', ['kind' => 'people.unknown', 'record_ids' => [$this->person->id]])->assertUnprocessable();
    $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => []])->assertUnprocessable();
    $this->postJson('/api/v1/enrichments/run', ['ids' => [(string) Str::ulid(), (string) Str::ulid()], 'again' => true])
        ->assertUnprocessable()->assertJsonValidationErrors(['again']);
    $this->getJson('/api/v1/enrichments?status=unknown')->assertUnprocessable();
    $this->getJson('/api/v1/enrichments/'.Str::ulid())->assertNotFound();

    expect(DB::table('enrichments')->count())->toBe(0);
    $this->http->assertNothingSent();
});

it('dispatches one job per row and none on a second run', function (): void {
    $second = enrichablePerson($this->user, 'sam@example.test');
    $ids = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $second->id]])
        ->assertOk()->json('data.*.id');
    Queue::fake();

    $this->postJson('/api/v1/enrichments/run', ['ids' => $ids])->assertOk()
        ->assertJsonPath('data.0.status', 'queued')->assertJsonPath('data.1.status', 'queued')
        ->assertJsonMissingPath('data.0.disclosure');
    $this->postJson('/api/v1/enrichments/run', ['ids' => $ids])->assertOk()
        ->assertJsonPath('data.0.status', 'queued')->assertJsonPath('data.1.status', 'queued');
    enrichmentCall('run-enrichment', ['ids' => $ids])->assertJsonPath('result.structuredContent.items.0.status', 'queued');

    Queue::assertPushed(LookUpEnrichment::class, 2);
    Queue::assertPushedOn('imports', LookUpEnrichment::class);
    $this->http->assertNothingSent();
});

it('sends the same key when a row runs again after a lost save', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    linkedInMatch($this->calls)->push(linkedInLead(), 200, $this->replay)->push(linkedInProfile(), 200, $this->replay);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Running, 'candidates' => null, 'reserved_month' => '2026-12-01']);
    new LookUpEnrichment($ids['ids'][0], $this->workspace->id)->failed(new MaxAttemptsExceededException('worker died'));
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed);

    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values.linkedin', 'https://www.linkedin.com/in/nora');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(4)
        ->and([$keys[2], $keys[3]])->toBe([$keys[0], $keys[1]])
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(4855)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('asks for a new key after the provider lost a paid answer', function (int $status): void {
    linkedInMatch($this->calls->push(['error' => 'idempotency_result_gone'], $status, ['X-Treg-Error' => '1']));
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'failed');
    expect(enrichmentRow($this->person)->attempt)->toBe(1);
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(3)->and($keys[1])->not->toBe($keys[0]);
})->with([410, 422]);

it('keeps the key when a provider refuses the request', function (array $headers): void {
    linkedInMatch($this->calls->push(['error' => 'invalid_request'], 422, ['X-Treg-Cost-Micro' => '0', ...$headers]));
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'failed');
    expect(enrichmentRow($this->person)->attempt)->toBe(0);
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(3)->and($keys[1])->toBe($keys[0]);
})->with([
    'from the provider' => [[]],
    'from the gateway without an idempotency code' => [['X-Treg-Error' => '1']],
]);

it('ends a queued row without a call when its person is gone or its member lost access', function (string $change, string $error): void {
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    auth()->forgetGuards();
    $this->withToken(enrichmentToken($editor));
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.0.id');
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Queued]);
    match ($change) {
        'person' => $this->person->delete(),
        'access' => $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]),
        'requester' => $editor->delete(),
    };

    LookUpEnrichment::dispatch($id, $this->workspace->id);

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed)
        ->and(enrichmentRow($this->person)->error)->toBe($error)
        ->and($this->usage->value('attempts'))->toBeNull();
    $this->http->assertNothingSent();
})->with([['person', 'record_missing'], ['access', 'forbidden'], ['requester', 'forbidden']]);

it('releases the match and sends nothing when the member loses access after the reservation', function (): void {
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    auth()->forgetGuards();
    $this->withToken(enrichmentToken($editor));
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.0.id');
    Queue::before(function () use ($editor): void {
        $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);
    });

    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk();

    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed)
        ->and(enrichmentRow($this->person)->error)->toBe('forbidden')
        ->and($this->usage->value('attempts'))->toBe(0);
    $this->http->assertNothingSent();
});

it('never runs more rows than the allowance has left', function (): void {
    $second = enrichablePerson($this->user, 'sam@example.test');
    $third = enrichablePerson($this->user, 'ella@example.test', 'Ella Stone');
    $ids = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $second->id, $third->id]])
        ->assertOk()->json('data.*.id');
    $this->usage->insert([
        'workspace_id' => $this->workspace->id, 'month' => today('UTC')->startOfMonth()->toDateString(),
        'spend_day' => today('UTC')->toDateString(), 'attempts' => 498,
    ]);
    Queue::fake();
    $run = fn (): TestResponse => $this->postJson('/api/v1/enrichments/run', ['ids' => $ids])->assertOk()
        ->assertJsonPath('data.0.status', 'queued')->assertJsonMissingPath('data.0.error')
        ->assertJsonPath('data.1.status', 'queued')->assertJsonMissingPath('data.1.error')
        ->assertJsonPath('data.2.status', 'pending')->assertJsonPath('data.2.error', 'allowance');

    $run();
    $run();

    Queue::assertPushed(LookUpEnrichment::class, 2);
    expect($this->usage->value('attempts'))->toBe(500)
        ->and(enrichmentRow($third)->error)->toBe('allowance');
    $this->http->assertNothingSent();
});

it('refuses a request once the allowance is spent', function (): void {
    config(['enrichment.allowance' => 1]);
    $second = enrichablePerson($this->user, 'sam@example.test');
    $refused = ['kind' => 'people.linkedin', 'record_ids' => [$second->id]];
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    Queue::fake();
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'queued');

    $this->postJson('/api/v1/enrichments', $refused)->assertOk()
        ->assertJsonPath('data.0', ['record_id' => $second->id, 'error' => 'allowance']);
    enrichmentCall('request-enrichment', $refused)->assertJsonPath('result.structuredContent.items.0.error', 'allowance');

    expect(DB::table('enrichments')->count())->toBe(1)
        ->and($this->usage->value('attempts'))->toBe(1);
    $this->http->assertNothingSent();
});

it('reopens a stale review before it refuses on a spent allowance', function (): void {
    config(['enrichment.allowance' => 1]);
    linkedInMatch($this->calls);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');
    $this->putJson('/api/v1/people/'.$this->person->id, ['name' => 'Nora Stone'])->assertOk();

    $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonPath('data.0.id', $ids['ids'][0])
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.error', 'allowance')
        ->assertJsonMissingPath('data.0.candidates');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'pending')->assertJsonPath('data.0.error', 'allowance');

    expect(enrichmentRow($this->person)->candidates)->toBeNull()
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(enrichmentCallKeys($this->http))->toHaveCount(2);
});

it('recovers a row whose job was lost', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    linkedInMatch(linkedInMatch($this->calls), 'sam')->push(linkedInLead(), 200, $this->replay)->push(linkedInProfile(), 200, $this->replay);
    $second = enrichablePerson($this->user, 'sam@example.test');
    [$lost, $waiting] = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $second->id]])
        ->assertOk()->json('data.*.id');
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$lost]])->assertJsonPath('data.0.status', 'review');
    $this->travel(20)->minutes();
    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Running, 'candidates' => null, 'reserved_month' => '2026-12-01']);
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$waiting]])->assertJsonPath('data.0.status', 'queued');
    Queue::swap($queue);
    expect($this->usage->value('attempts'))->toBe(2);

    $this->artisan('enrichment:run')->assertSuccessful();
    expect(enrichmentRow($second)->status)->toBe(EnrichmentStatus::Review)
        ->and(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Running);

    $this->travel(11)->minutes();
    $this->artisan('enrichment:run')->assertSuccessful();
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed)
        ->and(enrichmentRow($this->person)->error)->toBe('failed')
        ->and(enrichmentRow($this->person)->attempt)->toBe(0)
        ->and($this->usage->value('attempts'))->toBe(1);

    $this->postJson('/api/v1/enrichments/run', ['ids' => [$lost]])->assertJsonPath('data.0.status', 'review');
    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(6)
        ->and([$keys[4], $keys[5]])->toBe([$keys[0], $keys[1]])
        ->and($this->usage->value('attempts'))->toBe(2);
});

it('releases a match once when a stale failure lands on a row that runs again', function (string $answer): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $second = enrichablePerson($this->user, 'sam@example.test');
    [$kept, $lost] = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $second->id]])
        ->assertOk()->json('data.*.id');
    $stale = new LookUpEnrichment($lost, $this->workspace->id);
    linkedInMatch($this->calls)->pushResponse(function () use ($stale, $answer): PromiseInterface {
        $stale->failed(new MaxAttemptsExceededException('worker died'));

        return $answer === 'match'
            ? Http::response(linkedInLead('sam'), 200, ['X-Treg-Cost-Micro' => '855'])
            : Http::response(linkedInLead(null), 200, ['X-Treg-Result-State' => 'empty']);
    })->push(linkedInProfile('sam'), 200, ['X-Treg-Cost-Micro' => '4000']);
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$kept]])->assertJsonPath('data.0.status', 'review');
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$lost]])->assertJsonPath('data.0.status', 'queued');
    Queue::swap($queue);
    enrichmentRow($second)->update(['status' => EnrichmentStatus::Running]);

    $this->travel(11)->minutes();
    $this->artisan('enrichment:run')->assertSuccessful();
    $stale->failed(new MaxAttemptsExceededException('worker died'));
    expect(enrichmentRow($second)->status)->toBe(EnrichmentStatus::Failed)
        ->and($this->usage->value('attempts'))->toBe(1);

    $this->postJson('/api/v1/enrichments/run', ['ids' => [$lost]])->assertOk()->assertJsonPath('data.0.status', 'failed');

    expect($this->usage->value('attempts'))->toBe(1);
})->with(['match', 'miss']);

it('reopens a review for a new lookup after its inputs change', function (): void {
    linkedInMatch(linkedInMatch($this->calls));
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');
    $this->putJson('/api/v1/people/'.$this->person->id, ['name' => 'Nora Stone'])->assertOk();

    $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonPath('data.0.id', $ids['ids'][0])
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.disclosure.name', 'Nora Stone')
        ->assertJsonMissingPath('data.0.error')
        ->assertJsonMissingPath('data.0.candidates');
    expect(enrichmentRow($this->person)->candidates)->toBeNull()
        ->and(enrichmentRow($this->person)->dismissed)->toBeNull();

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values.linkedin', 'https://www.linkedin.com/in/nora');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(4)->and($keys->unique())->toHaveCount(4);
});

it('runs an applied row again only after a new preview and writes nothing over its link', function (): void {
    $url = 'https://www.linkedin.com/in/nora';
    linkedInMatch($this->calls)->push(linkedInProfile('nora', ['currentPosition' => [['position' => 'Founder']]]), 200, ['X-Treg-Cost-Micro' => '4000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $candidate = $this->postJson('/api/v1/enrichments/run', $ids)->json('data.0.candidates.0.id');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $ids['ids'][0], 'candidate_id' => $candidate]]])
        ->assertJsonPath('data.0.status', 'applied');
    $queue = Queue::getFacadeRoot();
    Queue::fake();

    $this->postJson('/api/v1/enrichments/run', $ids + ['again' => true])->assertOk()
        ->assertJsonPath('data.0.status', 'applied')->assertJsonPath('data.0.error', 'stale');
    enrichmentCall('run-enrichment', $ids + ['again' => true])
        ->assertJsonPath('result.structuredContent.items.0.status', 'applied')
        ->assertJsonPath('result.structuredContent.items.0.error', 'stale');

    Queue::assertNothingPushed();
    Queue::swap($queue);
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentRow($this->person)->attempt)->toBe(0)
        ->and(enrichmentRow($this->person)->error)->toBeNull();
    $this->getJson('/api/v1/enrichments?status=applied')->assertJsonCount(1, 'data');
    expect(enrichmentCallKeys($this->http))->toHaveCount(2);

    $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonPath('data.0.id', $ids['ids'][0])
        ->assertJsonPath('data.0.status', 'applied')
        ->assertJsonPath('data.0.disclosure.linkedin', $url)
        ->assertJsonPath('data.0.disclosure.recipients', ['HarvestAPI via Treg'])
        ->assertJsonPath('data.0.disclosure.ceiling_micro', 4000)
        ->assertJsonMissingPath('data.0.disclosure.emails')
        ->assertJsonMissingPath('data.0.disclosure.name');
    $again = $this->postJson('/api/v1/enrichments/run', $ids + ['again' => true])->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values.linkedin', $url)
        ->assertJsonPath('data.0.candidates.0.evidence.0', __('enrichment::enrichment.evidence.link'))
        ->json('data.0.candidates.0.id');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $ids['ids'][0], 'candidate_id' => $again]]])
        ->assertOk()->assertJsonPath('data.0.status', 'applied')->assertJsonMissingPath('data.0.error');

    $row = enrichmentRow($this->person);
    expect(enrichmentCallLog($this->http)[2])->toBe(['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $url]])
        ->and(enrichmentCallKeys($this->http))->toHaveCount(3)
        ->and($row->attempt)->toBe(1)
        ->and(writtenTargets($this->person))->toBe(['linkedin', 'job_title'])
        ->and($row->written[0]['candidate'])->toBe($candidate)
        ->and(savedLinkedIn($this->person))->toBe([$url]);
});

it('runs a missed row again only after its inputs change', function (): void {
    linkedInMatch(linkedInAddressMisses($this->calls)->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000', 'X-Treg-Result-State' => 'empty']));
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'no_match')->assertJsonMissingPath('data.0.candidates');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'no_match');
    $this->postJson('/api/v1/enrichments', $this->payload)->assertJsonPath('data.0.status', 'no_match');
    expect(enrichmentCallKeys($this->http))->toHaveCount(4);

    $this->putJson('/api/v1/people/'.$this->person->id, ['custom_attributes' => ['emails' => ['nora.reyes@example.test']]])->assertOk();
    $this->postJson('/api/v1/enrichments', $this->payload)->assertJsonPath('data.0.id', $ids['ids'][0])->assertJsonPath('data.0.status', 'pending');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(6)->and($keys->unique())->toHaveCount(6);
});

it('never suggests a dismissed profile again', function (): void {
    linkedInMatch($this->calls)->push(linkedInLead(), 200, ['X-Treg-Cost-Micro' => '855']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.candidates.0.values.linkedin', 'https://www.linkedin.com/in/nora');
    $this->postJson('/api/v1/enrichments/dismiss', $ids)->assertOk()->assertJsonPath('data.0.status', 'dismissed')
        ->assertJsonMissingPath('data.0.candidates');

    $this->postJson('/api/v1/enrichments/run', $ids + ['again' => true])->assertOk()
        ->assertJsonPath('data.0.status', 'no_match')->assertJsonMissingPath('data.0.candidates');

    $row = enrichmentRow($this->person);
    expect($row->candidates)->toBeNull()
        ->and($row->dismissed)->toBe([linkedInDigest('https://www.linkedin.com/in/nora')])
        ->and(savedLinkedIn($this->person))->toBeEmpty();
    expect(enrichmentCallKeys($this->http)->unique())->toHaveCount(3);
});

it('runs a dismissed row again only when a member asks', function (): void {
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $this->postJson('/api/v1/enrichments/dismiss', $ids)->assertJsonPath('data.0.status', 'dismissed');
    Queue::fake();

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()->assertJsonPath('data.0.status', 'dismissed');
    Queue::assertNothingPushed();

    $this->postJson('/api/v1/enrichments/run', $ids + ['again' => true])->assertOk()->assertJsonPath('data.0.status', 'queued');
    Queue::assertPushed(LookUpEnrichment::class, 1);
    $this->http->assertNothingSent();
});

it('dismisses a preview without spending and retries a failed lookup with the same key', function (): void {
    linkedInMatch($this->calls->pushFailedConnection());
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    enrichmentCall('dismiss-enrichment', $ids)->assertJsonPath('result.structuredContent.items.0.status', 'dismissed');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'dismissed');
    $this->http->assertNothingSent();

    $this->postJson('/api/v1/enrichments/run', $ids + ['again' => true])
        ->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'failed');
    $this->getJson('/api/v1/enrichments/'.$ids['ids'][0])->assertJsonPath('data.status', 'failed');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(3)->and($keys[1])->toBe($keys[0]);
});

it('lets another member save a match', function (): void {
    linkedInMatch($this->calls);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $candidate = $this->postJson('/api/v1/enrichments/run', $ids)->json('data.0.candidates.0.id');
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $colleague->switchWorkspace($this->workspace);
    auth()->forgetGuards();
    $this->withToken(enrichmentToken($colleague));

    $this->getJson('/api/v1/enrichments?status=review')->assertOk()->assertJsonPath('data.0.candidates.0.id', $candidate);
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $ids['ids'][0], 'candidate_id' => $candidate]]])
        ->assertOk()->assertJsonPath('data.0.status', 'applied');

    expect(savedLinkedIn($this->person))->toBe(['https://www.linkedin.com/in/nora']);
});

it('lists rows by status', function (): void {
    linkedInMatch($this->calls);
    $second = enrichablePerson($this->user, 'sam@example.test');
    $foreign = User::factory()->withWorkspace()->create();
    enrichablePerson($foreign, 'ella@example.test', 'Ella Stone');
    [$reviewed, $waiting] = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $second->id]])
        ->assertOk()->json('data.*.id');
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$reviewed]])->assertJsonPath('data.0.status', 'review');

    $this->getJson('/api/v1/enrichments')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/enrichments?status=review&kind=people.linkedin')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $reviewed)
        ->assertJsonPath('data.0.candidates.0.values.linkedin', 'https://www.linkedin.com/in/nora')
        ->assertJsonPath('meta', ['page' => 1, 'per_page' => 25, 'total' => 1, 'has_more' => false]);
    $this->getJson('/api/v1/enrichments?per_page=1')->assertJsonCount(1, 'data')->assertJsonPath('meta.has_more', true);

    enrichmentCall('list-enrichments', ['status' => 'pending'])->assertOk()
        ->assertJsonCount(1, 'result.structuredContent.items')
        ->assertJsonPath('result.structuredContent.items.0.id', $waiting)
        ->assertJsonPath('result.structuredContent.total', 1);
    enrichmentCall('list-enrichments', ['status' => 'applied'])->assertJsonPath('result.structuredContent.items', []);

    auth()->forgetGuards();
    $this->withToken(enrichmentToken($foreign));
    $this->getJson('/api/v1/enrichments')->assertOk()->assertJsonPath('data', []);
    $this->getJson('/api/v1/enrichments/'.$reviewed)->assertNotFound();
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $reviewed]]])->assertOk()->assertJsonPath('data.0.error', 'not_found');
    Queue::fake();
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$waiting]])->assertOk()->assertJsonPath('data.0', ['id' => $waiting, 'error' => 'not_found']);
    $this->postJson('/api/v1/enrichments/dismiss', ['ids' => [$reviewed]])->assertOk()->assertJsonPath('data.0', ['id' => $reviewed, 'error' => 'not_found']);
    Queue::assertNothingPushed();
    expect(savedLinkedIn($this->person))->toBeEmpty()
        ->and(DB::table('enrichments')->pluck('status', 'id')->all())->toEqual([$reviewed => 'review', $waiting => 'pending']);
});

it('drops the enrichment tools and keeps the CRM tools for a workspace with no allowance', function (): void {
    config(['enrichment.allowance' => 0]);
    auth()->forgetGuards();

    $names = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools.*.name');

    expect($names)->toContain('list-people-tool')
        ->not->toContain('request-enrichment-tool')
        ->not->toContain('run-enrichment-tool')
        ->not->toContain('list-enrichments-tool')
        ->not->toContain('apply-enrichment-tool');
});

it('requires an explicit grant on a pinned editor credential on both transports', function (array $abilities, bool $pinned): void {
    $this->withToken($pinned ? enrichmentToken($this->user, $abilities) : $this->user->createToken('unbound', $abilities)->plainTextToken);
    $this->postJson('/api/v1/enrichments', $this->payload)->assertForbidden();
    $this->getJson('/api/v1/enrichments')->assertForbidden();
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertDontSee('request-enrichment-tool');
    enrichmentCall('request-enrichment', $this->payload)->assertBadRequest()->assertJsonPath('error.code', -32602)->assertDontSee('nora@example.test');
    expect(DB::table('enrichments')->count())->toBe(0);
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
    $id = enrichmentCall('request-enrichment', $this->payload)->assertOk()->json('result.structuredContent.items.0.id');
    $this->getJson('/api/v1/enrichments/'.$id)->assertForbidden();
    DB::table('oauth_access_tokens')->where('user_id', $this->user->id)->update(['revoked' => true]);
    enrichmentCall('run-enrichment', ['ids' => [$id]])->assertBadRequest()->assertJsonPath('error.code', -32602);
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Pending);
    $this->http->assertNothingSent();
});

it('refuses a lookup after demotion or a lost allowance', function (string $change): void {
    $editor = User::factory()->create();
    $this->workspace->users()->attach($editor, ['role' => WorkspaceRole::Member->value]);
    $editor->switchWorkspace($this->workspace);
    $this->withToken(enrichmentToken($editor));
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.0.id');
    if ($change === 'role') {
        $this->workspace->users()->updateExistingPivot($editor, ['role' => WorkspaceRole::Viewer->value]);
    } else {
        config(['enrichment.allowance' => 0]);
    }

    auth()->forgetGuards();
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertForbidden();
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Pending);
    $this->http->assertNothingSent();
})->with(['role', 'allowance']);

it('withholds review data and prevents a write after eligibility changes', function (string $change, string $error): void {
    linkedInMatch($this->calls, 'nora', ['firstName' => 'Nora', 'lastName' => 'Reyes-Ortiz']);
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()->json('data.0.id');
    $candidate = $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()->json('data.0.candidates.0.id');
    match ($change) {
        'edited' => $this->putJson('/api/v1/people/'.$this->person->id, ['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/in/manual']]])->assertOk(),
        'suppressed' => DB::table('linkedin_suppressions')->insert([
            'workspace_id' => $this->workspace->id, 'digest' => linkedInDigest('https://www.linkedin.com/in/nora'),
        ]),
    };

    $this->getJson('/api/v1/enrichments/'.$id)->assertOk()->assertJsonPath('data.error', $error)
        ->assertJsonMissingPath('data.candidates')->assertDontSee('Nora');
    $this->getJson('/api/v1/enrichments?status=review')->assertJsonMissingPath('data.0.candidates')->assertDontSee('Nora');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'candidate_id' => $candidate]]])
        ->assertOk()->assertJsonPath('data.0.error', $error)->assertJsonPath('data.0.status', 'review');

    expect(savedLinkedIn($this->person))->toBe($change === 'edited' ? ['https://www.linkedin.com/in/manual'] : []);
})->with([['edited', 'stale'], ['suppressed', 'restricted']]);

it('never sends a role address', function (string $address, ?string $error = 'not_eligible'): void {
    $person = enrichablePerson($this->user, $address, 'Nora Reyes');

    $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$person->id]])->assertOk()
        ->assertJsonPath('data.0.record_id', $person->id)
        ->assertJsonPath('data.0.error', $error)
        ->assertJsonPath('data.0.disclosure.emails', $error === null ? [$address] : null);

    expect(DB::table('enrichments')->count())->toBe($error === null ? 1 : 0);
    $this->http->assertNothingSent();
})->with([
    'info@example.test', 'sales@example.test', 'support@example.test', 'careers@example.test', 'Press@example.test', 'jobs+eu@example.test',
    'accounts@example.test', 'finance@example.test', 'hr@example.test', 'legal@example.test', 'privacy@example.test', 'security@example.test',
    'abuse@example.test', 'postmaster@example.test', 'webmaster@example.test', 'orders@example.test', 'service@example.test',
    'enquiries@example.test', 'notifications@example.test', 'newsletter@example.test', 'donotreply@example.test', 'no_reply@example.test',
    'mailer-daemon@example.test', 'sales-eu@example.test', 'info.de@example.test', 'support1@example.test', 'billing_2@example.test',
    'bounces@example.test', 'customer-support@example.test', 'do_not_reply@example.test',
    'a role word before a surname' => ['sales.lee@example.test', null],
    'a role word with a longer suffix' => ['sales-emea@example.test', null],
]);

it('previews the recipients and the cost ceiling', function (array $person, array $recipients, int $ceiling): void {
    $record = resolve(CurrentWorkspace::class)->within($this->workspace, fn (): People => People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => $person['name'],
        'company_id' => isset($person['company'])
            ? Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => $person['company']])->id
            : null,
        'custom_attributes' => array_filter(['emails' => $person['emails'], 'linkedin' => $person['linkedin'] ?? null]),
    ]));

    $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$record->id]])->assertOk()
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.disclosure.recipients', $recipients)
        ->assertJsonPath('data.0.disclosure.ceiling_micro', $ceiling)
        ->assertJsonMissingPath('data.0.disclosure.email');
    $this->http->assertNothingSent();
})->with([
    'an address' => [['name' => 'Nora', 'emails' => ['n@example.test']], ['GetLeads via Treg', 'Descovo via Treg', 'HarvestAPI via Treg'], 44455],
    'an address and a full name' => [['name' => 'Nora Stone', 'emails' => ['n@example.test']], ['GetLeads via Treg', 'Descovo via Treg', 'Serper via Treg', 'HarvestAPI via Treg'], 53455],
    'a link' => [['name' => 'Nora Stone', 'emails' => ['n@example.test'], 'linkedin' => ['https://www.linkedin.com/in/nora-stone']], ['HarvestAPI via Treg'], 4000],
    'a name and a company' => [['name' => 'Nora Stone', 'emails' => ['info@example.test'], 'company' => 'Birch Works'], ['Serper via Treg', 'HarvestAPI via Treg'], 13000],
]);

it('keeps a waiting review and a missed row through an application key rotation', function (): void {
    $missed = enrichablePerson($this->user, 'sam@example.test');
    linkedInAddressMisses(linkedInMatch($this->calls))->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000']);
    $both = ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $missed->id]];
    [$reviewed, $empty] = $this->postJson('/api/v1/enrichments', $both)->assertOk()->json('data.*.id');
    $candidate = $this->postJson('/api/v1/enrichments/run', ['ids' => [$reviewed, $empty]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonPath('data.1.status', 'no_match')->json('data.0.candidates.0.id');

    config([
        'app.previous_keys' => ['base64:'.base64_encode(Crypt::getKey())],
        'app.key' => 'base64:'.base64_encode(str_repeat('c', 32)),
    ]);
    $this->app->forgetInstance('encrypter');
    Crypt::clearResolvedInstance();

    $this->getJson('/api/v1/enrichments/'.$reviewed)->assertOk()->assertJsonPath('data.status', 'review')
        ->assertJsonMissingPath('data.error')->assertJsonPath('data.candidates.0.id', $candidate);
    $this->postJson('/api/v1/enrichments', $both)->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonPath('data.0.candidates.0.id', $candidate)
        ->assertJsonPath('data.1.status', 'no_match')->assertJsonMissingPath('data.1.error');
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$reviewed, $empty]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonPath('data.1.status', 'no_match');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $reviewed, 'candidate_id' => $candidate]]])
        ->assertOk()->assertJsonPath('data.0.status', 'applied');

    expect(savedLinkedIn($this->person))->toBe(['https://www.linkedin.com/in/nora'])
        ->and(enrichmentCallKeys($this->http))->toHaveCount(6);
});

it('never returns or stores a found email address', function (): void {
    linkedInMatch($this->calls, 'nora', [
        'headline' => 'Founder at Birch Works',
        'emails' => ['found.profile@example.test'], 'photo' => 'https://media.licdn.com/dms/image/nora.jpg',
    ], ['full_name' => 'Nora Reyes', 'work_email' => 'found.lead@example.test', 'email_status' => 'VALID', 'org_domain' => 'birch.test']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $response = $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => 'https://www.linkedin.com/in/nora'])
        ->assertJsonPath('data.0.candidates.0.profile', ['name' => 'Nora Reyes']);

    $row = enrichmentRow($this->person);
    expect($row->candidates)->toHaveCount(1);
    expect($response->getContent())->not->toContain('licdn');
    foreach (['work_email', 'email_status', 'emails', 'found.lead@example.test', 'found.profile@example.test', 'VALID'] as $leak) {
        expect([$response->getContent(), json_encode($row->only(['candidates', 'profile', 'written']))])->each->not->toContain($leak);
    }
});

it('reads a profile link on a country subdomain as the same profile', function (): void {
    $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(linkedInHit('nora', ['url' => 'https://uk.linkedin.com/in/Nora/en', 'name' => 'Nora Reyes']), 200, ['X-Treg-Cost-Micro' => '19800'])
        ->push(linkedInProfile('nora', ['linkedinUrl' => 'https://uk.linkedin.com/in/nora']), 200, ['X-Treg-Cost-Micro' => '4000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => 'https://www.linkedin.com/in/nora']);

    expect(enrichmentCallLog($this->http)[2])
        ->toBe(['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => 'https://www.linkedin.com/in/nora']]);
});

it('keeps the other profiles of a name search when one answers for another profile', function (): void {
    $base = 'https://www.linkedin.com/in/';
    $paid = ['X-Treg-Cost-Micro' => '4000'];
    linkedInAddressMisses($this->calls)->push(linkedInResults($base.'first', $base.'second', $base.'third'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('first'), 200, $paid)->push(linkedInProfile('renamed'), 200, $paid)->push(linkedInProfile('third'), 200, $paid);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.*.values.linkedin', [$base.'first', $base.'third']);

    expect($this->usage->value('attempts'))->toBe(1);
});

it('builds the match from the finder when the profile call answers for another profile', function (): void {
    $this->calls->push(linkedInLead('nora', ['full_name' => 'Nora Reyes', 'current_title' => 'Founder']), 200, ['X-Treg-Cost-Micro' => '855'])
        ->push(linkedInProfile('someone-else', ['firstName' => 'Ella', 'lastName' => 'Stone']), 200, ['X-Treg-Cost-Micro' => '4000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonCount(1, 'data.0.candidates')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => 'https://www.linkedin.com/in/nora', 'job_title' => 'Founder'])
        ->assertJsonPath('data.0.candidates.0.profile', ['name' => 'Nora Reyes', 'title' => 'Founder']);
});

it('accepts the profile behind a saved link when the provider answers under another address', function (): void {
    $saved = 'https://www.linkedin.com/in/old-nora';
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $this->person->update(['custom_attributes' => ['linkedin' => [$saved]]]));
    $this->calls->push(linkedInProfile('nora-reyes', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder']],
    ]), 200, ['X-Treg-Cost-Micro' => '4000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonCount(1, 'data.0.candidates')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => $saved, 'job_title' => 'Founder'])
        ->assertJsonPath('data.0.candidates.0.profile', ['name' => 'Nora Reyes', 'title' => 'Founder']);
});

it('takes the one profile call for a saved link in any form', function (string $link): void {
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $this->person->update(['custom_attributes' => ['linkedin' => [$link]]]));
    $url = 'https://www.linkedin.com/in/nora';
    $this->calls->push(linkedInProfile('nora', ['currentPosition' => [['position' => 'Founder']]]), 200, ['X-Treg-Cost-Micro' => '4000']);

    $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.disclosure.linkedin', $url)
        ->assertJsonMissingPath('data.0.disclosure.emails')
        ->json('data.0.id');
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => $url, 'job_title' => 'Founder']);

    expect(enrichmentCallLog($this->http))->toBe([['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $url]]]);
})->with(['linkedin.com/in/nora', 'https://de.linkedin.com/in/Nora/de']);

it('looks a person up by address when the saved link is no person profile', function (): void {
    $typed = ['https://www.linkedin.com/company/birch'];
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $this->person->update([
        'custom_attributes' => ['emails' => ['nora@example.test'], 'linkedin' => $typed],
    ]));
    linkedInMatch($this->calls, 'nora', ['currentPosition' => [['position' => 'Founder']]]);

    $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.disclosure.emails', ['nora@example.test'])
        ->assertJsonMissingPath('data.0.disclosure.linkedin')
        ->json('data.0.id');
    $candidate = $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => 'https://www.linkedin.com/in/nora', 'job_title' => 'Founder'])
        ->json('data.0.candidates.0.id');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'candidate_id' => $candidate]]])
        ->assertOk()->assertJsonPath('data.0.status', 'applied');

    expect(enrichmentCallLog($this->http)[0])->toBe(['getleadsio.people.enrich.from_email', ['items' => [['email' => 'nora@example.test']]]])
        ->and(savedLinkedIn($this->person))->toBe($typed)
        ->and(writtenTargets($this->person))->toBe(['job_title']);
});

it('keeps a match whose employer links are not company pages', function (): void {
    linkedInMatch($this->calls, 'nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes',
        'currentPosition' => [['position' => 'Dean', 'companyName' => 'Birch Works', 'companyLinkedinUrl' => 'https://www.linkedin.com/company/birch_works']],
        'experience' => [
            ['companyName' => 'Birch University', 'companyLinkedinUrl' => 'https://www.linkedin.com/school/birch-university', 'endDate' => ['year' => 2020]],
            ['companyName' => 'Birch Labs', 'companyLinkedinUrl' => 'https://www.linkedin.com/showcase/birch-labs', 'endDate' => ['year' => 2018]],
        ],
    ]);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.profile', ['name' => 'Nora Reyes', 'title' => 'Dean', 'company' => 'Birch Works']);
});

it('sends the name search a plain name and a plain company label', function (): void {
    $person = resolve(CurrentWorkspace::class)->within($this->workspace, fn (): People => People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Nora “Reyes”',
        'company_id' => Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'site:evil.com "x"'])->id,
        'custom_attributes' => ['emails' => ['info@example.test']],
    ]));
    $this->calls->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000', 'X-Treg-Result-State' => 'empty']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$person->id]])->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()->assertJsonPath('data.0.status', 'no_match');

    expect(enrichmentCallLog($this->http))->toBe([
        ['serper.web.search', ['q' => 'site:linkedin.com/in "Nora Reyes" site evil.com x', 'gl' => 'us', 'hl' => 'en']],
    ]);
});

it('keeps a role address out of the disclosure and every request', function (): void {
    $person = resolve(CurrentWorkspace::class)->within($this->workspace, fn (): People => People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Nora Reyes', 'custom_attributes' => ['emails' => ['info@roleco.test', 'nora@example.test']],
    ]));
    linkedInAddressMisses($this->calls)->push(linkedInResults('https://www.linkedin.com/in/nora-reyes'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('nora-reyes'), 200, ['X-Treg-Cost-Micro' => '4000']);

    $preview = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$person->id]])->assertOk()
        ->assertJsonPath('data.0.disclosure.emails', ['nora@example.test']);
    $run = $this->postJson('/api/v1/enrichments/run', ['ids' => [$preview->json('data.0.id')]])->assertOk()
        ->assertJsonPath('data.0.status', 'review');

    $sent = enrichmentCalls($this->http)->map(fn (Request $request): string => urldecode($request->url()).$request->body());
    expect($sent)->toHaveCount(5)
        ->and(enrichmentCallLog($this->http)[3][1]['q'])->toBe('site:linkedin.com/in "Nora Reyes" example')
        ->and($sent->implode(' ').$preview->getContent().$run->getContent())
        ->not->toContain('info@')
        ->not->toContain('roleco');
});

it('stops before a call that would pass the stated ceiling', function (): void {
    $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '19800']);
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonPath('data.0.disclosure.ceiling_micro', 53455)->json('data.0.id');

    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()
        ->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'ceiling')
        ->assertJsonMissingPath('data.0.candidates');
    enrichmentCall('get-enrichment', ['id' => $id])
        ->assertJsonPath('result.structuredContent.status', 'failed')->assertJsonPath('result.structuredContent.error', 'ceiling');

    expect(enrichmentCallLog($this->http))->toBe([
        ['getleadsio.people.enrich.from_email', ['items' => [['email' => 'nora@example.test']]]],
        ['descovo.people.identity.resolve', ['email' => 'nora@example.test', 'mode' => 'lite']],
    ])
        ->and($this->usage->value('attempts'))->toBe(0)
        ->and(enrichmentRow($this->person)->reserved_month)->toBeNull()
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(19800);
});

it('starts from zero when a row runs again after it stopped at its ceiling', function (): void {
    $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '19800']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()->assertJsonPath('data.0.error', 'ceiling');
    linkedInEmailMiss($this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0']))
        ->push(linkedInHit('nora', ['name' => 'Nora Reyes']), 200, ['X-Treg-Cost-Micro' => '39600'])
        ->push(linkedInProfile('nora'), 200, ['X-Treg-Cost-Micro' => '4000']);

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonMissingPath('data.0.error')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => 'https://www.linkedin.com/in/nora']);

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(6)
        ->and($keys->slice(2, 2)->values()->all())->toBe($keys->take(2)->all())
        ->and(enrichmentRow($this->person)->attempt)->toBe(0)
        ->and(enrichmentRow($this->person)->cost_micro)->toBe(63400)
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(63400);
});

it('fails at its ceiling when a name search cannot afford its first profile', function (): void {
    $miss = fn (string $cost): array => [['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => $cost]];
    $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])->push(...$miss('10000'))->push(...$miss('39600'))
        ->push(linkedInResults('https://www.linkedin.com/in/first'), 200, ['X-Treg-Cost-Micro' => '1000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'ceiling')
        ->assertJsonMissingPath('data.0.candidates');

    expect(array_column(enrichmentCallLog($this->http), 0))->toBe([
        'getleadsio.people.enrich.from_email', 'descovo.people.identity.resolve', 'descovo.people.identity.resolve', 'serper.web.search',
    ])
        ->and($this->usage->value('attempts'))->toBe(0)
        ->and(enrichmentRow($this->person)->cost_micro)->toBe(50600);
});

it('keeps the profiles a name search fetched before its ceiling', function (): void {
    $base = 'https://www.linkedin.com/in/';
    $miss = fn (string $cost): array => [['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => $cost]];
    $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])->push(...$miss('2000'))->push(...$miss('39600'))
        ->push(linkedInResults($base.'first', $base.'second', $base.'third'), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(linkedInProfile('first'), 200, ['X-Treg-Cost-Micro' => '4000'])
        ->push(linkedInProfile('second'), 200, ['X-Treg-Cost-Micro' => '4000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonMissingPath('data.0.error')
        ->assertJsonPath('data.0.candidates.*.values.linkedin', [$base.'first', $base.'second']);

    expect(array_slice(enrichmentCallLog($this->http), 4))->toBe([
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $base.'first']],
        ['harvestapi.linkedin.user.profile.main', ['main' => 'true', 'url' => $base.'second']],
    ])
        ->and($this->usage->value('attempts'))->toBe(1)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(50600);
});

it('builds the match from the finder when the profile call would pass the ceiling', function (): void {
    $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '12000'])
        ->push(linkedInHit('nora', ['name' => 'Nora Reyes']), 200, ['X-Treg-Cost-Micro' => '39600']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonCount(1, 'data.0.candidates')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => 'https://www.linkedin.com/in/nora'])
        ->assertJsonPath('data.0.candidates.0.profile', ['name' => 'Nora Reyes']);

    expect(enrichmentCallLog($this->http))->toHaveCount(3)
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(51600);
});

it('never saves a match built from the finder by itself', function (string $answer): void {
    $finder = ['full_name' => 'Nora Reyes', 'first_name' => 'Nora', 'last_name' => 'Reyes'];
    match ($answer) {
        'another profile' => $this->calls->push(linkedInLead('nora', $finder), 200, ['X-Treg-Cost-Micro' => '855'])
            ->push(linkedInProfile('someone-else', ['firstName' => 'Ella', 'lastName' => 'Stone']), 200, ['X-Treg-Cost-Micro' => '4000']),
        'no profile' => $this->calls->push(linkedInLead('nora', $finder), 200, ['X-Treg-Cost-Micro' => '855'])
            ->push(['status' => 404, 'element' => null, 'error' => 'Profile not found'], 200, ['X-Treg-Cost-Micro' => '4000']),
        'ceiling' => $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
            ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '12000'])
            ->push(linkedInHit('nora', ['name' => 'Nora Reyes', 'first_name' => 'Nora', 'last_name' => 'Reyes']), 200, ['X-Treg-Cost-Micro' => '39600']),
    };
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.evidence.0', __('enrichment::enrichment.evidence.finder'));

    expect(savedLinkedIn($this->person))->toBeEmpty()
        ->and(enrichmentRow($this->person)->written)->toBeNull();
})->with(['another profile', 'no profile', 'ceiling']);

it('shows a renamed profile under the saved link and never saves it by itself', function (): void {
    $saved = 'https://www.linkedin.com/in/old-nora';
    $employer = 'https://www.linkedin.com/company/birch';
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $this->person->update([
        'company_id' => Company::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['linkedin' => [$employer]]])->id,
        'custom_attributes' => ['linkedin' => [$saved]],
    ]));
    $this->calls->push(linkedInProfile('nora-reyes', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyLinkedinUrl' => $employer]],
    ]), 200, ['X-Treg-Cost-Micro' => '4000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values.linkedin', $saved)
        ->assertJsonPath('data.0.candidates.0.evidence.0', __('enrichment::enrichment.evidence.link_renamed'));

    expect(enrichmentRow($this->person)->written)->toBeNull()
        ->and(enrichedTitle($this->person))->toBeNull();
});

it('waits for a company choice, writes nothing for a linked person and answers a repeated apply', function (): void {
    $url = 'https://www.linkedin.com/in/nora';
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $this->person->update(['custom_attributes' => ['linkedin' => [$url]]]));
    $this->calls->push(linkedInProfile('nora', [
        'firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['companyName' => 'Birch Works']],
    ]), 200, ['X-Treg-Cost-Micro' => '4000']);
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id');
    $candidate = $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')->json('data.0.candidates.0.id');

    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'candidate_id' => $candidate]]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonMissingPath('data.0.written');
    $choice = ['items' => [['id' => $id, 'candidate_id' => $candidate, 'company' => ['action' => 'none']]]];
    $receipt = $this->postJson('/api/v1/enrichments/apply', $choice)->assertOk()
        ->assertJsonPath('data.0.status', 'applied')->assertJsonMissingPath('data.0.error')->assertJsonMissingPath('data.0.written')
        ->json('data.0');
    $this->postJson('/api/v1/enrichments/apply', $choice)->assertExactJson(['data' => [$receipt]]);

    expect(enrichmentRow($this->person)->written)->toBeNull()
        ->and(savedLinkedIn($this->person))->toBe([$url])
        ->and($this->person->fresh()->company_id)->toBeNull()
        ->and(Company::query()->withoutGlobalScopes()->where('name', 'Birch Works')->exists())->toBeFalse();
});

it('ends a row applied when nothing is left to save', function (): void {
    $url = 'https://www.linkedin.com/in/nora';
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => $this->person->update([
        'company_id' => Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Birch Group'])->id,
        'custom_attributes' => ['linkedin' => [$url], 'job_title' => 'Director'],
    ]));
    $this->calls->push(linkedInProfile('nora', [
        'firstName' => 'Ella', 'lastName' => 'Stone', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']],
    ]), 200, ['X-Treg-Cost-Micro' => '4000']);
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id');

    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()
        ->assertJsonPath('data.0.status', 'applied')->assertJsonMissingPath('data.0.candidates');

    expect(enrichmentRow($this->person)->written)->toBeNull()
        ->and(enrichedTitle($this->person))->toBe('Director');
});

it('never offers a field it wrote before', function (): void {
    $person = enrichablePerson($this->user, 'nora@birch.test', 'Nora Reyes');
    $profile = ['firstName' => 'Nora', 'lastName' => 'Reyes', 'currentPosition' => [['position' => 'Founder', 'companyName' => 'Birch Works']]];
    linkedInMatch($this->calls, 'nora', $profile, ['org_domain' => 'birch.test'])
        ->push(linkedInProfile('nora', $profile), 200, ['X-Treg-Cost-Micro' => '4000']);
    $payload = ['kind' => 'people.linkedin', 'record_ids' => [$person->id]];
    $id = $this->postJson('/api/v1/enrichments', $payload)->json('data.0.id');
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonPath('data.0.written', ['linkedin', 'job_title']);
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'company' => ['action' => 'none']]]])->assertOk()
        ->assertJsonPath('data.0.status', 'applied');
    $this->putJson('/api/v1/people/'.$person->id, ['custom_attributes' => ['job_title' => null]])->assertOk();

    $this->postJson('/api/v1/enrichments', $payload)->assertOk()->assertJsonPath('data.0.status', 'applied');
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id], 'again' => true])->assertOk()
        ->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values', ['linkedin' => 'https://www.linkedin.com/in/nora', 'company' => '']);

    expect(enrichedTitle($person))->toBeNull();
});

it('writes nothing when a chosen field fails validation', function (): void {
    $title = $this->person->customAttributes()->where('code', 'job_title')->firstOrFail();
    $title->update(['settings' => [...$title->settings->toArray(), 'unique_per_entity_type' => true]]);
    resolve(CurrentWorkspace::class)->within($this->workspace, fn (): bool => enrichablePerson($this->user, 'sam@example.test')
        ->update(['custom_attributes' => ['emails' => ['sam@example.test'], 'job_title' => 'Founder']]));
    linkedInMatch($this->calls, 'nora', ['firstName' => 'Ella', 'lastName' => 'Stone', 'currentPosition' => [['position' => 'Founder']]]);
    $id = $this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id');
    $this->postJson('/api/v1/enrichments/run', ['ids' => [$id]])->assertOk()->assertJsonPath('data.0.status', 'review');

    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $id, 'fields' => ['linkedin', 'job_title']]]])->assertOk()
        ->assertJsonPath('data.0.status', 'review')->assertJsonPath('data.0.error', 'stale');

    expect(savedLinkedIn($this->person))->toBeEmpty()
        ->and(enrichedTitle($this->person))->toBeNull()
        ->and(enrichmentRow($this->person)->written)->toBeNull();
});

it('reads a provider hit with an unreadable link as a miss', function (): void {
    $this->calls->push(linkedInLead(null), 200, ['X-Treg-Cost-Micro' => '0'])
        ->push(linkedInHit('nora', ['url' => 'https://example.test/nora']), 200, ['X-Treg-Cost-Micro' => '1000'])
        ->push(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty', 'X-Treg-Cost-Micro' => '0'])
        ->push(linkedInResults(), 200, ['X-Treg-Cost-Micro' => '1000']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertOk()->assertJsonPath('data.0.status', 'no_match');

    expect(array_column(enrichmentCallLog($this->http), 0))->toBe([
        'getleadsio.people.enrich.from_email', 'descovo.people.identity.resolve', 'descovo.people.identity.resolve', 'serper.web.search',
    ]);
});
