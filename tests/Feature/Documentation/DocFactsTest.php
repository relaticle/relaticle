<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Enums\WorkspaceCapability;
use App\Enums\WorkspaceRole;
use App\Features\Billing;
use App\Features\EmailIntegration;
use App\Livewire\App\Workspaces\InviteWorkspaceMembers;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\CreateUploadUrlTool;
use App\Mcp\Tools\UploadFileTool;
use App\Models\Company;
use App\Models\Note;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\OwnedLinkTargets;
use App\Services\Notifications\DigestService;
use App\Support\CustomAttributeDefinitionValidator;
use App\Support\Locales;
use App\Support\Media\TemporaryUploads;
use App\Support\Workspaces\RoleOptions;
use Carbon\CarbonInterval;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Laravel\Pennant\Feature;
use Laravel\Sanctum\Sanctum;
use Relaticle\Chat\Actions\StoreChatAttachment;
use Relaticle\Chat\Enums\WebAccess;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Services\ModelRegistry;
use Relaticle\Chat\Services\MyTasksService;
use Relaticle\Chat\Support\AttachedRows;
use Relaticle\Chat\Support\ModelDescriptor;
use Relaticle\Documentation\Facts\CoreFacts;
use Relaticle\Documentation\Facts\DocFacts;
use Relaticle\Documentation\Facts\McpToolCatalog;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\EmailIntegration\Actions\PrepareAgentEmail;
use Relaticle\EmailIntegration\Actions\ReserveAgentHold;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Models\EmailTemplate;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Support\EmailForAgent;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(DocFacts::class, DocsRepository::class, CoreFacts::class, McpToolCatalog::class, Plan::class);

beforeEach(function (): void {
    $this->fixturePath = storage_path('framework/testing/doc-facts-'.Str::random(8));
});

afterEach(function (): void {
    File::deleteDirectory($this->fixturePath);
});

function writeFactsFixture(string $root, string $body): void
{
    File::ensureDirectoryExists("{$root}/help/open");
    File::ensureDirectoryExists("{$root}/de/help/open");
    File::put("{$root}/help/open/_index.md", "---\ntitle: Open\ndescription: An open category.\norder: 1\n---\n\nCategory {{ fact:test.rows }}.\n");
    File::put("{$root}/help/open/page.md", "---\ntitle: Page\ndescription: An English page.\norder: 1\n---\n\n## Limits\n\n{$body}\n");
    File::put("{$root}/de/help/open/_index.md", "---\ntitle: Offen\ndescription: Eine offene Kategorie.\norder: 1\n---\n\nKategorie.\n");
    File::put("{$root}/de/help/open/page.md", "---\ntitle: Seite\ndescription: Eine deutsche Seite.\norder: 1\n---\n\n## Grenzen\n\n{$body}\n");

    Config::set('documentation.content_path', $root);
    Config::set('documentation.cache.enabled', false);
    Artisan::call('docs:stamp-translations');
}

it('expands a fact token in the page body, its search records and its category body', function (): void {
    writeFactsFixture($this->fixturePath, 'Up to {{ fact:test.rows }} rows.');
    app(DocFacts::class)->define('test.rows', fn (): string => '10,000');

    $repository = new DocsRepository;
    $records = (new BuildSearchIndex($repository))('en')['records'];

    expect($repository->find('help/open/page', 'en')->body)->toContain('Up to 10,000 rows.')
        ->and($repository->findCategory('help/open', 'en')->body)->toContain('Category 10,000.')
        ->and(collect($records)->where('path', 'help/open/page')->pluck('content')->implode(' '))->toContain('10,000');
});

it('resolves facts in the locale of the manifest being built', function (): void {
    writeFactsFixture($this->fixturePath, 'Locale {{ fact:test.locale }}.');
    app(DocFacts::class)->define('test.locale', fn (): string => app()->getLocale());
    app()->setLocale('en');

    $repository = new DocsRepository;

    expect($repository->find('help/open/page', 'de')->body)->toContain('Locale de.')
        ->and($repository->find('help/open/page', 'en')->body)->toContain('Locale en.')
        ->and(app()->getLocale())->toBe('en');
});

it('rebuilds the cached manifest when a fact changes and no file does', function (): void {
    writeFactsFixture($this->fixturePath, 'Up to {{ fact:test.rows }} rows.');
    Config::set('app.debug', false);
    Config::set('documentation.cache.enabled', true);
    Cache::forget('documentation.manifest.en');
    app(DocFacts::class)->define('test.rows', fn (): string => '10,000');

    expect((new DocsRepository)->find('help/open/page', 'en')->body)->toContain('Up to 10,000 rows.')
        ->and(Cache::has('documentation.manifest.en'))->toBeTrue();

    app(DocFacts::class)->define('test.rows', fn (): string => '20,000');

    expect((new DocsRepository)->find('help/open/page', 'en')->body)->toContain('Up to 20,000 rows.');
});

