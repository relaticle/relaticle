<?php

declare(strict_types=1);

use App\Actions\Company\UpdateCompany;
use App\Actions\Note\UpdateNote;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Actions\Task\UpdateTask;
use App\Features\OnboardSeed;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributes\CustomAttributeInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\Tools\CustomAttributesRequestValidator;
use Relaticle\Chat\Tools\Company\UpdateCompanyTool;
use Relaticle\Chat\Tools\Note\UpdateNoteTool;
use Relaticle\Chat\Tools\Opportunity\UpdateOpportunityTool;
use Relaticle\Chat\Tools\People\UpdatePersonTool;
use Relaticle\Chat\Tools\Task\CreateTaskTool;
use Relaticle\Chat\Tools\Task\ListTasksTool;
use Relaticle\Chat\Tools\Task\UpdateTaskTool;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\LegacyCompanyDomains;

mutates(CustomAttributeInput::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    Auth::guard('web')->setUser($this->user);

    DB::table('agent_conversations')->insert([
        'id' => '019df800-3333-7000-8000-000000000123',
        'participant_type' => 'user',
        'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(),
        'title' => '',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

afterEach(function (): void {
    TenantContextService::setTenantId(null);
});

it('updates the task description via custom_attributes and persists as text_value', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['description' => 'Long body text']);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(rawValueForCustomAttributesTest($task, 'description', 'text_value'))->toContain('Long body text');
});

it('updates the task status by option label and persists the option id', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['status' => 'In progress']);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(optionLabelForCustomAttributesTest($task, 'status'))->toBe('In progress');
});

it('updates the task priority by option label and persists the option id', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['priority' => 'High']);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(optionLabelForCustomAttributesTest($task, 'priority'))->toBe('High');
});

it('updates the task due_date via ISO 8601 and persists as datetime_value', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['due_date' => '2026-06-15T09:30:00Z']);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    $stored = rawValueForCustomAttributesTest($task, 'due_date', 'datetime_value');
    expect($stored)->not->toBeNull()
        ->and((string) $stored)->toContain('2026-06-15');
});

it('asks for a utc offset on a proposed date-time that has none', function (): void {
    $this->user->forceFill(['timezone' => 'Asia/Yerevan'])->save();
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);
    $proposals = PendingAction::query()->count();

    $result = json_decode(runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['due_date' => '2026-10-10T15:00:00']), true);

    expect(json_encode($result))->toContain('due_date needs a UTC offset, such as 2026-10-10T15:00:00+04:00')
        ->and(PendingAction::query()->count())->toBe($proposals);
});

it('shows a proposed date-time on the calendar day of the viewer', function (): void {
    $this->user->forceFill(['timezone' => 'America/Los_Angeles'])->save();
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['due_date' => '2026-10-01T18:00:00-07:00']);

    $card = collect(latestPendingForCustomAttributesTest()->display_data['fields'])->firstWhere('code', 'due_date');

    expect($card['new'])->toBe('Oct 1, 2026');
});

it('reads a proposed date with no time as the start of that day for the viewer, and finds it by that day', function (): void {
    $this->user->forceFill(['timezone' => 'America/New_York'])->save();
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send the renewal']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['due_date' => '2026-09-15']);
    $proposal = latestPendingForCustomAttributesTest();
    resolve(UpdateTask::class)->execute($this->user, $task, $proposal->action_data);

    $found = json_decode(resolve(ListTasksTool::class)->handle(new Request([
        'filter' => ['custom_attributes' => ['due_date' => ['$eq' => '2026-09-15']]],
        'lookup' => true,
    ])), true);

    expect(collect($proposal->display_data['fields'])->firstWhere('code', 'due_date')['new'])->toBe('Sep 15, 2026')
        ->and((string) rawValueForCustomAttributesTest($task, 'due_date', 'datetime_value'))->toStartWith('2026-09-15 04:00:00')
        ->and(array_column(array_column($found['data'], 'attributes'), 'title'))->toBe(['Send the renewal']);
});

it('proposes an update with the envelope every write tool shares', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $envelope = json_decode(runUpdateToolForCustomAttributesTest(UpdateCompanyTool::class, $company, ['domains' => ['acme.io']]), true);

    expect(array_keys($envelope))->toBe(['type', 'pending_action_id', 'turn_id', 'action', 'entity_type', 'operation', 'data', 'display', 'summary', 'meta'])
        ->and($envelope['meta'])->toBe(['agent_should_stop' => true]);
});

