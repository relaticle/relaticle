<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\PhoneSearch;
use App\Support\RichTextSearch;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Tools\SearchCrmTool;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(SearchCrmTool::class, PhoneSearch::class, RichTextSearch::class);

it('finds a person by their email custom attribute value, not just their name', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    $workspace = $user->currentWorkspace;

    TenantContextService::setTenantId($workspace->getKey());
    $person = People::factory()->for($workspace)->create(['name' => 'Patrick Collison']);
    $person->update(['custom_attributes' => ['emails' => ['patrick@stripe.com']]]);
    TenantContextService::setTenantId(null);

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => 'stripe'])), true);

    expect(collect($results['people'])->pluck('name'))->toContain('Patrick Collison');
});

it('never matches an option id or rich text markup that merely contains the query', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    $workspace = $user->currentWorkspace;

    $statusField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $workspace->getKey())
        ->where('entity_type', 'task')
        ->where('code', 'status')
        ->firstOrFail();

    $optionId = (string) $statusField->options->firstWhere('name', 'To do')->id;

    $task = Task::factory()->for($workspace)->create(['title' => 'Roadmap task']);
    $task->saveCustomAttributeValue($statusField, $optionId);

    TenantContextService::setTenantId($workspace->getKey());
    $note = Note::factory()->for($workspace)->create(['title' => 'Meeting notes']);
    $note->update(['custom_attributes' => ['body' => "<p><a href=\"https://relaticle.com/{$optionId}\">Follow up</a></p>"]]);
    TenantContextService::setTenantId(null);

    $storedStatus = DB::table('custom_attribute_values')
        ->where('entity_type', 'task')
        ->where('entity_id', $task->getKey())
        ->value('string_value');
    $storedBody = DB::table('custom_attribute_values')
        ->where('entity_type', 'note')
        ->where('entity_id', $note->getKey())
        ->value('text_value');

    expect($storedStatus)->toBe($optionId)
        ->and($storedBody)->toContain($optionId);

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => $optionId])), true);

    expect($results['tasks'])->toBeEmpty()
        ->and($results['notes'])->toBeEmpty();
});

it('never surfaces another tenant\'s matching custom attribute value', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);

    $outsider = User::factory()->withPersonalWorkspace()->create();
    $outsiderWorkspace = $outsider->currentWorkspace;

    TenantContextService::setTenantId($outsiderWorkspace->getKey());
    $theirPerson = People::factory()->for($outsiderWorkspace)->create(['name' => 'Foreign Contact']);
    $theirPerson->update(['custom_attributes' => ['emails' => ['contact@stripe.com']]]);
    TenantContextService::setTenantId(null);

    $storedEmails = DB::table('custom_attribute_values')
        ->where('entity_type', 'people')
        ->where('entity_id', $theirPerson->getKey())
        ->where('tenant_id', $outsiderWorkspace->getKey())
        ->value('json_value');

    expect($storedEmails)->toContain('stripe');

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => 'stripe'])), true);

    expect($results['people'])->toBeEmpty();
});

it('discloses truncation instead of presenting a capped list as the whole truth', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    Company::factory()->count(7)->for($user->currentWorkspace)->create(['name' => 'Truncation Probe Co']);

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => 'Truncation Probe', 'limit' => 5])), true);

    expect($results['companies'])->toHaveCount(5)
        ->and($results['truncated']['companies'])->toBeTrue()
        ->and($results['truncated']['people'])->toBeFalse();
});

it('reports no truncation when every match fits under the limit', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    Company::factory()->count(2)->for($user->currentWorkspace)->create(['name' => 'Fits Under Cap Co']);

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => 'Fits Under Cap', 'limit' => 5])), true);

    expect($results['companies'])->toHaveCount(2)
        ->and($results['truncated']['companies'])->toBeFalse();
});

it('finds a phone typed in any format', function (string $query, array $expected): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    $workspace = $user->currentWorkspace;

    TenantContextService::setTenantId($workspace->getKey());
    People::factory()->for($workspace)->create(['name' => 'Ana Phone'])->update(['custom_attributes' => ['phone_number' => ['+1 (415) 555-0100']]]);
    People::factory()->for($workspace)->create(['name' => 'Bob Phone'])->update(['custom_attributes' => ['phone_number' => ['+14155559999']]]);
    TenantContextService::setTenantId(null);

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => $query])), true);

    expect(collect($results['people'])->pluck('name')->sort()->values()->all())->toBe($expected);
})->with([
    'dashes' => ['415-555-0100', ['Ana Phone']],
    'brackets and spaces' => ['(415) 555 0100', ['Ana Phone']],
    'full international' => ['+1 415 555 0100', ['Ana Phone']],
    'another number' => ['(415) 555-9999', ['Bob Phone']],
    'fewer than seven digits' => ['415 555', []],
]);

it('does not match digits inside a field that is not a phone', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    $workspace = $user->currentWorkspace;

    TenantContextService::setTenantId($workspace->getKey());
    People::factory()->for($workspace)->create(['name' => 'Cy Email'])->update(['custom_attributes' => ['emails' => ['cy-415-555-0100@example.com']]]);
    TenantContextService::setTenantId(null);

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => '(415) 555 0100'])), true);

    expect($results['people'])->toBeEmpty();
});

it('finds a note and a task by a word in their rich text', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user);
    $workspace = $user->currentWorkspace;

    TenantContextService::setTenantId($workspace->getKey());
    Note::factory()->for($workspace)->create(['title' => 'Call recap'])
        ->update(['custom_attributes' => ['body' => '<p>Send a sample crate of <em>kumquat</em> before the review.</p>']]);
    Task::factory()->for($workspace)->create(['title' => 'Prepare samples'])
        ->update(['custom_attributes' => ['description' => '<p>Pack the <strong>kumquat</strong> crate.</p>']]);
    TenantContextService::setTenantId(null);

    $results = json_decode(app(SearchCrmTool::class)->handle(new Request(['query' => 'kumquat'])), true);

    expect(collect($results['notes'])->pluck('title')->all())->toBe(['Call recap'])
        ->and(collect($results['tasks'])->pluck('title')->all())->toBe(['Prepare samples']);
});