it('leaves an unknown token literal instead of failing the page', function (): void {
    writeFactsFixture($this->fixturePath, 'Up to {{ fact:no.such }} rows.');

    $page = (new DocsRepository)->find('help/open/page', 'en');

    expect($page)->not->toBeNull()
        ->and($page->body)->toContain('Up to {{ fact:no.such }} rows.')
        ->and(app(DocFacts::class)->unknownIn($page->body))->toBe(['no.such']);
});

it('leaves a fact token inside fenced code literal', function (): void {
    writeFactsFixture($this->fixturePath, "Up to {{ fact:test.rows }} rows.\n\n```md\n{{ fact:test.rows }}\n```");
    app(DocFacts::class)->define('test.rows', fn (): string => '10,000');

    $body = (new DocsRepository)->find('help/open/page', 'en')->body;

    expect($body)->toContain('Up to 10,000 rows.')
        ->and($body)->toContain("```md\n{{ fact:test.rows }}\n```")
        ->and(app(DocFacts::class)->unknownIn("```\n{{ fact:no.such }}\n```"))->toBe([]);
});

it('skips every code block the commonmark parser finds', function (string $markdown, string $expanded): void {
    $facts = new DocFacts;
    $facts->define('test.rows', fn (): string => '10,000');
    $facts->define('code.rows', fn (): string => 'EXPANDED');

    $prose = new DocFacts;
    $prose->define('test.rows', fn (): string => '10,000');

    expect($facts->expand($markdown))->toBe($expanded)
        ->and($prose->unknownIn($markdown))->toBe([]);
})->with([
    'tilde fence' => ["~~~\n{{ fact:code.rows }}\n~~~\n\n{{ fact:test.rows }}", "~~~\n{{ fact:code.rows }}\n~~~\n\n10,000"],
    'four backticks around three' => ["````md\n```\n{{ fact:code.rows }}\n```\n````\n\n{{ fact:test.rows }}", "````md\n```\n{{ fact:code.rows }}\n```\n````\n\n10,000"],
    'fence opened on a numbered item' => ["1. ```bash\n   {{ fact:code.rows }}\n   ```\n\n{{ fact:test.rows }}", "1. ```bash\n   {{ fact:code.rows }}\n   ```\n\n10,000"],
    'fence opened on a bullet item' => ["- ```bash\n  {{ fact:code.rows }}\n  ```\n\n{{ fact:test.rows }}", "- ```bash\n  {{ fact:code.rows }}\n  ```\n\n10,000"],
    'fence indented under a numbered step' => ["1. Run this:\n\n    ```bash\n    {{ fact:code.rows }}\n    ```\n\n{{ fact:test.rows }}", "1. Run this:\n\n    ```bash\n    {{ fact:code.rows }}\n    ```\n\n10,000"],
    'tab-indented fence under a numbered step' => ["1. Run this:\n\n\t```bash\n\t{{ fact:code.rows }}\n\t```\n\n{{ fact:test.rows }}", "1. Run this:\n\n\t```bash\n\t{{ fact:code.rows }}\n\t```\n\n10,000"],
    'fence inside a blockquote' => ["> ```\n> {{ fact:code.rows }}\n> ```\n\n{{ fact:test.rows }}", "> ```\n> {{ fact:code.rows }}\n> ```\n\n10,000"],
    'indented code block' => ["Example:\n\n    {{ fact:code.rows }}\n\n{{ fact:test.rows }}", "Example:\n\n    {{ fact:code.rows }}\n\n10,000"],
    'fence inside a directive' => [":::note\n```text\n:::\n{{ fact:code.rows }}\n```\n{{ fact:test.rows }}\n:::", ":::note\n```text\n:::\n{{ fact:code.rows }}\n```\n10,000\n:::"],
    'indented code opening a directive' => [":::note\n    {{ fact:code.rows }}\n:::\n\n{{ fact:test.rows }}", ":::note\n    {{ fact:code.rows }}\n:::\n\n10,000"],
    'unclosed fence at end of file' => ["{{ fact:test.rows }}\n\n```\n{{ fact:code.rows }}\n\nmore", "10,000\n\n```\n{{ fact:code.rows }}\n\nmore"],
    'inline code before a token' => ["```x``` text\n{{ fact:test.rows }}", "```x``` text\n10,000"],
    'token split across lines' => ["{{\nfact:code.rows }} and {{ fact:test.rows }}", "{{\nfact:code.rows }} and 10,000"],
]);