it('updates company domains via custom_attributes and persists as json_value', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    runUpdateToolForCustomAttributesTest(UpdateCompanyTool::class, $company, ['domains' => ['acme.com', 'acme.io']]);
    resolve(UpdateCompany::class)->execute($this->user, $company, latestPendingForCustomAttributesTest()->action_data);

    $stored = jsonValueForCustomAttributesTest($company, 'domains');
    expect($stored)->toBe(['acme.com', 'acme.io']);
});

it('accepts a company keeping its own legacy domain while another company holds the canonical form', function (): void {
    ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    runUpdateToolForCustomAttributesTest(UpdateCompanyTool::class, $own, ['domains' => ['https://acme.com', 'fresh.com']]);
    resolve(UpdateCompany::class)->execute($this->user, $own, latestPendingForCustomAttributesTest()->action_data);

    expect(jsonValueForCustomAttributesTest($own, 'domains'))->toBe(['acme.com', 'fresh.com']);
});

it('rejects a domain another company holds in a different spelling', function (): void {
    ['own' => $own] = LegacyCompanyDomains::seed($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $response = runUpdateToolForCustomAttributesTest(UpdateCompanyTool::class, $own, ['domains' => ['https://acme.com', 'www.other.com']]);

    expect($response)->toContain('www.other.com')
        ->and(PendingAction::query()->count())->toBe(0);
});

it('proposes no change for a domain that only differs by spelling', function (string $spelling): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $company->saveCustomAttributes(['domains' => ['acme.com']]);

    $response = json_decode(runUpdateToolForCustomAttributesTest(UpdateCompanyTool::class, $company, ['domains' => [$spelling]]), true);

    expect($response['error'])->toContain('Nothing to update')
        ->and($response['skipped'][0]['reason'])->toContain('Already up to date')
        ->and(PendingAction::query()->count())->toBe(0);
})->with([
    'url with www' => ['https://www.acme.com'],
    'upper case host with a path' => ['ACME.com/about'],
]);

it('proposes no change for a list repeating the stored value in another spelling', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $company->saveCustomAttributes(['domains' => ['acme.com']]);

    $response = json_decode(runUpdateToolForCustomAttributesTest(UpdateCompanyTool::class, $company, ['domains' => ['acme.com', 'www.acme.com']]), true);

    expect($response['error'])->toContain('Nothing to update')
        ->and(PendingAction::query()->count())->toBe(0);
});

it('proposes no change for a phone that only differs by formatting', function (): void {
    $person = People::factory()->for($this->workspace)->create(['name' => 'Ana']);
    $person->saveCustomAttributes(['phone_number' => ['+14155550100']]);

    $response = json_decode(runUpdateToolForCustomAttributesTest(UpdatePersonTool::class, $person, ['phone_number' => ['+1 (415) 555-0100']]), true);

    expect($response['error'])->toContain('Nothing to update')
        ->and(PendingAction::query()->count())->toBe(0);
});

it('proposes no change for a :dataset already stored', function (string $toolClass, string $modelClass, string $code, string $stored, string $proposed): void {
    $model = $modelClass::factory()->for($this->workspace)->create();
    $model->saveCustomAttributes([$code => $stored]);

    $response = json_decode(runUpdateToolForCustomAttributesTest($toolClass, $model, [$code => $proposed]), true);

    expect($response['error'] ?? null)->toContain('Nothing to update')
        ->and(PendingAction::query()->count())->toBe(0);
})->with([
    'date' => [UpdateOpportunityTool::class, Opportunity::class, 'close_date', '2027-01-29', '2027-01-29'],
    'date-time given with an offset' => [UpdateTaskTool::class, Task::class, 'due_date', '2026-06-15 09:30:00', '2026-06-15T13:30:00+04:00'],
]);

it('shows the value an approval will store for a link or phone proposal', function (string $toolClass, string $modelClass, string $actionClass, string $code, array $stored, array $proposed): void {
    $model = $modelClass::factory()->for($this->workspace)->create();
    $model->saveCustomAttributes([$code => $stored]);

    runUpdateToolForCustomAttributesTest($toolClass, $model, [$code => $proposed]);
    $pending = latestPendingForCustomAttributesTest();
    resolve($actionClass)->execute($this->user, $model, $pending->action_data);

    $card = collect($pending->display_data['fields'])->firstWhere('code', $code);
    $written = jsonValueForCustomAttributesTest($model, $code);

    expect($card['new'])->toBe(implode(', ', $written))
        ->and($card['values'])->toBe($written);
})->with([
    'company domains' => [UpdateCompanyTool::class, Company::class, UpdateCompany::class, 'domains', ['acme.com'], ['https://www.acme.com/pricing', 'beta.com']],
    'person phone' => [UpdatePersonTool::class, People::class, UpdatePeople::class, 'phone_number', ['+14155550100'], ['+1 (415) 555-0200']],
]);

