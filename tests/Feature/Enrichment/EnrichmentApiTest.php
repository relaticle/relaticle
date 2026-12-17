<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Mcp\Tools\Enrichment\ListEnrichmentsTool;
use App\Models\User;
use Filament\Facades\Filament;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Queue\MaxAttemptsExceededException;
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
    $this->hit = ['X-Treg-Cost-Micro' => '19800'];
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
    $this->calls->push(linkedInHit('NORA/?ref=lookup', ['name' => 'Nora Reyes', 'photo' => 'private.jpg']), 200, $this->hit);
    $item = $this->postJson('/api/v1/enrichments', $this->payload)->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'pending')
        ->assertJsonPath('data.0.record_id', $this->person->id)
        ->assertJsonPath('data.0.disclosure.notice', __('enrichment::enrichment.live', ['limit' => 500]))
        ->assertJsonPath('data.0.disclosure.email', 'nora@example.test')
        ->assertJsonPath('data.0.disclosure.recipients', ['Descovo via Treg', 'HarvestAPI via Treg'])
        ->assertJsonPath('data.0.disclosure.ceiling_micro', 82600)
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
    $this->http->assertSentCount(2);
});

it('discovers and completes the whole MCP workflow with no web session', function (): void {
    $this->calls->push(linkedInHit('NORA/?ref=lookup', ['name' => 'Nora Reyes', 'photo' => 'private.jpg']), 200, $this->hit);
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
    $this->calls->push(linkedInHit(), 200, $this->hit)
        ->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true']);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    enrichmentRow($this->person)->update(['status' => EnrichmentStatus::Running, 'candidates' => null, 'reserved_month' => '2026-12-01']);
    new LookUpEnrichment($ids['ids'][0], $this->workspace->id)->failed(new MaxAttemptsExceededException('worker died'));
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Failed);

    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review')
        ->assertJsonPath('data.0.candidates.0.values.linkedin', 'https://www.linkedin.com/in/nora');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(2)
        ->and($keys[1])->toBe($keys[0])
        ->and(DB::table('enrichment_spend')->sole()->spent_micro)->toBe(19800)
        ->and($this->usage->value('attempts'))->toBe(1);
});

it('asks for a new key after the provider lost a paid answer', function (): void {
    $this->calls->push(['error' => 'idempotency_result_gone'], 410)->push(linkedInHit(), 200, $this->hit);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'failed');
    expect(enrichmentRow($this->person)->attempt)->toBe(1);
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(2)->and($keys[1])->not->toBe($keys[0]);
});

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
    $this->calls->push(linkedInHit(), 200, $this->hit);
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
        ->and(enrichmentCallKeys($this->http))->toHaveCount(1);
});

it('recovers a row whose job was lost', function (): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $this->calls->push(linkedInHit(), 200, $this->hit)->push(linkedInHit('sam'), 200, $this->hit)
        ->push(linkedInHit(), 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Idempotent-Replay' => 'true']);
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
    expect($keys)->toHaveCount(3)
        ->and($keys[2])->toBe($keys[0])
        ->and($this->usage->value('attempts'))->toBe(2);
});

it('releases a match once when a stale failure lands on a row that runs again', function (string $answer): void {
    $this->travelTo('2026-12-17 10:00:00 UTC');
    $second = enrichablePerson($this->user, 'sam@example.test');
    [$kept, $lost] = $this->postJson('/api/v1/enrichments', ['kind' => 'people.linkedin', 'record_ids' => [$this->person->id, $second->id]])
        ->assertOk()->json('data.*.id');
    $stale = new LookUpEnrichment($lost, $this->workspace->id);
    $this->calls->push(linkedInHit(), 200, $this->hit)->pushResponse(function () use ($stale, $answer): PromiseInterface {
        $stale->failed(new MaxAttemptsExceededException('worker died'));

        return $answer === 'match'
            ? Http::response(linkedInHit('sam'), 200, $this->hit)
            : Http::response(['data' => ['data' => []]], 200, ['X-Treg-Result-State' => 'empty']);
    });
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
    $this->calls->push(linkedInHit(), 200, $this->hit)->push(linkedInHit(), 200, $this->hit);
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
    expect($keys)->toHaveCount(2)->and($keys[1])->not->toBe($keys[0]);
});