it('rebuilds the cached manifest for another locale when only its fact value changes', function (): void {
    writeFactsFixture($this->fixturePath, 'Value {{ fact:test.value }}.');
    Config::set('app.debug', false);
    Config::set('documentation.cache.enabled', true);
    Cache::forget('documentation.manifest.de');
    app()->setLocale('en');
    app(DocFacts::class)->define('test.value', fn (): string => app()->getLocale() === 'de' ? 'eins' : 'same');

    expect((new DocsRepository)->find('help/open/page', 'de')->body)->toContain('Value eins.');

    app(DocFacts::class)->define('test.value', fn (): string => app()->getLocale() === 'de' ? 'zwei' : 'same');

    expect((new DocsRepository)->find('help/open/page', 'de')->body)->toContain('Value zwei.');
});

it('rejects a fact key that no token can match', function (): void {
    expect(fn () => (new DocFacts)->define('Test Rows', fn (): string => '10,000'))
        ->toThrow(InvalidArgumentException::class, 'Test Rows');
});

it('lists every MCP tool the server registers in exactly one docs group', function (): void {
    $grouped = array_merge(...array_values(McpToolCatalog::GROUPS));
    $registered = (new ReflectionClass(RelaticleServer::class))->getProperty('tools')->getDefaultValue();

    expect($grouped)->toHaveSameSize(array_unique($grouped))
        ->and($grouped)->toEqualCanonicalizing($registered);
});

it('has a docs description for every MCP tool in each locale file', function (string $locale): void {
    $catalogue = require lang_path("{$locale}/docs-mcp-tools.php");

    $missing = collect(McpToolCatalog::GROUPS)
        ->flatten()
        ->map(fn (string $tool): string => 'tools.'.app($tool)->name())
        ->merge(array_map(fn (string $group): string => "groups.{$group}", array_keys(McpToolCatalog::GROUPS)))
        ->reject(fn (string $key): bool => is_string(data_get($catalogue, $key)) && data_get($catalogue, $key) !== '')
        ->values()
        ->all();

    expect($missing)->toBe([]);
})->with(['en', 'de', 'es', 'fr', 'it']);

it('states the API limits the API enforces', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $token = $user->createToken('test', ['*'])->plainTextToken;
    $readLimit = $this->withToken($token)->getJson('/api/v1/companies')->assertOk()->headers->get('X-RateLimit-Limit');
    $writeLimit = $this->withToken($token)->postJson('/api/v1/companies', ['name' => 'Acme'])->assertCreated()->headers->get('X-RateLimit-Limit');
    $workspaceLimit = RateLimiter::limiter('api')(Request::create('/api/v1/companies')->setUserResolver(fn (): User => $user))[0]->maxAttempts;

    $facts = new DocFacts;
    CoreFacts::register($facts);
    $table = $facts->expand('{{ fact:api.limits }}');

    expect($user->personalWorkspace()->plan)->toBe(Plan::Baseline)
        ->and($table)->toContain('| '.__('Reads per token')." | {$readLimit} |")
        ->and($table)->toContain('| '.__('Writes per token')." | {$writeLimit} |")
        ->and($table)->toContain('| '.__('Requests per workspace').' | '.Number::format($workspaceLimit).' |')
        ->and($facts->expand('{{ fact:api.workspace_limit }}'))->toBe(Number::format($workspaceLimit))
        ->and($facts->expand('{{ fact:api.read_limit }}'))->toBe(Number::format((int) $readLimit))
        ->and($facts->expand('{{ fact:api.write_limit }}'))->toBe(Number::format((int) $writeLimit));
});

it('states the page size an API list returns by default', function (): void {
    Sanctum::actingAs(User::factory()->withPersonalWorkspace()->create());

    $facts = new DocFacts;
    CoreFacts::register($facts);

    expect($this->getJson('/api/v1/companies')->assertOk()->json('meta.per_page'))
        ->toBe((int) $facts->expand('{{ fact:api.page_size }}'));
});

it('states the largest page size the API accepts', function (): void {
    Sanctum::actingAs(User::factory()->withPersonalWorkspace()->create());

    $facts = new DocFacts;
    CoreFacts::register($facts);
    $maxPageSize = (int) $facts->expand('{{ fact:api.max_page_size }}');

    $this->getJson("/api/v1/companies?per_page={$maxPageSize}")->assertOk();
    $this->getJson('/api/v1/companies?per_page='.($maxPageSize + 1))->assertUnprocessable();
});

it('states the highest page number the API accepts', function (): void {
    Sanctum::actingAs(User::factory()->withPersonalWorkspace()->create());

    $facts = new DocFacts;
    CoreFacts::register($facts);
    $maxPage = (int) str_replace(',', '', $facts->expand('{{ fact:api.max_page }}'));

    $this->getJson("/api/v1/companies?page={$maxPage}")->assertOk();
    $this->getJson('/api/v1/companies?page='.($maxPage + 1))->assertUnprocessable();
});

