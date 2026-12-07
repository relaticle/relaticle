<?php

declare(strict_types=1);

use App\Actions\Note\UpdateNote;
use App\Actions\Task\UpdateTask;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Support\LongTextForModel;
use Relaticle\Chat\Tools\Company\GetCompanyTool;
use Relaticle\Chat\Tools\Company\ListCompaniesTool;
use Relaticle\Chat\Tools\Note\GetNoteTool;
use Relaticle\Chat\Tools\Opportunity\ListOpportunitiesTool;
use Relaticle\Chat\Tools\People\ListPeopleTool;
use Relaticle\Chat\Tools\Task\GetTaskTool;
use Relaticle\Chat\Tools\Task\ListTasksTool;

mutates(GetCompanyTool::class);
mutates(ListCompaniesTool::class);
mutates(ListPeopleTool::class);
mutates(ListOpportunitiesTool::class);
mutates(GetNoteTool::class);
mutates(GetTaskTool::class);
mutates(ListTasksTool::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    Auth::guard('web')->setUser($this->user);
});

it('returns no included key when include is omitted', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
    ])), true);

    expect($payload)->not->toHaveKey('included');
});

it('returns related notes and tasks with totals when requested', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $acme->notes()->attach(Note::factory()->for($this->workspace)->create(['title' => 'Discovery call']));
    $acme->tasks()->attach(Task::factory()->for($this->workspace)->create(['title' => 'Send proposal']));

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['notes', 'tasks'],
    ])), true);

    expect($payload['included']['notes']['total'])->toBe(1)
        ->and($payload['included']['notes']['showing'])->toBe(1)
        ->and(array_column(array_column($payload['included']['notes']['items'], 'attributes'), 'title'))->toContain('Discovery call')
        ->and(array_column(array_column($payload['included']['tasks']['items'], 'attributes'), 'title'))->toContain('Send proposal');
});

it('caps included items at ten while reporting the true total', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    foreach (range(1, 14) as $i) {
        $acme->notes()->attach(Note::factory()->for($this->workspace)->create(['title' => "Note {$i}"]));
    }

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['notes'],
    ])), true);

    expect($payload['included']['notes']['total'])->toBe(14)
        ->and($payload['included']['notes']['showing'])->toBe(10)
        ->and($payload['included']['notes']['items'])->toHaveCount(10);
});

it('clamps the page size at 25 whether or not includes are requested', function (): void {
    Company::factory()->count(30)->for($this->workspace)->create();

    $withIncludes = json_decode(resolve(ListCompaniesTool::class)->handle(new Request([
        'per_page' => 50,
        'include' => ['people'],
    ])), true);

    $withoutIncludes = json_decode(resolve(ListCompaniesTool::class)->handle(new Request([
        'per_page' => 50,
    ])), true);

    expect($withIncludes['total'])->toBe(30)
        ->and($withIncludes['showing'])->toBe(25)
        ->and($withoutIncludes['showing'])->toBe(25);
});

it('returns an error naming the valid includes when given an unknown one', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['invoices'],
    ])), true);

    expect($payload)->toHaveKey('error')
        ->and($payload['error'])->toContain('invoices')
        ->and($payload['error'])->toContain('notes');
});

it('returns custom attribute values on included items, not just native columns', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $note = Note::factory()->for($this->workspace)->create(['title' => 'Discovery call']);
    $acme->notes()->attach($note);
    resolve(UpdateNote::class)->execute($this->user, $note, [
        'custom_attributes' => ['body' => 'They churn because onboarding takes six weeks.'],
    ]);

    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send proposal']);
    $acme->tasks()->attach($task);
    resolve(UpdateTask::class)->execute($this->user, $task, [
        'custom_attributes' => ['description' => 'Include the six-week onboarding fix.'],
    ]);

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['notes', 'tasks'],
    ])), true);

    expect($payload['included']['notes']['items'][0]['attributes']['custom_attributes']['body'])
        ->toContain('onboarding takes six weeks')
        ->and($payload['included']['tasks']['items'][0]['attributes']['custom_attributes']['description'])
        ->toContain('six-week onboarding fix');
});

it('does not include records from another workspace', function (): void {
    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $theirs = Company::factory()->for($otherUser->currentWorkspace)->create(['name' => 'Theirs']);
    $theirs->notes()->attach(Note::factory()->for($otherUser->currentWorkspace)->create(['title' => 'Their note']));

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $theirs->getKey(),
        'include' => ['notes'],
    ])), true);

    expect($payload)->toHaveKey('error');
});

it('excludes a related record that belongs to another workspace, even when attached via pivot', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $otherUser = User::factory()->withPersonalWorkspace()->create();
    $crossWorkspaceNote = Note::factory()->for($otherUser->currentWorkspace)->create(['title' => 'Not yours']);
    $acme->notes()->attach($crossWorkspaceNote);

    $ownNote = Note::factory()->for($this->workspace)->create(['title' => 'Discovery call']);
    $acme->notes()->attach($ownNote);

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['notes'],
    ])), true);

    // `total` as well as `showing`: an unscoped loadCount would report the
    // cross-workspace note the items list omits, so one relation would state two
    // different totals here and in the list tool's row.
    expect($payload['included']['notes']['showing'])->toBe(1)
        ->and($payload['included']['notes']['total'])->toBe(1)
        ->and(array_column(array_column($payload['included']['notes']['items'], 'attributes'), 'title'))
        ->toBe(['Discovery call']);
});

