<?php

declare(strict_types=1);

use App\Actions\Company\CreateCompany;
use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\Opportunity\CreateOpportunity;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;
use Relaticle\Chat\Livewire\Chat\ChatInterface;
use Relaticle\Chat\Queries\ConversationMessagesQuery;
use Relaticle\Chat\Services\Tools\CustomAttributesDisplayFormatter;
use Relaticle\Chat\Services\Tools\DisplayFieldSelector;
use Relaticle\Chat\Storage\SupersededAwareConversationStore;
use Relaticle\Chat\Support\DisplayBlocks;
use Relaticle\Chat\Tools\Company\GetCompanyTool;
use Relaticle\Chat\Tools\Company\ListCompaniesTool;
use Relaticle\Chat\Tools\Opportunity\GetOpportunityTool;
use Relaticle\Chat\Tools\Opportunity\ListOpportunitiesTool;
use Relaticle\Chat\Tools\Task\GetTaskTool;
use Relaticle\Chat\Tools\Task\ListTasksTool;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\ChatDocument;
use Tests\Helpers\RecordFieldFixture;

mutates(CustomAttributesDisplayFormatter::class);
mutates(DisplayFieldSelector::class);
mutates(DisplayBlocks::class);
mutates(ListCompaniesTool::class);
mutates(GetCompanyTool::class);
mutates(ListOpportunitiesTool::class);
mutates(GetOpportunityTool::class);
mutates(ListTasksTool::class);
mutates(GetTaskTool::class);
mutates(ConversationMessagesQuery::class);
mutates(SupersededAwareConversationStore::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
});

/**
 * Create a text custom attribute and force its display settings, which
 * UpdateCustomAttribute deliberately does not expose.
 *
 * @param  array<string, mixed>  $settings
 */
function seedDisplayField(User $user, string $entityType, string $code, string $name, array $settings = []): CustomAttribute
{
    $field = app(CreateCustomAttribute::class)->execute($user, [
        'entity_type' => $entityType,
        'name' => $name,
        'code' => $code,
        'type' => 'text',
    ]);

    $field->settings = CustomAttributeSettingsData::from($settings);
    $field->save();

    return $field->refresh();
}

/**
 * @return array<string, mixed>|null
 */
function displayBlockOf(string $toolJson): ?array
{
    $decoded = json_decode($toolJson, true);

    return is_array($decoded) && is_array($decoded['display_block'] ?? null)
        ? $decoded['display_block']
        : null;
}

/**
 * @param  array<string, mixed>  $block
 * @return list<string>
 */
function blockColumnKeys(array $block): array
{
    /** @var list<array{key: string, label: string}> $columns */
    $columns = $block['columns'] ?? [];

    return array_map(static fn (array $column): string => (string) $column['key'], $columns);
}

/**
 * @param  array<string, mixed>  $block
 * @return list<string>
 */
function blockFieldLabels(array $block): array
{
    /** @var list<array{label: string, value: ?string, type: string}> $fields */
    $fields = $block['fields'] ?? [];

    return array_map(static fn (array $field): string => (string) $field['label'], $fields);
}

/**
 * @param  array<string, mixed>  $block
 */
function blockFieldValue(array $block, string $label): ?string
{
    /** @var list<array{label: string, value: string, type: string}> $fields */
    $fields = $block['fields'] ?? [];

    foreach ($fields as $field) {
        if ($field['label'] === $label) {
            return $field['value'];
        }
    }

    return null;
}

/**
 * The chip/link list a typed card field carries alongside its joined string.
 *
 * @param  array<string, mixed>  $block
 * @return list<string>|null
 */
function blockFieldValues(array $block, string $label): ?array
{
    /** @var list<array{label: string, value: string, type: string, values?: list<string>}> $fields */
    $fields = $block['fields'] ?? [];

    foreach ($fields as $field) {
        if ($field['label'] === $label) {
            return $field['values'] ?? null;
        }
    }

    return null;
}