it('states the query body size the API accepts', function (): void {
    Sanctum::actingAs(User::factory()->withPersonalWorkspace()->create());

    $facts = new DocFacts;
    CoreFacts::register($facts);
    $bytes = (int) $facts->expand('{{ fact:api.query_body_limit }}') * 1024;
    $body = fn (int $size): string => '{"filter":{"name":{"$contains":"'.str_repeat('a', $size - 36).'"}}}';
    $query = fn (int $size): int => $this->call('POST', '/api/v1/companies/query', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], content: $body($size))->status();

    expect($body($bytes))->toHaveLength($bytes)
        ->and($query($bytes))->not->toBe(413)
        ->and($query($bytes + 1))->toBe(413);
});

it('states how many matching ids an upsert conflict lists', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->personalWorkspace();
    $domains = WorkspaceCustomAttribute::byCode($workspace->id, 'company', 'domains');

    $facts = new DocFacts;
    CoreFacts::register($facts);
    $limit = (int) $facts->expand('{{ fact:api.upsert_match_limit }}');

    Company::factory()->count($limit + 1)->recycle([$user, $workspace])->create()
        ->each(fn (Company $company): bool => DB::table('custom_attribute_values')->insert([
            'id' => (string) Str::ulid(),
            'tenant_id' => $workspace->id,
            'entity_type' => 'company',
            'entity_id' => $company->id,
            'custom_attribute_id' => $domains->getKey(),
            'json_value' => json_encode(['acme.com']),
        ]));

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/companies/upsert', [
        'match' => ['field' => 'domains', 'value' => 'acme.com'],
        'name' => 'Acme',
    ])->assertConflict();

    expect($response->json('matches'))->toHaveCount($limit);
});

it('states the domains and emails a new workspace allows per record', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->personalWorkspace();
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:records.max_domains }}'))->toBe((string) WorkspaceCustomAttribute::byCode($workspace->id, 'company', 'domains')->settings->max_values)
        ->and($facts->expand('{{ fact:records.max_emails }}'))->toBe((string) WorkspaceCustomAttribute::byCode($workspace->id, 'people', 'emails')->settings->max_values);
});

it('reads how long activity is kept from the activity log config', function (): void {
    Config::set('activitylog.clean_after_days', 90);

    expect(app(DocFacts::class)->expand('{{ fact:activity.retention_days }}'))->toBe('90');
});

it('reads the task and note limits from the code that enforces them', function (): void {
    Config::set('media-library.max_file_size', 5 * 1024 * 1024);
    $facts = resolve(DocFacts::class);

    expect($facts->expand('{{ fact:editor.max_image_size }}'))->toBe('5 MB')
        ->and($facts->expand('{{ fact:notes.max_title_length }}'))->toBe((string) Note::TITLE_MAX_LENGTH)
        ->and($facts->expand('{{ fact:tasks.home_max_items }}'))->toBe((string) MyTasksService::MAX_ITEMS)
        ->and($facts->expand('{{ fact:tasks.digest_hour }}'))->toBe(sprintf('%02d:00', DigestService::SEND_HOUR))
        ->and($facts->expand('{{ fact:tasks.digest_active_days }}'))->toBe((string) DigestService::ACTIVE_WITHIN_DAYS);
});

it('reads the email limits from the config and code that enforce them', function (): void {
    Config::set('email-integration.outbox.defaults.hourly_send_limit', 7);
    Config::set('email-integration.outbox.defaults.daily_send_limit', 1500);
    Config::set('email-integration.outbox.max_queued_per_user', 40);
    Config::set('email-integration.outbox.undo_send_window_seconds', 9);
    Config::set('email-integration.outbox.agent_send_hold_seconds', 90);
    $facts = resolve(DocFacts::class);

    expect($facts->expand('{{ fact:email.default_hourly_limit }}'))->toBe('7')
        ->and($facts->expand('{{ fact:email.default_daily_limit }}'))->toBe('1,500')
        ->and($facts->expand('{{ fact:email.max_queued }}'))->toBe('40')
        ->and($facts->expand('{{ fact:email.undo_seconds }}'))->toBe('9')
        ->and($facts->expand('{{ fact:email.assistant_hold_minutes }}'))->toBe('1.5')
        ->and($facts->expand('{{ fact:email.assistant_body_limit }}'))->toBe(Number::format(EmailForAgent::BODY_LIMIT))
        ->and($facts->expand('{{ fact:email.assistant_max_body }}'))->toBe(Number::format(PrepareAgentEmail::MAX_BODY_LENGTH))
        ->and($facts->expand('{{ fact:email.max_attachment_size }}'))->toBe(DocFacts::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENT_BYTES))
        ->and($facts->expand('{{ fact:email.max_attachments_total }}'))->toBe(DocFacts::fileSize(ForwardAttachmentCopyService::MAX_ATTACHMENTS_TOTAL_BYTES))
        ->and($facts->expand('{{ fact:email.microsoft_max_attachment_size }}'))->toBe(DocFacts::fileSize(ForwardAttachmentCopyService::GRAPH_MAX_INLINE_FILE_BYTES))
        ->and($facts->expand('{{ fact:email.subject_max_length }}'))->toBe((string) Email::SUBJECT_MAX_LENGTH)
        ->and($facts->expand('{{ fact:email.signature_name_max_length }}'))->toBe((string) EmailSignature::NAME_MAX_LENGTH)
        ->and($facts->expand('{{ fact:email.template_name_max_length }}'))->toBe((string) EmailTemplate::NAME_MAX_LENGTH)
        ->and($facts->expand('{{ fact:email.access_request_days }}'))->toBe((string) EmailAccessRequest::EXPIRES_AFTER_DAYS)
        ->and($facts->expand('{{ fact:mcp.email_due_window_hours }}'))->toBe((string) ReserveAgentHold::WINDOW_HOURS);
});