it('shortens a long free-text value on an included item the way a list row does, and marks it', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $note = Note::factory()->for($this->workspace)->create(['title' => 'Discovery call']);
    $acme->notes()->attach($note);

    $longBody = '<p>'.str_repeat('Onboarding takes six weeks and churn follows. ', 40).'</p>';
    resolve(UpdateNote::class)->execute($this->user, $note, [
        'custom_attributes' => ['body' => $longBody],
    ]);

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['notes'],
    ])), true);

    $item = $payload['included']['notes']['items'][0];
    $body = $item['attributes']['custom_attributes']['body'];

    expect($body)->not->toContain('<p>')
        ->and(mb_strlen($body))->toBe(LongTextForModel::CONCISE_LIMIT)
        ->and($body)->not->toEndWith('...')
        ->and($item['truncated_fields'])->toBe(['body']);
});

it('keeps the paragraphs of a free-text custom attribute value apart on an included item', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $note = Note::factory()->for($this->workspace)->create(['title' => 'Discovery call']);
    $acme->notes()->attach($note);

    resolve(UpdateNote::class)->execute($this->user, $note, [
        'custom_attributes' => ['body' => '<p>Budget &amp; timeline agreed.</p><p>Send the contract.</p>'],
    ]);

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['notes'],
    ])), true);

    expect($payload['included']['notes']['items'][0]['attributes']['custom_attributes']['body'])
        ->toBe('Budget & timeline agreed. Send the contract.');
});

it('does not strip or truncate a non-text custom attribute value on an included item', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send proposal']);
    $acme->tasks()->attach($task);

    $priorityField = CustomAttribute::query()
        ->where('tenant_id', $this->workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'priority')
        ->with('options')
        ->firstOrFail();
    $highOption = $priorityField->options->firstWhere('name', 'High');

    resolve(UpdateTask::class)->execute($this->user, $task, [
        'custom_attributes' => ['priority' => (string) $highOption->getKey()],
    ]);

    $payload = json_decode(resolve(GetCompanyTool::class)->handle(new Request([
        'id' => (string) $acme->getKey(),
        'include' => ['tasks'],
    ])), true);

    expect($payload['included']['tasks']['items'][0]['attributes']['custom_attributes']['priority'])
        ->toBe([
            'id' => (string) $highOption->getKey(),
            'label' => 'High',
        ]);
});

// --- list tool: `include` attaches related records per row and a chip column ---

it('lists companies with included opportunities and a chip column', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    Opportunity::factory()->count(4)->for($this->workspace)->create(['company_id' => $acme->getKey()]);

    // A second row with its own, smaller set of opportunities: proves the
    // per-row cap is applied per row, not once across the whole page (an
    // eager-load `->limit()` spanning every row in the page would starve
    // whichever row's related records did not sort first).
    $globex = Company::factory()->for($this->workspace)->create(['name' => 'Globex']);
    Opportunity::factory()->count(1)->for($this->workspace)->create(['company_id' => $globex->getKey()]);

    $payload = json_decode(resolve(ListCompaniesTool::class)->handle(new Request(['include' => ['opportunities']])), true);

    $acmeRow = collect($payload['data'])->firstWhere('id', (string) $acme->getKey());
    $globexRow = collect($payload['data'])->firstWhere('id', (string) $globex->getKey());

    expect($acmeRow['included']['opportunities']['total'])->toBe(4)
        ->and($acmeRow['included']['opportunities']['showing'])->toBe(3)
        ->and($acmeRow['included']['opportunities']['items'])->toHaveCount(3)
        ->and($acmeRow['included']['opportunities']['items'][0])->toHaveKeys(['id', 'name', 'url'])
        ->and($globexRow['included']['opportunities']['total'])->toBe(1)
        ->and($globexRow['included']['opportunities']['showing'])->toBe(1);

    $column = collect($payload['display_block']['columns'])->firstWhere('key', '_include_opportunities');
    expect($column)->not->toBeNull();

    $cell = collect($payload['display_block']['rows'])->firstWhere('id', (string) $acme->getKey())['cells']['_include_opportunities'];
    expect($cell)->toBeArray()->and($cell)->toHaveCount(3)
        ->and($cell[0])->toHaveKeys(['label', 'url', 'type'])
        ->and($cell[0]['type'])->toBe('opportunity');
});

it('rejects an unknown include on a list tool with the standard error envelope', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $payload = json_decode(resolve(ListCompaniesTool::class)->handle(new Request(['include' => ['bogus']])), true);

    expect($payload)->toHaveKey('error')
        ->and($payload['error'])->toContain('bogus')
        ->and($payload['error'])->toContain('opportunities');
});