/**
 * Force the display settings of a field the workspace already has, which no action
 * exposes. Sibling of seedDisplayField() for the system-defined fields.
 *
 * @param  array<string, mixed>  $settings
 */
function forceDisplaySettings(User $user, string $entityType, string $code, array $settings = []): CustomAttribute
{
    $field = CustomAttribute::query()
        ->where('tenant_id', $user->currentWorkspace->getKey())
        ->where('entity_type', $entityType)
        ->where('code', $code)
        ->firstOrFail();

    $field->settings = CustomAttributeSettingsData::from([
        'additional' => $field->settings->additional,
        ...$settings,
    ]);
    $field->save();

    return $field->refresh();
}

/**
 * The persisted tool results of one read-tool call carrying a block.
 *
 * @return list<array<string, mixed>>
 */
function blockToolResults(string $callId = 'toolu_block_1'): array
{
    return [[
        'id' => $callId,
        'name' => 'ListCompaniesTool',
        'arguments' => [],
        'result' => json_encode([
            'data' => [['id' => '01ABC', 'type' => 'companies', 'attributes' => ['name' => 'Acme'], 'url' => '/r/company/01ABC']],
            'display_block' => [
                'block' => 'records_table',
                'title' => 'Companies',
                'type' => 'company',
                'columns' => [['key' => 'name', 'label' => 'Name']],
                'rows' => [['id' => '01ABC', 'url' => '/r/company/01ABC', 'cells' => ['name' => 'Acme']]],
                'total' => 1,
            ],
        ]),
    ]];
}

/**
 * @param  list<array<string, mixed>>  $toolResults
 */
function seedBlockConversation(User $user, array $toolResults): string
{
    $conversationId = (string) Str::uuid7();

    DB::table('agent_conversations')->insert([
        'id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $user->currentWorkspace->getKey(),
        'title' => 'Blocks',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $base = [
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'usage' => '{}',
        'meta' => '{}',
    ];

    DB::table('agent_conversation_messages')->insert([
        ...$base,
        'id' => (string) Str::ulid(),
        'role' => 'user',
        'content' => 'list my companies',
        'steps' => '[]',
        'created_at' => now()->subMinute(),
        'updated_at' => now()->subMinute(),
    ]);

    DB::table('agent_conversation_messages')->insert([
        ...$base,
        'id' => (string) Str::ulid(),
        'role' => 'assistant',
        'content' => 'Here are your companies.',
        'steps' => storedToolSteps($toolResults),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $conversationId;
}

// --- (a) list tool emits a records_table block ---

it('returns a records_table block with reference urls and formatted cells', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'company', 'segment', 'Segment');

    $company = app(CreateCompany::class)->execute($user, [
        'name' => 'Acme',
        'custom_attributes' => ['segment' => 'Enterprise'],
    ]);

    $block = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request([])));

    expect($block)->not->toBeNull()
        ->and($block['block'])->toBe('records_table')
        ->and($block['type'])->toBe('company')
        ->and($block['title'])->toBe('Companies')
        ->and($block['total'])->toBe(1)
        ->and(blockColumnKeys($block))->toContain('name', 'segment')
        ->and($block['rows'])->toHaveCount(1)
        ->and($block['rows'][0]['id'])->toBe((string) $company->getKey())
        ->and($block['rows'][0]['url'])->toBe("/r/company/{$company->getKey()}")
        ->and($block['rows'][0]['cells']['name'])->toBe('Acme')
        ->and($block['rows'][0]['cells']['segment'])->toBe('Enterprise');
});

it('carries the sort the table was read with, and none when the call named none', function (): void {
    Company::factory()->count(2)->for($this->user->currentWorkspace)->create();

    $sorted = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request(['sort' => '-created_at'])));
    $unsorted = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request([])));

    expect($sorted['sort'])->toBe('-created_at')
        ->and($unsorted['sort'])->toBeNull();
});