it('renders the role matrix RoleOptions grants', function (): void {
    $expected = collect(RoleOptions::matrix())
        ->mapWithKeys(fn (array $roles, string $capability): array => [
            WorkspaceCapability::from($capability)->label() => array_map(fn (bool $granted): string => $granted ? 'Yes' : 'No', $roles),
        ])
        ->all();

    expect(parseHelpRoleMatrix(app(DocFacts::class)->expand("{{ fact:roles.matrix }}\n")))->toBe($expected);
});

it('defines a role sentence for exactly the capabilities the role matrix lists', function (bool $billing): void {
    Feature::define(Billing::class, $billing);
    Feature::purge(Billing::class);
    app()->forgetInstance(DocFacts::class);

    $keys = array_values(array_filter(app(DocFacts::class)->keys(), fn (string $key): bool => str_starts_with($key, 'roles.can.')));

    expect($keys)->toBe(array_map(fn (string $capability): string => "roles.can.{$capability}", array_keys(RoleOptions::matrix())))
        ->and(in_array('roles.can.billing.manage', $keys, true))->toBe($billing)
        ->and(app(DocFacts::class)->expand('{{ fact:roles.can.billing.manage }}') === '{{ fact:roles.can.billing.manage }}')->toBe(! $billing);
})->with(['billing on' => true, 'billing off' => false]);

it('words the role sentence from the matrix in each locale', function (string $locale, string $everyone, string $managers, string $ownerOnly): void {
    Feature::define(Billing::class, true);
    $facts = app(DocFacts::class);
    $sentence = fn (string $capability): string => Locales::within($locale, fn (): string => $facts->expand("{{ fact:roles.can.{$capability} }}"));

    expect($sentence('records.view'))->toBe($everyone)
        ->and($sentence('members.manage'))->toBe($managers)
        ->and($sentence('workspace.manage'))->toBe($ownerOnly)
        ->and($sentence('billing.manage'))->toBe($ownerOnly);
})->with([
    'en' => ['en', 'Owners, admins, members and viewers can do this.', 'Owners and admins can do this.', 'Only the workspace owner can do this.'],
    'de' => ['de', 'Inhaber, Administratoren, Mitglieder und Betrachter können das tun.', 'Inhaber und Administratoren können das tun.', 'Nur der Inhaber des Arbeitsbereichs kann das tun.'],
    'es' => ['es', 'Los propietarios, administradores, miembros y lectores pueden hacerlo.', 'Los propietarios y administradores pueden hacerlo.', 'Solo el propietario del espacio de trabajo puede hacerlo.'],
    'fr' => ['fr', 'Les propriétaires, administrateurs, membres et lecteurs peuvent le faire.', 'Les propriétaires et administrateurs peuvent le faire.', 'Seul le propriétaire de l\'espace de travail peut le faire.'],
]);

it('states the email tools and the tool count a connection can reach on this install', function (bool $emailOn): void {
    Feature::define(EmailIntegration::class, $emailOn);
    Feature::purge(EmailIntegration::class);

    $registered = (new ReflectionClass(RelaticleServer::class))->getProperty('tools')->getDefaultValue();
    $withoutEmail = count(array_filter($registered, fn (string $tool): bool => ! str_starts_with($tool, 'App\\Mcp\\Tools\\Email\\')));
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:mcp.email }}'))->toBe($emailOn
        ? __('Agents can read and draft email through the MCP server on a connection that was given email access. Sending also needs the connection\'s send permission and a role that may send through an assistant.')
        : __('This install has no email tools.'))
        ->and($facts->expand('{{ fact:mcp.tool_count }}'))->toBe((string) ($emailOn ? count($registered) : $withoutEmail))
        ->and($facts->expand('{{ fact:mcp.tool_count_without_email }}'))->toBe((string) $withoutEmail);
})->with(['email on' => true, 'email off' => false]);

it('states how many record ids one link attribute value takes', function (): void {
    expect(app(DocFacts::class)->expand('{{ fact:links.max_ids }}'))->toBe(Number::format(OwnedLinkTargets::MAX_IDS));
});

