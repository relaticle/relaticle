<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\FetchTool;
use App\Mcp\Tools\SearchTool;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PhoneSearch;
use App\Support\RichTextSearch;
use Illuminate\Support\Str;
use Illuminate\Testing\Fluent\AssertableJson;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(SearchTool::class, FetchTool::class, PhoneSearch::class, RichTextSearch::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
    $this->actingAs($this->user);
});

it('searches across companies and people and returns canonical urls', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Contact']);

    $base = rtrim((string) config('app.url'), '/');
    $slug = $this->workspace->slug;

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'Acme', 'limit' => 5])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use ($base, $slug, $company): void {
            $json->has('results', 2)
                ->has('results.0', fn (AssertableJson $row): AssertableJson => $row
                    // The workspace slug is what makes the URL openable in a browser;
                    // without it Filament answers 404 even for the record's owner.
                    ->where('url', "{$base}/app/{$slug}/companies/{$company->getKey()}")
                    ->has('title')
                    ->has('snippet')
                    ->has('type')
                    ->etc()
                )
                ->has('count')
                ->etc();
        });
});

it('fetches every url the search tool publishes', function (): void {
    Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Contact']);
    Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Acme onboarding']);
    Note::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Acme call notes']);

    $results = [];

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'Acme', 'limit' => 5])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use (&$results): void {
            $results = $json->toArray()['results'];
            $json->etc();
        });

    expect($results)->toHaveCount(4);

    foreach ($results as $result) {
        RelaticleServer::actingAs($this->user)
            ->tool(FetchTool::class, ['url' => $result['url']])
            ->assertOk()
            ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
                ->where('type', $result['type'])
                ->etc());
    }
});

it('returns empty results for no matches', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'ZZZnonexistent999'])
        ->assertOk()
        ->assertStructuredContent([
            'results' => [],
            'count' => 0,
            'truncated' => [
                'company' => false,
                'person' => false,
                'opportunity' => false,
                'task' => false,
                'note' => false,
            ],
        ]);
});

it('searches custom attributes and treats wildcard characters literally', function (): void {
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Literal Match']);
    $other = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Wildcard Decoy']);

    $emails = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->firstOrFail();

    $person->saveCustomAttributeValue($emails, ['sales_100%@example.com']);
    $other->saveCustomAttributeValue($emails, ['salesX1000@example.com']);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'sales_100%'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', 1)
            ->where('results.0.title', 'Literal Match')
            ->etc());
});

it('leaves a link field out of the search, so a linked record never matches by id', function (): void {
    TenantContextService::setTenantId($this->workspace->getKey());

    $field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendor', RelationshipCardinality::ManyToMany);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Searchable Vendor']);
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Linked Person']);

    $person->update(['custom_attributes' => [$field->code => [$company->getKey()]]]);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => (string) $company->getKey()])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', 1)
            ->where('results.0.title', 'Searchable Vendor')
            ->etc());

    $reference = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'people', 'name' => 'Reference', 'code' => 'reference', 'type' => 'text']);
    $person->saveCustomAttributeValue($reference, "Vendor ref {$company->getKey()}");

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => (string) $company->getKey()])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', 2)
            ->where('results.1.snippet', "Vendor ref {$company->getKey()}")
            ->etc());
});

it('returns the closest name first', function (): void {
    foreach (['Casa Nova', 'Nova Labs', 'Nova'] as $name) {
        Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => $name]);
    }

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'nova'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('results.0.title', 'Nova')
            ->where('results.1.title', 'Nova Labs')
            ->where('results.2.title', 'Casa Nova')
            ->etc());
});

it('reports per-entity truncation and orders results deterministically', function (): void {
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Match Beta', 'updated_at' => now()]);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Match Alpha', 'updated_at' => now()->subDay()]);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'Match', 'limit' => 1])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->where('results.0.title', 'Match Beta')
            ->where('truncated.person', true)
            ->etc());
});

it('applies the current workspace predicate before limiting and truncating matches', function (): void {
    $otherWorkspace = Workspace::factory()->create();

    People::factory()->for($otherWorkspace)->create(['name' => 'Match Aardvark']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Match Zebra']);
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Match Zulu']);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'Match', 'limit' => 1])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', 1)
            ->where('results.0.title', 'Match Zebra')
            ->where('truncated.person', true)
            ->etc());
});

it('fetches a company record by canonical url and returns the full payload', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Corp']);
    $base = rtrim((string) config('app.url'), '/');
    $url = "{$base}/app/{$this->workspace->slug}/companies/{$company->getKey()}";

    RelaticleServer::actingAs($this->user)
        ->tool(FetchTool::class, ['url' => $url])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use ($company, $url): void {
            $json->where('type', 'company')
                ->where('url', $url)
                ->where('data.id', $company->getKey())
                ->etc();
        });
});

