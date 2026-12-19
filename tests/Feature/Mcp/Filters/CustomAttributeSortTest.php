<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Mcp\Servers\RelaticleServer;
use App\Mcp\Tools\Opportunity\ListOpportunitiesTool;
use App\Mcp\Tools\People\ListPeopleTool;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\User;
use App\Queries\CustomAttributeFilterSchema;
use App\Queries\Sorts\CustomAttributeSort;
use App\Support\CurrentWorkspace;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(CustomAttributeSort::class, CustomAttributeFilterSchema::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->personalWorkspace();
    $this->actingAs($this->user);
    resolve(CurrentWorkspace::class)->set($this->workspace);
});

function opportunityNamesSortedBy(User $user, string $field, string $direction): array
{
    $names = [];

    RelaticleServer::actingAs($user)
        ->tool(ListOpportunitiesTool::class, ['sort' => ['field' => $field, 'direction' => $direction]])
        ->assertOk()
        ->assertStructuredContent(function (AssertableJson $json) use (&$names): void {
            $names = array_column(array_column($json->toArray()['items'], 'attributes'), 'name');
            $json->etc();
        });

    return $names;
}

it('sorts opportunities by a custom attribute in each direction', function (string $direction, array $expected): void {
    $amount = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'amount');
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Mid'])->saveCustomAttributeValue($amount, 50000);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'High'])->saveCustomAttributeValue($amount, 100000);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Low'])->saveCustomAttributeValue($amount, 1000);

    expect(opportunityNamesSortedBy($this->user, 'amount', $direction))->toBe($expected);
})->with([
    'ascending' => ['asc', ['Low', 'Mid', 'High']],
    'descending' => ['desc', ['High', 'Mid', 'Low']],
]);

it('puts an opportunity without a value last in each direction', function (string $direction, array $expected): void {
    $amount = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'amount');
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Empty']);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'High'])->saveCustomAttributeValue($amount, 100000);
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Low'])->saveCustomAttributeValue($amount, 1000);

    expect(opportunityNamesSortedBy($this->user, 'amount', $direction))->toBe($expected);
})->with([
    'ascending' => ['asc', ['Low', 'High', 'Empty']],
    'descending' => ['desc', ['High', 'Low', 'Empty']],
]);

it('sorts opportunities by stage position, not by option id', function (): void {
    $stage = WorkspaceCustomAttribute::byCode($this->workspace->getKey(), 'opportunity', 'stage');
    $options = $stage->options()->reorder()->orderBy('id')->get();
    $options->values()->each(fn (CustomAttributeOption $option, int $index): bool => $option->update(['sort_order' => $options->count() - $index]));
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Later'])->saveCustomAttributeValue($stage, $options->first()->getKey());
    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Earlier'])->saveCustomAttributeValue($stage, $options->last()->getKey());

    expect(opportunityNamesSortedBy($this->user, 'stage', 'asc'))->toBe(['Earlier', 'Later'])
        ->and(opportunityNamesSortedBy($this->user, 'stage', 'desc'))->toBe(['Later', 'Earlier']);
});

it('sorts by a custom attribute created after an earlier sort', function (): void {
    $high = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'High']);
    $low = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Low']);
    opportunityNamesSortedBy($this->user, 'amount', 'asc');

    $score = resolve(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'opportunity', 'name' => 'Score', 'code' => 'score', 'type' => 'number']);
    $high->saveCustomAttributeValue($score, 90);
    $low->saveCustomAttributeValue($score, 10);

    expect(opportunityNamesSortedBy($this->user, 'score', 'asc'))->toBe(['Low', 'High'])
        ->and(opportunityNamesSortedBy($this->user, 'score', 'desc'))->toBe(['High', 'Low']);
});

it('refuses a sort by a custom attribute that holds a list', function (string $field): void {
    RelaticleServer::actingAs($this->user)
        ->tool(ListPeopleTool::class, ['sort' => ['field' => $field]])
        ->assertHasErrors(["Requested sort(s) `{$field}` is not allowed. Allowed sort(s) are `name, created_at, updated_at, job_title`."]);
})->with(['emails', 'phone_number', 'linkedin']);