it('keeps the model-facing rows under data alongside the block', function (): void {
    $user = $this->user;

    app(CreateCompany::class)->execute($user, ['name' => 'Acme']);

    $decoded = json_decode(app(ListCompaniesTool::class)->handle(new Request([])), true);

    expect($decoded)->toHaveKeys(['data', 'display_block'])
        ->and($decoded['data'])->toHaveCount(1)
        ->and($decoded['data'][0]['attributes']['name'])->toBe('Acme')
        ->and($decoded['data'][0]['url'])->toBe("/r/company/{$decoded['data'][0]['id']}");
});

// --- (a2) the block carries the whole page, and the remainder is explicit ---

it('carries every row of the page in the block, never a slice of it, in the same order as data', function (): void {
    $user = $this->user;

    Company::factory()->count(15)->for($user->currentWorkspace)->create();

    $payload = json_decode(app(ListCompaniesTool::class)->handle(new Request(['per_page' => 15])), true);

    $dataIds = array_column($payload['data'], 'id');
    $rowIds = array_column($payload['display_block']['rows'], 'id');

    expect($payload['data'])->toHaveCount(15)
        ->and($payload['display_block']['rows'])->toHaveCount(15)
        ->and($rowIds)->toBe($dataIds);
});

it('reports has_more true and next_page set on a first page with a remainder', function (): void {
    $user = $this->user;

    Company::factory()->count(15)->for($user->currentWorkspace)->create();

    $payload = json_decode(app(ListCompaniesTool::class)->handle(new Request([])), true);

    expect($payload['has_more'])->toBeTrue()
        ->and($payload['next_page'])->toBe(2);
});

it('reports has_more true and next_page 3 on a middle page', function (): void {
    $user = $this->user;

    Company::factory()->count(25)->for($user->currentWorkspace)->create();

    $payload = json_decode(app(ListCompaniesTool::class)->handle(new Request(['page' => 2])), true);

    expect($payload['has_more'])->toBeTrue()
        ->and($payload['next_page'])->toBe(3);
});

it('reports has_more false and next_page null on the last page', function (): void {
    $user = $this->user;

    Company::factory()->count(15)->for($user->currentWorkspace)->create();

    $payload = json_decode(app(ListCompaniesTool::class)->handle(new Request(['page' => 2])), true);

    expect($payload['has_more'])->toBeFalse()
        ->and($payload['next_page'])->toBeNull();
});

it('carries open_url on the block only when has_more is true', function (): void {
    $user = $this->user;
    $workspace = $user->currentWorkspace;

    Company::factory()->count(15)->for($workspace)->create();

    $firstPage = json_decode(app(ListCompaniesTool::class)->handle(new Request([])), true);
    $lastPage = json_decode(app(ListCompaniesTool::class)->handle(new Request(['page' => 2])), true);

    expect($firstPage['display_block'])->toHaveKey('open_url')
        ->and($firstPage['display_block']['open_url'])->toBe(CompanyResource::getUrl('index', panel: 'app', tenant: $workspace))
        ->and($lastPage['display_block'])->not->toHaveKey('open_url');
});

it('reports the paginator offset in from on page 2', function (): void {
    $user = $this->user;

    Company::factory()->count(15)->for($user->currentWorkspace)->create();

    $payload = json_decode(app(ListCompaniesTool::class)->handle(new Request(['page' => 2])), true);

    expect($payload['display_block']['from'])->toBe(11);
});

// --- (b) show tool emits a record_card block ---

it('returns a record_card block for a single record', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'company', 'segment', 'Segment');

    $company = app(CreateCompany::class)->execute($user, [
        'name' => 'Acme',
        'custom_attributes' => ['segment' => 'Enterprise'],
    ]);

    $block = displayBlockOf(app(GetCompanyTool::class)->handle(new Request(['id' => (string) $company->getKey()])));

    expect($block)->not->toBeNull()
        ->and($block['block'])->toBe('record_card')
        ->and($block['type'])->toBe('company')
        ->and($block['title'])->toBe('Acme')
        ->and($block['url'])->toBe("/r/company/{$company->getKey()}")
        ->and(blockFieldLabels($block))->toContain('Segment')
        ->and($block['fields'][0])->toHaveKeys(['label', 'value', 'type']);
});