it('returns an error for unknown urls', function (): void {
    RelaticleServer::actingAs($this->user)
        ->tool(FetchTool::class, ['url' => 'https://example.com/nope'])
        ->assertHasErrors();
});

it('returns an error when the record does not exist', function (): void {
    $base = rtrim((string) config('app.url'), '/');

    RelaticleServer::actingAs($this->user)
        ->tool(FetchTool::class, ['url' => "{$base}/app/{$this->workspace->slug}/companies/01HZZZZZZZZZZZZZZZZZZZZZZZ"])
        ->assertHasErrors();
});

it('rejects search queries longer than 255 characters', function (): void {
    $oversize = str_repeat('a', 256);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => $oversize])
        ->assertHasErrors(['query']);
});

it('returns sanitized fetch payload without internal columns', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme Corp']);
    $base = rtrim((string) config('app.url'), '/');
    $url = "{$base}/app/{$this->workspace->slug}/companies/{$company->getKey()}";

    RelaticleServer::actingAs($this->user)
        ->tool(FetchTool::class, ['url' => $url])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json): void {
            $json->has('data')
                ->where('data', function (mixed $data): bool {
                    expect($data)->not->toHaveKey('deleted_at');
                    expect($data)->not->toHaveKey('creation_source');

                    return true;
                })
                ->etc();
        });
});

it('finds a phone typed in any format and shows it as the snippet', function (string $query, int $count): void {
    $phone = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'people', 'phone_number');
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ana Phone'])->saveCustomAttributeValue($phone, ['+1 (415) 555-0100']);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => $query])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', $count)
            ->when($count === 1, fn (AssertableJson $json): AssertableJson => $json->where('results.0.snippet', fn (string $snippet): bool => Str::numbers($snippet) === '14155550100'))
            ->etc());
})->with([
    'dashes' => ['415-555-0100', 1],
    'brackets and spaces' => ['(415) 555 0100', 1],
    'fewer than seven digits' => ['415 555', 0],
]);

it('does not match phone digits held by a field that is not a phone', function (): void {
    $emails = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'people', 'emails');
    People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Cy Email'])->saveCustomAttributeValue($emails, ['cy-415-555-0100@example.com']);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => '(415) 555 0100'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', 0)
            ->etc());
});

it('finds a note by a word in its body but never by its markup', function (string $query, int $count): void {
    $body = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'note', 'body');
    Note::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Call recap'])
        ->saveCustomAttributeValue($body, '<p>Send a sample crate of <strong>kumquat</strong> to R&amp;D before the review.</p>');

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => $query])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', $count)
            ->etc());
})->with([
    'a word in the body' => ['kumquat', 1],
    'an escaped ampersand' => ['R&D', 1],
    'a tag name' => ['strong', 0],
]);

it('returns each result id and a snippet around the text that matched', function (): void {
    $body = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'note', 'body');
    $note = Note::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Call recap']);
    $note->saveCustomAttributeValue($body, '<p>'.str_repeat('Opening small talk about the weather. ', 3).'Send a sample crate of <strong>kumquat</strong> to R&amp;D before the &lt;review&gt;.</p>');
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Kumquat Farms']);
    $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Maria Lopez']);
    $person->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'people', 'emails'), ['maria@kumquat.io']);

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'KUMQUAT'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', 3)
            ->where('results.0.id', $company->getKey())
            ->where('results.0.snippet', 'Kumquat Farms')
            ->where('results.1.id', $person->getKey())
            ->where('results.1.snippet', 'maria@kumquat.io')
            ->where('results.2.id', $note->getKey())
            ->where('results.2.title', 'Call recap')
            ->where('results.2.snippet', 'the weather. Send a sample crate of kumquat to R&D before the <review>.')
            ->etc());
});

it('never takes a snippet from a field the search leaves out', function (): void {
    $retired = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'note', 'name' => 'Retired', 'code' => 'retired', 'type' => 'text']);
    $labels = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'note', 'name' => 'Labels', 'code' => 'labels', 'type' => 'tags-input']);
    $summary = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'note', 'name' => 'Summary', 'code' => 'summary', 'type' => 'text']);
    $note = Note::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Call recap']);
    $note->saveCustomAttributeValue($retired, 'Old kumquat pricing');
    $note->saveCustomAttributeValue($labels, ['kumquat']);
    $note->saveCustomAttributeValue($summary, 'Kumquat crate ships Monday.');
    $retired->forceFill(['active' => false])->save();

    RelaticleServer::actingAs($this->user)
        ->tool(SearchTool::class, ['query' => 'kumquat'])
        ->assertOk()
        ->assertStructuredContent(fn (AssertableJson $json): AssertableJson => $json
            ->has('results', 1)
            ->where('results.0.snippet', 'Kumquat crate ships Monday.')
            ->etc());
});