it('reads the agent email limits from the code that enforces them', function (): void {
    Config::set('email-integration.outbox.agent_max_held_per_user', 7);
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:mcp.email_max_recipients }}'))->toBe((string) PrepareAgentEmail::MAX_RECIPIENTS)
        ->and($facts->expand('{{ fact:mcp.email_max_due }}'))->toBe('7');
});

it('names every tool of a group in its table', function (string $group): void {
    $table = app(DocFacts::class)->expand("{{ fact:mcp.tools.{$group} }}");

    foreach (McpToolCatalog::GROUPS[$group] as $tool) {
        expect($table)->toContain('| `'.app($tool)->name().'` |');
    }
})->with(fn (): array => array_keys(McpToolCatalog::GROUPS));

it('reads the upload limits in the files table from the tools that enforce them', function (): void {
    Config::set('media-library.max_file_size', 5 * 1024 * 1024);

    $table = app(DocFacts::class)->expand('{{ fact:mcp.tools.files }}');
    $rows = collect(explode("\n", $table));
    $upload = $rows->first(fn (string $row): bool => str_starts_with($row, '| `upload-file` |'));
    $uploadUrl = $rows->first(fn (string $row): bool => str_starts_with($row, '| `create-upload-url` |'));

    expect($upload)->toContain('up to 5 MB.')
        ->and($upload)->toContain(UploadFileTool::UPLOADS_PER_HOUR.' calls per hour')
        ->and($uploadUrl)->toContain('valid for '.CreateUploadUrlTool::EXPIRY_MINUTES.' minutes')
        ->and($uploadUrl)->toContain('within '.TemporaryUploads::RETENTION_MINUTES.' minutes')
        ->and($uploadUrl)->toContain(CreateUploadUrlTool::URLS_PER_HOUR.' calls per hour')
        ->and($table)->not->toMatch('/:[a-z_]+/');
});

it('reads the import limits from the import wizard config', function (): void {
    Config::set('import-wizard.max_rows', 25_000);
    Config::set('import-wizard.max_file_size', 5 * 1024 * 1024);
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:import.max_rows }}'))->toBe('25,000')
        ->and($facts->expand('{{ fact:import.max_file_size }}'))->toBe('5 MB');
});

it('writes file size units the way each locale does', function (): void {
    Config::set('import-wizard.max_file_size', 5 * 1024 * 1024);
    $facts = app(DocFacts::class);

    expect(Locales::within('fr', fn (): string => $facts->expand('{{ fact:import.max_file_size }}')))->toBe('5 Mo')
        ->and(Locales::within('fr', fn (): string => $facts->expand('{{ fact:mcp.tools.files }}')))->toContain(' Mo')
        ->and(Locales::within('de', fn (): string => $facts->expand('{{ fact:chat.max_attachment_size }}')))->toEndWith(' MB');
});

it('reads the deletion grace period and the chat limits from their owners', function (): void {
    Config::set('relaticle.deletion.grace_period_days', 45);
    Config::set('chat.web_search_credit_cost', 3);
    Config::set('chat.max_batch_size', 30);
    Config::set('chat.max_plan_steps', 4);
    Config::set('chat.pending_action_expiry_minutes', 90);
    Config::set('chat.setup_pending_action_expiry_minutes', 2880);
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:deletion.grace_days }}'))->toBe('45')
        ->and($facts->expand('{{ fact:chat.web_search_credits }}'))->toBe('3')
        ->and($facts->expand('{{ fact:chat.max_attachment_size }}'))->toBe(Number::fileSize(StoreChatAttachment::MAX_KILOBYTES * 1024))
        ->and($facts->expand('{{ fact:chat.max_web_searches }}'))->toBe((string) WebAccess::MAX_SEARCHES)
        ->and($facts->expand('{{ fact:chat.attachment_rows }}'))->toBe((string) AttachedRows::INLINE_ROW_LIMIT)
        ->and($facts->expand('{{ fact:chat.max_batch_size }}'))->toBe('30')
        ->and($facts->expand('{{ fact:chat.max_plan_steps }}'))->toBe('4')
        ->and($facts->expand('{{ fact:chat.proposal_expiry_hours }}'))->toBe('1.5')
        ->and($facts->expand('{{ fact:chat.setup_proposal_expiry_days }}'))->toBe('2')
        ->and($facts->expand('{{ fact:attributes.max_name_length }}'))->toBe((string) CustomAttributeDefinitionValidator::NAME_MAX_LENGTH);
});

it('reads the attribute and option caps from the config the validator enforces', function (): void {
    Config::set('chat.max_custom_attributes_per_entity', 37);
    Config::set('chat.max_field_options', 23);
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:attributes.max_per_record_type }}'))->toBe('37')
        ->and($facts->expand('{{ fact:attributes.max_options }}'))->toBe('23');
});