it('shows a stored date-time on the calendar day of the viewer', function (): void {
    $user = $this->user;
    $user->forceFill(['timezone' => 'America/Los_Angeles'])->save();
    $dueDate = forceDisplaySettings($user, 'task', 'due_date');
    $task = Task::factory()->for($user->currentWorkspace)->create(['title' => 'Call Ana']);
    $task->saveCustomAttributeValue($dueDate, '2026-10-02 01:00:00');

    $block = displayBlockOf(app(GetTaskTool::class)->handle(new Request(['id' => (string) $task->getKey()])));

    expect(blockFieldValue($block, $dueDate->name))->toBe('Oct 1, 2026');
});

// --- block values are capped: the envelope is persisted forever ---

it('caps a long free-text value harder in a table cell than on a card', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'company', 'briefing', 'Briefing');

    $long = str_repeat("Quarterly review notes.\n", 900).'SENTINEL_TAIL';

    $company = app(CreateCompany::class)->execute($user, [
        'name' => 'Acme',
        'custom_attributes' => ['briefing' => $long],
    ]);

    $table = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request([])));
    $card = displayBlockOf(app(GetCompanyTool::class)->handle(new Request(['id' => (string) $company->getKey()])));

    $cell = $table['rows'][0]['cells']['briefing'];
    $cardValue = blockFieldValue($card, 'Briefing');

    expect(mb_strlen($long))->toBeGreaterThan(20000)
        ->and($cell)->not->toContain('SENTINEL_TAIL')
        ->and($cell)->not->toContain("\n")
        ->and(mb_strlen($cell))->toBeLessThanOrEqual(123)
        ->and($cardValue)->not->toBeNull()
        ->and($cardValue)->not->toContain('SENTINEL_TAIL')
        ->and($cardValue)->not->toContain("\n")
        ->and(mb_strlen((string) $cardValue))->toBeLessThanOrEqual(503)
        ->and(mb_strlen((string) $cardValue))->toBeGreaterThan(123);
});

// --- a custom attribute may be coded like the core column ---

it('keeps the core column single when a custom attribute shares its code', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'company', 'name', 'Legal Name');

    app(CreateCompany::class)->execute($user, [
        'name' => 'Acme',
        'custom_attributes' => ['name' => 'Acme Holdings GmbH'],
    ]);

    $table = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request([])));

    expect(array_count_values(blockColumnKeys($table))['name'])->toBe(1)
        ->and($table['rows'][0]['cells']['name'])->toBe('Acme');
});

it('keeps the core column single when a same-coded custom attribute is promoted', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'company', 'name', 'Legal Name');

    app(CreateCompany::class)->execute($user, [
        'name' => 'Acme',
        'custom_attributes' => ['name' => 'Acme Holdings GmbH'],
    ]);

    $table = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request(['sort' => '-name'])));

    expect(array_count_values(blockColumnKeys($table))['name'])->toBe(1)
        ->and($table['rows'][0]['cells']['name'])->toBe('Acme');
});

// --- the row links from the core column, wherever promotion moved it ---

it('names the core column even when a promoted field leads the table', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'opportunity', 'deal_source', 'Deal Source');
    pushPastRelaColumnCap($user, 'opportunity', 'deal_source');

    app(CreateOpportunity::class)->execute($user, [
        'name' => 'Big deal',
        'custom_attributes' => ['deal_source' => 'Referral'],
    ]);

    $block = displayBlockOf(app(ListOpportunitiesTool::class)->handle(new Request(['sort' => '-deal_source'])));

    expect(blockColumnKeys($block)[0])->toBe('deal_source')
        ->and($block['core'])->toBe('name')
        ->and($block['rows'][0]['cells'][$block['core']])->toBe('Big deal');
});