it('updates the note body via custom_attributes and persists as text_value', function (): void {
    $note = Note::factory()->for($this->workspace)->create(['title' => 'N']);

    runUpdateToolForCustomAttributesTest(UpdateNoteTool::class, $note, ['body' => 'Body text']);
    resolve(UpdateNote::class)->execute($this->user, $note, latestPendingForCustomAttributesTest()->action_data);

    expect(rawValueForCustomAttributesTest($note, 'body', 'text_value'))->toContain('Body text');
});

it('updates the opportunity stage by option label and persists the option id', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'O']);

    $stageLabel = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'opportunity')
        ->where('code', 'stage')
        ->firstOrFail()
        ->options
        ->first()
        ->name;

    runUpdateToolForCustomAttributesTest(UpdateOpportunityTool::class, $opportunity, ['stage' => $stageLabel]);
    resolve(UpdateOpportunity::class)->execute($this->user, $opportunity, latestPendingForCustomAttributesTest()->action_data);

    expect(optionLabelForCustomAttributesTest($opportunity, 'stage'))->toBe($stageLabel);
});

it('updates person emails via custom_attributes and persists as json_value', function (): void {
    $person = People::factory()->for($this->workspace)->create(['name' => 'P']);

    runUpdateToolForCustomAttributesTest(UpdatePersonTool::class, $person, ['emails' => ['p@example.com']]);
    resolve(UpdatePeople::class)->execute($this->user, $person, latestPendingForCustomAttributesTest()->action_data);

    expect(jsonValueForCustomAttributesTest($person, 'emails'))->toBe(['p@example.com']);
});

it('returns a tool error for an unknown custom attribute code', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    $tool = resolve(UpdateTaskTool::class);
    $tool->setConversationId('019df800-3333-7000-8000-000000000123');

    $response = $tool->handle(new Request(['records' => [[
        'id' => (string) $task->id,
        'custom_attributes' => ['this_does_not_exist' => 'whatever'],
    ]]]));

    expect($response)->toContain('this_does_not_exist');
});

it('returns a tool error for an unknown option label on a choice field', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    $tool = resolve(UpdateTaskTool::class);
    $tool->setConversationId('019df800-3333-7000-8000-000000000123');

    $response = $tool->handle(new Request(['records' => [[
        'id' => (string) $task->id,
        'custom_attributes' => ['status' => 'Bananas'],
    ]]]));

    expect($response)->toContain('Bananas');
});

/**
 * @param  class-string  $toolClass
 * @param  array<string, mixed>  $customAttributes
 */
function runUpdateToolForCustomAttributesTest(string $toolClass, Model $model, array $customAttributes): string
{
    $tool = resolve($toolClass);
    $tool->setConversationId('019df800-3333-7000-8000-000000000123');

    return $tool->handle(new Request(['records' => [[
        'id' => (string) $model->getKey(),
        'custom_attributes' => $customAttributes,
    ]]]));
}

function latestPendingForCustomAttributesTest(): PendingAction
{
    // Ordered by key, not created_at: two writes inside the same second tie on
    // the timestamp and `latest()` then returns an arbitrary one of them.
    /** @var PendingAction */
    return PendingAction::query()->orderByDesc('id')->firstOrFail();
}

it('clears a single-choice custom attribute when chat passes null', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['priority' => 'High']);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(rawValueForCustomAttributesTest($task, 'priority', 'string_value'))->not->toBeNull();

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['priority' => null]);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(rawValueForCustomAttributesTest($task, 'priority', 'string_value'))->toBeNull();
});

it('clears a text custom attribute when chat passes null', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['description' => 'Long body text']);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(rawValueForCustomAttributesTest($task, 'description', 'text_value'))->toContain('Long body text');

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['description' => null]);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(rawValueForCustomAttributesTest($task, 'description', 'text_value'))->toBeNull();
});

function rawValueForCustomAttributesTest(Model $model, string $code, string $column): mixed
{
    $field = CustomAttribute::query()
        ->where('tenant_id', $model->getAttribute('workspace_id'))
        ->where('entity_type', morphAliasForCustomAttributesTest($model))
        ->where('code', $code)
        ->firstOrFail();

    return DB::table('custom_attribute_values')
        ->where('entity_id', $model->getKey())
        ->where('custom_attribute_id', $field->getKey())
        ->value($column);
}