it('returns no included key on a list row when include is omitted', function (): void {
    Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $payload = json_decode(resolve(ListCompaniesTool::class)->handle(new Request([])), true);

    expect($payload['data'][0])->not->toHaveKey('included');
});

it('excludes an included note that belongs to another workspace from a list row', function (): void {
    $acme = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);

    $otherWorkspace = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $crossWorkspaceNote = Note::factory()->for($otherWorkspace)->create(['title' => 'Not yours']);
    $acme->notes()->attach($crossWorkspaceNote);

    $ownNote = Note::factory()->for($this->workspace)->create(['title' => 'Discovery call']);
    $acme->notes()->attach($ownNote);

    $payload = json_decode(resolve(ListCompaniesTool::class)->handle(new Request(['include' => ['notes']])), true);

    $row = collect($payload['data'])->firstWhere('id', (string) $acme->getKey());

    expect($row['included']['notes']['total'])->toBe(1)
        ->and($row['included']['notes']['showing'])->toBe(1)
        ->and($row['included']['notes']['items'][0]['name'])->toBe('Discovery call');
});

it('lists people with included tasks, truncated past the per-row limit', function (): void {
    $jane = People::factory()->for($this->workspace)->create(['name' => 'Jane']);
    $jane->tasks()->attach(Task::factory()->count(5)->for($this->workspace)->create());

    $payload = json_decode(resolve(ListPeopleTool::class)->handle(new Request(['include' => ['tasks']])), true);

    $row = collect($payload['data'])->firstWhere('id', (string) $jane->getKey());

    expect($row['included']['tasks']['total'])->toBe(5)
        ->and($row['included']['tasks']['showing'])->toBe(3)
        ->and($row['included']['tasks']['items'])->toHaveCount(3)
        ->and($row['included']['tasks']['items'][0])->toHaveKeys(['id', 'name', 'url']);
});

it('lists opportunities with included notes', function (): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Big deal']);
    $opportunity->notes()->attach(Note::factory()->count(2)->for($this->workspace)->create());

    $payload = json_decode(resolve(ListOpportunitiesTool::class)->handle(new Request(['include' => ['notes']])), true);

    $row = collect($payload['data'])->firstWhere('id', (string) $opportunity->getKey());

    expect($row['included']['notes']['total'])->toBe(2)
        ->and($row['included']['notes']['showing'])->toBe(2)
        ->and($row['included']['notes']['items'])->toHaveCount(2)
        ->and($row['included']['notes']['items'][0])->toHaveKeys(['id', 'name', 'url']);
});

it('returns the records a task is attached to when requested', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send proposal']);
    $task->companies()->attach(Company::factory()->for($this->workspace)->create(['name' => 'Acme']));
    $task->people()->attach(People::factory()->for($this->workspace)->create(['name' => 'Dana Reed']));
    $task->opportunities()->attach(Opportunity::factory()->for($this->workspace)->create(['name' => 'Acme renewal']));

    $payload = json_decode(resolve(GetTaskTool::class)->handle(new Request([
        'id' => (string) $task->getKey(),
        'include' => ['companies', 'people', 'opportunities'],
    ])), true);

    expect(array_column(array_column($payload['included']['companies']['items'], 'attributes'), 'name'))->toContain('Acme')
        ->and(array_column(array_column($payload['included']['people']['items'], 'attributes'), 'name'))->toContain('Dana Reed')
        ->and(array_column(array_column($payload['included']['opportunities']['items'], 'attributes'), 'name'))->toContain('Acme renewal');
});

it('attaches related companies to each row of a task list', function (): void {
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send proposal']);
    $task->companies()->attach(Company::factory()->for($this->workspace)->create(['name' => 'Acme']));

    $payload = json_decode(resolve(ListTasksTool::class)->handle(new Request([
        'include' => ['companies'],
    ])), true);

    $row = collect($payload['data'])->firstWhere('id', (string) $task->getKey());

    expect($row['included']['companies']['total'])->toBe(1)
        ->and(array_column($row['included']['companies']['items'], 'name'))->toContain('Acme');
});

it('returns the records a note is attached to when requested', function (): void {
    $note = Note::factory()->for($this->workspace)->create(['title' => 'Discovery call']);
    $note->companies()->attach(Company::factory()->for($this->workspace)->create(['name' => 'Acme']));
    $note->people()->attach(People::factory()->for($this->workspace)->create(['name' => 'Dana Reed']));
    $note->opportunities()->attach(Opportunity::factory()->for($this->workspace)->create(['name' => 'Acme renewal']));

    $payload = json_decode(resolve(GetNoteTool::class)->handle(new Request([
        'id' => (string) $note->getKey(),
        'include' => ['companies', 'people', 'opportunities'],
    ])), true);

    expect(array_column(array_column($payload['included']['companies']['items'], 'attributes'), 'name'))->toContain('Acme')
        ->and(array_column(array_column($payload['included']['people']['items'], 'attributes'), 'name'))->toContain('Dana Reed')
        ->and(array_column(array_column($payload['included']['opportunities']['items'], 'attributes'), 'name'))->toContain('Acme renewal');
});