it('names title as the core column on an entity that has no name', function (): void {
    $user = $this->user;

    Task::factory()->for($user->currentWorkspace)->create(['title' => 'Call Acme']);

    $block = displayBlockOf(app(ListTasksTool::class)->handle(new Request([])));

    expect($block['core'])->toBe('title')
        ->and($block['rows'][0]['cells']['title'])->toBe('Call Acme');
});

// --- an empty result must not paint a headless table ---

it('emits no block when the list matches no records', function (): void {
    $user = $this->user;

    $decoded = json_decode(app(ListCompaniesTool::class)->handle(new Request([])), true);

    expect($decoded['data'])->toBe([])
        ->and($decoded)->not->toHaveKey('display_block');
});

// --- the cap is for free-form prose, not for values a card renders as links ---

it('keeps a long link value whole so a card href cannot break', function (): void {
    $user = $this->user;

    forceDisplaySettings($user, 'company', 'linkedin');

    $long = 'https://example.com/?ref='.str_repeat('a', 600);

    $company = app(CreateCompany::class)->execute($user, [
        'name' => 'Acme',
        'custom_attributes' => ['linkedin' => [$long]],
    ]);

    $card = displayBlockOf(app(GetCompanyTool::class)->handle(new Request(['id' => (string) $company->getKey()])));

    expect(blockFieldValue($card, 'LinkedIn'))->toBe($long)
        ->and(blockFieldValues($card, 'LinkedIn'))->toBe([$long]);
});

it('carries choice option names as a values list so the card renders chips', function (): void {
    $user = $this->user;

    $stage = forceDisplaySettings($user, 'opportunity', 'stage');
    $option = $stage->options->first();

    $opportunity = app(CreateOpportunity::class)->execute($user, [
        'name' => 'Big deal',
        'custom_attributes' => ['stage' => (string) $option->getKey()],
    ]);

    $card = displayBlockOf(app(GetOpportunityTool::class)->handle(new Request(['id' => (string) $opportunity->getKey()])));

    expect(blockFieldValue($card, $stage->name))->toBe($option->name)
        ->and(blockFieldValues($card, $stage->name))->toBe([$option->name]);
});