it('reads the attached text limits from the chat code that enforces them', function (): void {
    Config::set('chat.max_attached_text_bytes', 128 * 1024);
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:chat.text_file_limit }}'))->toBe(Number::fileSize(AttachedRows::INLINE_BYTE_LIMIT))
        ->and($facts->expand('{{ fact:chat.conversation_text_limit }}'))->toBe('128 KB');
});

it('states the MCP server address and the per-minute limit it enforces', function (): void {
    Config::set('app.url', 'https://crm.example.test');
    Config::set('app.mcp_domain', 'mcp.example.test');
    $user = User::factory()->withPersonalWorkspace()->create();
    $limit = RateLimiter::limiter('mcp')(Request::create('/mcp')->setUserResolver(fn (): User => $user))->maxAttempts;
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:mcp.url }}'))->toBe('https://mcp.example.test')
        ->and($user->personalWorkspace()->plan)->toBe(Plan::default())
        ->and($facts->expand('{{ fact:mcp.limits }}'))->toBe(Number::format($limit));
});

it('gives the ChatGPT plugin step only where a plugin is configured', function (): void {
    Config::set('app.url', 'https://crm.example.test');
    Config::set('app.mcp_domain', null);
    Config::set('chat.chatgpt_plugin_url', 'https://chatgpt.example.test/plugin');

    expect(app(DocFacts::class)->expand('{{ fact:mcp.chatgpt_install }}'))->toContain('](https://chatgpt.example.test/plugin)');

    Config::set('chat.chatgpt_plugin_url', null);
    foreach (['en', 'de', 'es', 'fr', 'it'] as $locale) {
        $selfHosted = Locales::within($locale, fn (): string => app(DocFacts::class)->expand('{{ fact:mcp.chatgpt_install }}'));

        expect($selfHosted)->toContain('`https://crm.example.test/mcp`')
            ->and($selfHosted)->toContain('**Add custom MCP server**')
            ->and($selfHosted)->not->toContain('](');
    }
});

it('states the reply time limit the chat job enforces', function (): void {
    $timeout = (new ReflectionClass(ProcessChatMessage::class))->getAttributes(Timeout::class)[0]->newInstance()->timeout;

    expect(app(DocFacts::class)->expand('{{ fact:chat.reply_timeout }}'))->toBe((string) $timeout);
});

it('reads how long a connector stays signed in from the passport setting', function (): void {
    $configured = Passport::refreshTokensExpireIn();

    try {
        Passport::refreshTokensExpireIn(CarbonInterval::days(45));

        expect(app(DocFacts::class)->expand('{{ fact:mcp.refresh_token_days }}'))->toBe('45');
    } finally {
        Passport::refreshTokensExpireIn($configured);
    }
});

it('lists the models the product offers with their credit multipliers and nothing else', function (bool $billing): void {
    Feature::define(Billing::class, $billing);
    Feature::purge(Billing::class);
    $registry = resolve(ModelRegistry::class);
    $offered = $registry->offered();
    $table = app(DocFacts::class)->expand('{{ fact:chat.models }}');

    expect($offered)->not->toBeEmpty()
        ->and($table)->not->toContain(Plan::Baseline->name);

    foreach ($offered as $model) {
        $row = '| '.$model->displayLabel().' | '.Number::format($model->creditMultiplier, maxPrecision: 1).'x |';

        expect($table)->toMatch('/^'.preg_quote($billing ? "{$row} {$model->minPlan->marketingLabel()} |" : $row, '/').'$/m')
            ->and(str_contains($table, __('Lowest plan')))->toBe($billing);
    }

    foreach (array_udiff($registry->all(), $offered, fn (ModelDescriptor $a, ModelDescriptor $b): int => strcmp($a->id, $b->id)) as $model) {
        expect($table)->not->toContain('| '.$model->displayLabel().' |');
    }
})->with(['billing on' => true, 'billing off' => false]);

it('names every import record type', function (): void {
    $facts = app(DocFacts::class);
    $expanded = $facts->expand('{{ fact:import.record_types }}');

    foreach (ImportEntityType::cases() as $type) {
        expect($expanded)->toContain(mb_strtolower($type->label()));
    }

    expect($expanded)->toStartWith('companies')
        ->and(Locales::within('de', fn (): string => $facts->expand('{{ fact:import.record_types }}')))->toStartWith('Unternehmen');
});