/**
 * @return array<int, string>|null
 */
function jsonValueForCustomAttributesTest(Model $model, string $code): ?array
{
    $raw = rawValueForCustomAttributesTest($model, $code, 'json_value');

    if ($raw === null) {
        return null;
    }

    if (is_array($raw)) {
        /** @var array<int, string> */
        return array_values($raw);
    }

    if (! is_string($raw)) {
        return null;
    }

    $decoded = json_decode($raw, true);

    return is_array($decoded) ? array_values(array_map(strval(...), $decoded)) : null;
}

function optionLabelForCustomAttributesTest(Model $model, string $code): ?string
{
    $field = CustomAttribute::query()
        ->where('tenant_id', $model->getAttribute('workspace_id'))
        ->where('entity_type', morphAliasForCustomAttributesTest($model))
        ->where('code', $code)
        ->with('options')
        ->firstOrFail();

    $optionId = DB::table('custom_attribute_values')
        ->where('entity_id', $model->getKey())
        ->where('custom_attribute_id', $field->getKey())
        ->value('string_value');

    if (! is_string($optionId)) {
        return null;
    }

    $option = $field->options->firstWhere('id', $optionId);

    return $option?->name;
}

function morphAliasForCustomAttributesTest(Model $model): string
{
    return match ($model::class) {
        Task::class => 'task',
        Company::class => 'company',
        Note::class => 'note',
        Opportunity::class => 'opportunity',
        People::class => 'people',
        default => throw new RuntimeException('unsupported model'),
    };
}

it('accepts an option label in any casing when writing a choice field', function (string $label): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'T']);

    runUpdateToolForCustomAttributesTest(UpdateTaskTool::class, $task, ['status' => $label]);
    resolve(UpdateTask::class)->execute($this->user, $task, latestPendingForCustomAttributesTest()->action_data);

    expect(optionLabelForCustomAttributesTest($task, 'status'))->toBe('In progress');
})->with(['In progress', 'in progress', 'IN PROGRESS', 'In Progress']);

it('resolves an option label identically whether filtering or writing', function (string $label, bool $valid): void {
    Task::factory()->for($this->workspace)->create(['title' => 'T']);

    TenantContextService::setTenantId($this->workspace->getKey());

    $readResult = json_decode((new ListTasksTool)->handle(new Request([
        'filter' => ['custom_attributes' => ['status' => ['$eq' => $label]]],
    ])), true);

    TenantContextService::setTenantId(null);

    $readAccepted = ! array_key_exists('error', $readResult);

    $writeAccepted = resolve(CustomAttributesRequestValidator::class)
        ->validate($this->user, 'task', ['status' => $label])->error === null;

    expect($readAccepted)->toBe($valid)
        ->and($writeAccepted)->toBe($valid);
})->with([
    'exact casing' => ['In progress', true],
    'lowercased' => ['in progress', true],
    'uppercased' => ['IN PROGRESS', true],
    'not an option' => ['Bananas', false],
]);

function writeToolQueryCount(string $toolClass, array $records): int
{
    $tool = resolve($toolClass);
    $tool->setConversationId('019df800-3333-7000-8000-000000000123');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $tool->handle(new Request(['records' => $records]));
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('proposes a batch of task updates in a fixed number of queries however many records it carries', function (): void {
    $tasks = Task::factory()->count(10)->for($this->workspace)->create();
    $record = fn (Task $task): array => [
        'id' => (string) $task->getKey(),
        'custom_attributes' => ['description' => 'New body', 'status' => 'In progress', 'priority' => 'High'],
    ];

    $three = writeToolQueryCount(UpdateTaskTool::class, $tasks->take(3)->map($record)->all());
    $ten = writeToolQueryCount(UpdateTaskTool::class, $tasks->map($record)->all());

    expect($ten)->toBeLessThanOrEqual($three);
});

it('proposes a batch of task creates in a fixed number of queries however many records it carries', function (): void {
    $record = fn (int $n): array => [
        'title' => "Task {$n}",
        'custom_attributes' => ['description' => 'Body', 'status' => 'In progress', 'priority' => 'High'],
    ];

    $three = writeToolQueryCount(CreateTaskTool::class, array_map($record, range(1, 3)));
    $ten = writeToolQueryCount(CreateTaskTool::class, array_map($record, range(1, 10)));

    expect($ten)->toBeLessThanOrEqual($three);
});