it('names record custom attributes in a list table with one lookup per page, not per row', function (int $rows): void {
    $user = $this->user;
    $workspaceId = $user->currentWorkspace->getKey();

    $field = CustomAttribute::query()->create([
        'tenant_id' => $workspaceId,
        'entity_type' => 'task',
        'code' => 'linked_company',
        'name' => 'Linked Company',
        'type' => 'record',
        'sort_order' => 60,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $field->settings = CustomAttributeSettingsData::from(['visible_in_list' => true, 'list_toggleable_hidden' => false, 'visible_in_view' => true]);
    $field->save();

    TenantContextService::setTenantId($workspaceId);

    foreach (range(1, $rows) as $index) {
        $company = Company::factory()->for($user->currentWorkspace)->create(['name' => "Linked {$index}"]);
        Task::factory()->for($user->currentWorkspace)->create()->saveCustomAttributeValue($field, [$company->getKey()]);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    $block = displayBlockOf(app(ListTasksTool::class)->handle(new Request(['per_page' => 25])));

    $companyLookups = collect(DB::getQueryLog())->filter(
        fn (array $query): bool => str_contains($query['query'], 'from "companies"') && str_contains($query['query'], 'where "workspace_id"'),
    );

    expect(collect($block['rows'])->pluck('cells.linked_company')->filter()->sort()->values()->all())
        ->toBe(collect(range(1, $rows))->map(fn (int $index): string => "Linked {$index}")->sort()->values()->all())
        ->and($companyLookups)->toHaveCount(1);
})->with([3, 12]);

it('names the records a task links to on its record card', function (): void {
    $user = $this->user;
    $workspaceId = $user->currentWorkspace->getKey();

    $field = CustomAttribute::query()->create([
        'tenant_id' => $workspaceId,
        'entity_type' => 'task',
        'code' => 'linked_company',
        'name' => 'Linked Company',
        'type' => 'record',
        'sort_order' => 60,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    TenantContextService::setTenantId($workspaceId);

    $company = Company::factory()->for($user->currentWorkspace)->create(['name' => 'Acme Robotics']);
    $task = Task::factory()->for($user->currentWorkspace)->create();
    $task->saveCustomAttributeValue($field, [$company->getKey()]);

    $card = displayBlockOf(app(GetTaskTool::class)->handle(new Request(['id' => (string) $task->getKey()])));

    expect(blockFieldValues($card, 'Linked Company'))->toBe(['Acme Robotics']);
});

it('caps the records a link field names on a card and in a table cell', function (): void {
    $user = $this->user;
    $workspaceId = $user->currentWorkspace->getKey();

    $field = CustomAttribute::query()->create([
        'tenant_id' => $workspaceId,
        'entity_type' => 'task',
        'code' => 'linked_companies',
        'name' => 'Linked Companies',
        'type' => 'record',
        'sort_order' => 60,
        'active' => true,
        'system_defined' => false,
    ]);

    RecordFieldFixture::pointAt($field, 'company');
    $field->settings = CustomAttributeSettingsData::from(['visible_in_list' => true, 'list_toggleable_hidden' => false, 'visible_in_view' => true]);
    $field->save();

    TenantContextService::setTenantId($workspaceId);

    $companies = collect(range(1, 13))->map(fn (int $index): Company => Company::factory()->for($user->currentWorkspace)->create(['name' => "Linked {$index}"]));
    $task = Task::factory()->for($user->currentWorkspace)->create();
    $task->saveCustomAttributeValue($field, $companies->map->getKey()->all());

    $expected = [...$companies->take(10)->map->name->all(), '+3 more'];

    $card = displayBlockOf(app(GetTaskTool::class)->handle(new Request(['id' => (string) $task->getKey()])));
    $table = displayBlockOf(app(ListTasksTool::class)->handle(new Request([])));

    expect(blockFieldValues($card, 'Linked Companies'))->toBe($expected)
        ->and($table['rows'][0]['cells']['linked_companies'])->toBe(implode(', ', $companies->take(10)->map->name->all()))
        ->and($table['rows'][0]['more'])->toBe(['linked_companies' => '+3 more']);
});

// --- (c) blocks are re-derived from persisted tool results on reload ---

it('derives display_blocks from persisted tool results on reload', function (): void {
    $user = $this->user;

    $conversationId = seedBlockConversation($user, blockToolResults());

    $messages = resolve(ConversationMessagesQuery::class)->get($user, $conversationId);
    $assistant = collect($messages)->firstWhere('role', 'assistant');

    expect($assistant['display_blocks'])->toHaveCount(1)
        ->and($assistant['display_blocks'][0]['block'])->toBe('records_table')
        ->and($assistant['display_blocks'][0]['tool_call_order'])->toBe(1)
        ->and($assistant['display_blocks'][0]['rows'][0]['url'])->toBe('/r/company/01ABC');
});

it('preserves tool-call order when an earlier tool emits no display block', function (): void {
    $user = $this->user;
    $toolResults = [
        [
            'id' => 'toolu_summary',
            'name' => 'GetCrmSummaryTool',
            'arguments' => [],
            'result' => json_encode(['data' => []]),
        ],
        ...blockToolResults('toolu_block_2'),
    ];

    $conversationId = seedBlockConversation($user, $toolResults);
    $messages = resolve(ConversationMessagesQuery::class)->get($user, $conversationId);
    $assistant = collect($messages)->firstWhere('role', 'assistant');

    expect($assistant['display_blocks'])->toHaveCount(1)
        ->and($assistant['display_blocks'][0]['tool_call_order'])->toBe(2);
});

it('returns display_blocks on the latest assistant message for stream-end reconcile', function (): void {
    $user = $this->user;

    $conversationId = seedBlockConversation($user, blockToolResults());

    $latest = Livewire::test(ChatInterface::class, ['conversationId' => $conversationId])
        ->instance()->latestAssistantMessage();

    expect($latest['display_blocks'])->toHaveCount(1)
        ->and($latest['display_blocks'][0]['block'])->toBe('records_table');
});

// --- (d) every active attribute is a display field ---

it('shows every active attribute in the table and on the card, whatever retired visibility flags it stored', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'company', 'hq', 'HQ', [
        'visible_in_list' => false,
        'visible_in_view' => false,
        'list_toggleable_hidden' => true,
    ]);
    $retired = seedDisplayField($user, 'company', 'retired_tier', 'Retired tier');

    $company = app(CreateCompany::class)->execute($user, [
        'name' => 'Acme',
        'custom_attributes' => ['hq' => 'Berlin', 'retired_tier' => 'Gold'],
    ]);
    $retired->update(['active' => false]);

    $table = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request([])));
    $card = displayBlockOf(app(GetCompanyTool::class)->handle(new Request(['id' => (string) $company->getKey()])));

    expect(blockColumnKeys($table))->toContain('hq')->not->toContain('retired_tier')
        ->and(blockFieldLabels($card))->toContain('HQ')->not->toContain('Retired tier');
});

it('stops the table at six columns when a workspace has many attributes', function (): void {
    $user = $this->user;

    foreach (range(1, 8) as $index) {
        seedDisplayField($user, 'company', "extra_{$index}", "Extra {$index}");
    }

    app(CreateCompany::class)->execute($user, ['name' => 'Acme']);

    $table = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request([])));

    expect(blockColumnKeys($table))->toHaveCount(6)
        ->and(blockColumnKeys($table)[0])->toBe('name');
});