it('states the invitation batch cap and expiry the invite form enforces', function (): void {
    Mail::fake();
    Config::set('jetstream.invitation_expiry_days', 5);
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $this->actingAs($owner);
    Filament::setTenant($workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $facts = app(DocFacts::class);
    $limit = (int) $facts->expand('{{ fact:members.max_invites }}');
    $emails = fn (int $count): string => collect(range(1, $count))->map(fn (int $i): string => "invitee{$i}@example.test")->implode("\n");

    livewire(InviteWorkspaceMembers::class, ['workspace' => $workspace])
        ->callAction('invitePeople', ['emails' => $emails($limit + 1), 'role' => WorkspaceRole::Member->value])
        ->assertHasActionErrors(['emails']);

    livewire(InviteWorkspaceMembers::class, ['workspace' => $workspace])
        ->callAction('invitePeople', ['emails' => $emails($limit), 'role' => WorkspaceRole::Member->value])
        ->assertHasNoActionErrors();

    expect($workspace->fresh()->workspaceInvitations)->toHaveCount($limit)
        ->and($facts->expand('{{ fact:members.invitation_expiry_days }}'))->toBe('5');
});

it('states the invitation rate cap the invite form enforces', function (): void {
    Mail::fake();
    $this->travelTo('2026-11-13 10:00:00');
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $this->actingAs($owner);
    Filament::setTenant($workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $facts = app(DocFacts::class);
    $batch = (int) $facts->expand('{{ fact:members.max_invites }}');
    $cap = (int) $facts->expand('{{ fact:members.invites_per_window }}');
    $window = (int) $facts->expand('{{ fact:members.invite_window_seconds }}');
    $sent = 0;
    $invite = function (int $count) use ($workspace, &$sent): void {
        $emails = collect(range($sent + 1, $sent + $count))->map(fn (int $i): string => "invitee{$i}@example.test")->implode("\n");
        $sent += $count;

        livewire(InviteWorkspaceMembers::class, ['workspace' => $workspace])
            ->callAction('invitePeople', ['emails' => $emails, 'role' => WorkspaceRole::Member->value]);
    };

    while ($sent < $cap - 1) {
        $invite(min($batch, $cap - 1 - $sent));
    }

    $invite(1);
    $invite(1);

    expect($workspace->fresh()->workspaceInvitations)->toHaveCount($cap)
        ->and(RateLimiter::tooManyAttempts("invite-workspace-members:{$owner->id}", $cap))->toBeTrue()
        ->and(RateLimiter::availableIn("invite-workspace-members:{$owner->id}"))->toBe($window);
});

it('states the owned workspace cap the create workspace page enforces', function (): void {
    Config::set('relaticle.workspaces.max_owned_per_user', 2);
    $owner = User::factory()->withWorkspace()->create();
    $limit = (int) app(DocFacts::class)->expand('{{ fact:workspaces.max_owned }}');

    expect($limit)->toBe(2)
        ->and($owner->can('create', Workspace::class))->toBeTrue();

    Workspace::factory()->create(['user_id' => $owner->id, 'personal_workspace' => false]);

    expect($owner->fresh()->ownedWorkspaces()->count())->toBe($limit)
        ->and($owner->fresh()->can('create', Workspace::class))->toBeFalse();
});

it('states the hourly and daily invitation ceilings the invite form enforces', function (): void {
    Mail::fake();
    $this->travelTo('2026-11-13 10:00:00');
    $owner = User::factory()->withWorkspace()->create();
    $first = $owner->currentWorkspace;
    $second = Workspace::factory()->create(['user_id' => $owner->id, 'personal_workspace' => false]);
    $this->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $facts = app(DocFacts::class);
    $batch = (int) $facts->expand('{{ fact:members.max_invites }}');
    $workspaceHour = (int) $facts->expand('{{ fact:members.workspace_invites_per_hour }}');
    $workspaceDay = (int) $facts->expand('{{ fact:members.workspace_invites_per_day }}');
    $senderHour = (int) $facts->expand('{{ fact:members.sender_invites_per_hour }}');
    $sent = 0;
    $invite = function (Workspace $workspace, int $count) use (&$sent, $batch): void {
        Filament::setTenant($workspace);

        while ($count > 0) {
            $size = min($batch, $count);
            $emails = collect(range($sent + 1, $sent + $size))->map(fn (int $i): string => "ceiling{$i}@example.test")->implode("\n");
            $sent += $size;
            $count -= $size;

            livewire(InviteWorkspaceMembers::class, ['workspace' => $workspace])
                ->callAction('invitePeople', ['emails' => $emails, 'role' => WorkspaceRole::Member->value]);

            $this->travel(2)->minutes();
        }
    };

    $invite($first, $workspaceHour + 1);

    expect($first->workspaceInvitations()->count())->toBe($workspaceHour);

    $invite($second, $senderHour - $workspaceHour + 1);

    expect($second->workspaceInvitations()->count())->toBe($senderHour - $workspaceHour);

    while ($first->workspaceInvitations()->count() < $workspaceDay) {
        $this->travel(61)->minutes();
        $invite($first, min($workspaceHour, $workspaceDay - $first->workspaceInvitations()->count()));
    }

    $this->travel(61)->minutes();
    $invite($first, 1);

    expect($first->workspaceInvitations()->count())->toBe($workspaceDay);
});