it('refuses to run an applied row again while its link is filled', function (): void {
    $this->calls->push(linkedInHit(), 200, $this->hit);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    $candidate = $this->postJson('/api/v1/enrichments/run', $ids)->json('data.0.candidates.0.id');
    $this->postJson('/api/v1/enrichments/apply', ['items' => [['id' => $ids['ids'][0], 'candidate_id' => $candidate]]])
        ->assertJsonPath('data.0.status', 'applied');
    Queue::fake();

    $this->postJson('/api/v1/enrichments/run', $ids + ['again' => true])->assertOk()
        ->assertJsonPath('data.0.status', 'applied')->assertJsonPath('data.0.error', 'not_eligible');
    enrichmentCall('run-enrichment', $ids + ['again' => true])
        ->assertJsonPath('result.structuredContent.items.0.status', 'applied')
        ->assertJsonPath('result.structuredContent.items.0.error', 'not_eligible');

    Queue::assertNothingPushed();
    expect(enrichmentRow($this->person)->status)->toBe(EnrichmentStatus::Applied)
        ->and(enrichmentRow($this->person)->attempt)->toBe(0)
        ->and(enrichmentRow($this->person)->error)->toBeNull();
    $this->getJson('/api/v1/enrichments?status=applied')->assertJsonCount(1, 'data');
    expect(enrichmentCallKeys($this->http))->toHaveCount(1);
});

it('runs a missed row again only after its inputs change', function (): void {
    linkedInEmailMiss(linkedInEmailMiss($this->calls))
        ->push(['status' => 200, 'elements' => []], 200, ['X-Treg-Cost-Micro' => '0', 'X-Treg-Result-State' => 'empty'])
        ->push(linkedInHit(), 200, $this->hit);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];

    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'no_match')->assertJsonMissingPath('data.0.candidates');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'no_match');
    $this->postJson('/api/v1/enrichments', $this->payload)->assertJsonPath('data.0.status', 'no_match');
    expect(enrichmentCallKeys($this->http))->toHaveCount(3);

    $this->putJson('/api/v1/people/'.$this->person->id, ['custom_attributes' => ['emails' => ['nora.reyes@example.test']]])->assertOk();
    $this->postJson('/api/v1/enrichments', $this->payload)->assertJsonPath('data.0.id', $ids['ids'][0])->assertJsonPath('data.0.status', 'pending');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(4)->and($keys->unique())->toHaveCount(4);
});

it('never suggests a dismissed profile again', function (): void {
    $this->calls->push(linkedInHit(), 200, $this->hit)->push(linkedInHit(), 200, $this->hit);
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
    expect(enrichmentCallKeys($this->http)->unique())->toHaveCount(2);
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
    $this->calls->pushFailedConnection()->push(linkedInHit(), 200, $this->hit);
    $ids = ['ids' => [$this->postJson('/api/v1/enrichments', $this->payload)->json('data.0.id')]];
    enrichmentCall('dismiss-enrichment', $ids)->assertJsonPath('result.structuredContent.items.0.status', 'dismissed');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'dismissed');
    $this->http->assertNothingSent();

    $this->postJson('/api/v1/enrichments/run', $ids + ['again' => true])
        ->assertJsonPath('data.0.status', 'failed')->assertJsonPath('data.0.error', 'failed');
    $this->getJson('/api/v1/enrichments/'.$ids['ids'][0])->assertJsonPath('data.status', 'failed');
    $this->postJson('/api/v1/enrichments/run', $ids)->assertJsonPath('data.0.status', 'review');

    $keys = enrichmentCallKeys($this->http);
    expect($keys)->toHaveCount(2)->and($keys[1])->toBe($keys[0]);
});

it('lets another member save a match', function (): void {
    $this->calls->push(linkedInHit(), 200, $this->hit);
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
    $this->calls->push(linkedInHit(), 200, $this->hit);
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
    $this->calls->push(linkedInHit('nora', ['name' => 'Nora Reyes']), 200, $this->hit);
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