it('never selects another workspace display fields', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $other = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($other);
    seedDisplayField($other, 'company', 'their_field', 'Their Field');

    $this->actingAs($owner);
    seedDisplayField($owner, 'company', 'our_field', 'Our Field');
    app(CreateCompany::class)->execute($owner, ['name' => 'Acme']);

    TenantContextService::setTenantId(null);

    $selector = resolve(DisplayFieldSelector::class);
    $codes = array_map(
        static fn (CustomAttribute $field): string => $field->code,
        $selector->fields($owner->currentWorkspace, 'company'),
    );

    $table = displayBlockOf(app(ListCompaniesTool::class)->handle(new Request([])));

    expect($codes)->toContain('our_field')->not->toContain('their_field')
        ->and(blockColumnKeys($table))->toContain('our_field')->not->toContain('their_field');
});

// --- (e) query-aware promotion brings a field past the column cap to the front ---

it('promotes a filtered field past the column cap to the first column', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'opportunity', 'deal_source', 'Deal Source');
    pushPastRelaColumnCap($user, 'opportunity', 'deal_source');

    app(CreateOpportunity::class)->execute($user, [
        'name' => 'Big deal',
        'custom_attributes' => ['deal_source' => 'Referral'],
    ]);

    $unfiltered = displayBlockOf(app(ListOpportunitiesTool::class)->handle(new Request([])));

    $filtered = displayBlockOf(app(ListOpportunitiesTool::class)->handle(new Request([
        'filter' => ['custom_attributes' => ['deal_source' => ['$eq' => 'Referral']]],
    ])));

    expect(blockColumnKeys($unfiltered))->not->toContain('deal_source')
        ->and(blockColumnKeys($filtered)[0])->toBe('deal_source')
        ->and($filtered['rows'][0]['cells']['deal_source'])->toBe('Referral');
});

it('promotes a sorted field to the first column', function (): void {
    $user = $this->user;

    seedDisplayField($user, 'opportunity', 'deal_source', 'Deal Source');
    pushPastRelaColumnCap($user, 'opportunity', 'deal_source');

    app(CreateOpportunity::class)->execute($user, [
        'name' => 'Big deal',
        'custom_attributes' => ['deal_source' => 'Referral'],
    ]);

    $block = displayBlockOf(app(ListOpportunitiesTool::class)->handle(new Request(['sort' => '-deal_source'])));

    expect(blockColumnKeys($block)[0])->toBe('deal_source');
});

it('promotes this workspace field when both workspaces share the code', function (): void {
    $owner = User::factory()->withPersonalWorkspace()->create();
    $other = User::factory()->withPersonalWorkspace()->create();

    $this->actingAs($other);
    seedDisplayField($other, 'opportunity', 'deal_source', 'Their Source');
    pushPastRelaColumnCap($other, 'opportunity', 'deal_source');

    $this->actingAs($owner);
    seedDisplayField($owner, 'opportunity', 'deal_source', 'Our Source');
    pushPastRelaColumnCap($owner, 'opportunity', 'deal_source');
    app(CreateOpportunity::class)->execute($owner, [
        'name' => 'Big deal',
        'custom_attributes' => ['deal_source' => 'Referral'],
    ]);

    TenantContextService::setTenantId(null);

    $block = displayBlockOf(app(ListOpportunitiesTool::class)->handle(new Request(['sort' => 'deal_source'])));

    /** @var list<array{key: string, label: string}> $columns */
    $columns = $block['columns'];
    $labels = array_map(static fn (array $column): string => $column['label'], $columns);

    expect(blockColumnKeys($block)[0])->toBe('deal_source')
        ->and($labels)->toContain('Our Source')->not->toContain('Their Source')
        ->and(array_count_values(blockColumnKeys($block))['deal_source'])->toBe(1);
});

// --- token containment: the block never rides back into the replayed history ---

it('strips display_block from the replayed agent history while the row keeps it', function (): void {
    $user = $this->user;

    $conversationId = seedBlockConversation($user, blockToolResults());

    $store = resolve(ConversationStore::class);
    expect($store)->toBeInstanceOf(SupersededAwareConversationStore::class);

    $history = (string) json_encode($store->getLatestConversationMessages($conversationId, 100));

    $persisted = (string) DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationId)
        ->where('role', 'assistant')
        ->value('steps');

    expect($persisted)->toContain('display_block')
        ->and($history)->toContain('Acme')
        ->and($history)->not->toContain('display_block');

    // The strip re-encodes, so it must carry the same flag the tools encode
    // with. Without it every replayed block-carrying result puts escaped
    // slashes back into the cached prefix the tools just cleaned. Asserted on
    // the replayed result STRING, never on json_encode() of the whole history:
    // that outer encode escapes slashes itself and would mask the regression.
    $replayed = collect($store->getLatestConversationMessages($conversationId, 100))
        ->filter(fn (object $message): bool => $message instanceof ToolResultMessage)
        ->flatMap(fn (ToolResultMessage $message): Collection => $message->toolResults)
        ->map(fn (object $result): string => (string) $result->result)
        ->implode("\n");

    expect($replayed)->toContain('"url":"/r/company/01ABC"')
        ->and($replayed)->not->toContain('\\/r\\/company');
});

it('emits no block when the list is called in lookup mode, keeping the data for chaining', function (): void {
    app(CreateCompany::class)->execute($this->user, ['name' => 'Lookup Co']);

    $decoded = json_decode(app(ListCompaniesTool::class)->handle(new Request(['filter' => ['name' => ['$contains' => 'Lookup']], 'lookup' => true])), true);

    expect($decoded)->not->toHaveKey('display_block')
        ->and($decoded['data'][0]['attributes']['name'])->toBe('Lookup Co');
});

it('emits no card when a single record is fetched in lookup mode', function (): void {
    $company = app(CreateCompany::class)->execute($this->user, ['name' => 'Lookup Co']);

    $decoded = json_decode(app(GetCompanyTool::class)->handle(new Request(['id' => (string) $company->getKey(), 'lookup' => true])), true);

    expect($decoded)->not->toHaveKey('display_block')
        ->and($decoded['attributes']['name'])->toBe('Lookup Co');
});
