<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Models\CustomAttributeOption;
use App\Models\SavedView;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;
use Relaticle\Chat\Actions\CreateSavedViewFromRules;
use Relaticle\Chat\Actions\UpdateSavedViewFromRules;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Services\Tools\SavedViewRules;
use Relaticle\Chat\Tools\SavedView\CreateSavedViewTool;
use Relaticle\Chat\Tools\SavedView\ListSavedViewsTool;
use Relaticle\Chat\Tools\SavedView\UpdateSavedViewTool;

mutates(CreateSavedViewTool::class, UpdateSavedViewTool::class, ListSavedViewsTool::class, SavedViewRules::class, CreateSavedViewFromRules::class, UpdateSavedViewFromRules::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);

    $this->conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $this->conversationId,
        'workspace_id' => $this->workspace->getKey(),
        'participant_type' => $this->user->getMorphClass(),
        'participant_id' => (string) $this->user->getKey(),
        'title' => 'Views',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

/**
 * @param  class-string<CreateSavedViewTool|UpdateSavedViewTool|ListSavedViewsTool>  $class
 * @param  array<string, mixed>  $input
 * @return array<string, mixed>
 */
function runSavedViewTool(string $class, string $conversationId, array $input): array
{
    $tool = resolve($class);

    if (method_exists($tool, 'setConversationId')) {
        $tool->setConversationId($conversationId);
    }

    return json_decode($tool->handle(new Request($input)), true, flags: JSON_THROW_ON_ERROR);
}

function stageOptionId(User $user, string $name): string
{
    return (string) CustomAttributeOption::query()
        ->withoutGlobalScopes()
        ->whereHas('customAttribute', fn ($query) => $query->withoutGlobalScopes()
            ->where('tenant_id', $user->currentWorkspace->getKey())
            ->where('entity_type', 'opportunity')
            ->where('code', 'stage'))
        ->where('name', $name)
        ->value('id');
}

it('creates a personal board view on approval, storing option labels as ids and me as the viewer', function (): void {
    $result = runSavedViewTool(CreateSavedViewTool::class, $this->conversationId, ['records' => [[
        'entity_type' => 'opportunity',
        'name' => 'Early deals',
        'type' => 'board',
        'filters' => [
            ['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => ['prospecting', 'Qualification']],
            ['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['me']],
        ],
    ]]]);

    expect($result['type'])->toBe('pending_action')
        ->and($result['entity_type'])->toBe('saved_view')
        ->and(SavedView::query()->count())->toBe(0);

    resolve(PendingActionService::class)->approve(PendingAction::query()->findOrFail($result['pending_action_id']), $this->user);

    $view = SavedView::query()->sole();
    $resolved = resolve(PendingActionService::class)->resolvedForConversation($this->conversationId, null);

    expect($resolved[0]['records'][0]['url'])->toBe("/r/board_view/{$view->getKey()}")
        ->and($view->user_id)->toBe($this->user->getKey())
        ->and($view->type)->toBe(SavedViewType::Board)
        ->and($view->entity)->toBe(CrmEntity::Opportunity)
        ->and($view->state->filters['conditions']['rules'])->toEqual([
            ['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => [stageOptionId($this->user, 'Prospecting'), stageOptionId($this->user, 'Qualification')]],
            ['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me']],
        ]);
});

it('links the view an approved card created, from the card itself', function (): void {
    $result = runSavedViewTool(CreateSavedViewTool::class, $this->conversationId, ['records' => [['entity_type' => 'opportunity', 'name' => 'Early deals', 'type' => 'board']]]);

    Livewire::test(ProposalCard::class, ['context' => 'conversation'])
        ->dispatch('proposal:set-active', id: $result['pending_action_id'], context: 'conversation')
        ->call('createCurrent')
        ->assertDispatched('proposal:resolved', fn (string $event, array $params): bool => str_contains((string) ($params['record']['url'] ?? ''), 'view='.SavedView::query()->sole()->getKey()));

    expect($result['display']['record_type'])->toBe('board_view');
});

it('proposes several views as one card and creates each on approval', function (): void {
    $result = runSavedViewTool(CreateSavedViewTool::class, $this->conversationId, ['records' => [
        ['entity_type' => 'opportunity', 'name' => 'Prospecting', 'filters' => [['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => ['Prospecting']]]],
        ['entity_type' => 'company', 'name' => 'Mine', 'filters' => [['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['me']]]],
    ]]);

    $pending = PendingAction::query()->findOrFail($result['pending_action_id']);

    expect($pending->display_data['title'])->toBe('Create Saved Views')
        ->and($pending->display_data['summary'])->toBe('Create 2 saved views')
        ->and($pending->display_data['items'])->toHaveCount(2);

    resolve(PendingActionService::class)->approveItem($pending, $this->user, 0);
    resolve(PendingActionService::class)->approveItem($pending->refresh(), $this->user, 1);

    expect(SavedView::query()->whereBelongsTo($this->user)->orderBy('name')->pluck('entity', 'name')->all())
        ->toEqual(['Mine' => CrmEntity::Company, 'Prospecting' => CrmEntity::Opportunity]);
});

it('refuses a rule the filter bar cannot hold and names what it accepts', function (array $record, string $reason): void {
    $result = runSavedViewTool(CreateSavedViewTool::class, $this->conversationId, ['records' => [['entity_type' => 'opportunity', 'name' => 'Broken', ...$record]]]);

    expect($result['error'])->toContain($reason)
        ->and(PendingAction::query()->count())->toBe(0);
})->with([
    'unknown field' => [['filters' => [['field' => 'region', 'condition' => 'is_any_of', 'value' => ['EU']]]], '"region" is not a field'],
    'wrong condition' => [['filters' => [['field' => 'custom_attributes.stage', 'condition' => 'contains', 'value' => 'Pro']]], 'is_any_of'],
    'unknown option' => [['filters' => [['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => ['Won big']]]], 'Prospecting'],
    'company board' => [['entity_type' => 'company', 'type' => 'board'], 'Only opportunities and tasks have a board'],
]);

it('refuses a name the user already gives a view of that record type', function (): void {
    SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'name' => 'Pipeline']);

    $result = runSavedViewTool(CreateSavedViewTool::class, $this->conversationId, ['records' => [['entity_type' => 'opportunity', 'name' => 'pipeline']]]);

    expect($result['error'])->toContain('already has a opportunity view named "pipeline"');
});

it('lists only the user\'s own views with their rules read as the filter bar shows them', function (): void {
    $prospecting = stageOptionId($this->user, 'Prospecting');
    $mine = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Opportunity,
        'name' => 'Early',
        'state' => new TableStateData(filters: ['conditions' => ['match' => 'all', 'rules' => [['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => [$prospecting]]]]]),
    ]);
    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    SavedView::factory()->for($teammate)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'name' => 'Theirs']);

    $result = runSavedViewTool(ListSavedViewsTool::class, $this->conversationId, ['entity_type' => 'opportunity']);

    expect(array_column($result['saved_views'], 'name'))->toBe(['Early'])
        ->and($result['saved_views'][0]['filters_read_as'])->toBe(['Stage is any of Prospecting'])
        ->and($result['saved_views'][0]['url'])->toBe("/r/table_view/{$mine->getKey()}")
        ->and(array_column($result['fields'], 'field'))->toContain('custom_attributes.stage');
});

it('replaces every rule and the name on approval, keeping the rest of the view state', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create([
        'entity' => CrmEntity::Opportunity,
        'name' => 'Early',
        'state' => new TableStateData(sort: 'name', filters: ['conditions' => ['match' => 'all', 'rules' => [['field' => 'creator', 'condition' => 'is_any_of', 'value' => ['@me']]]], 'trashed' => ['value' => null]]),
    ]);

    $result = runSavedViewTool(UpdateSavedViewTool::class, $this->conversationId, ['records' => [[
        'id' => $view->getKey(),
        'name' => 'Qualifying',
        'filters' => [['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => ['Qualification']]],
    ]]]);

    $filtersRow = collect($result['display']['fields'])->firstWhere('label', 'Filters');

    expect($filtersRow['old'])->toContain('is any of')->toContain($this->user->name)
        ->and($filtersRow['new'])->toBe('Stage is any of Qualification');

    resolve(PendingActionService::class)->approve(PendingAction::query()->findOrFail($result['pending_action_id']), $this->user);
    $view->refresh();

    expect($view->name)->toBe('Qualifying')
        ->and($view->tableState()->sort)->toBe('name')
        ->and($view->state->filters['conditions']['rules'])->toEqual([['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => [stageOptionId($this->user, 'Qualification')]]]);
});

it('cannot reach a teammate\'s view to update or open it', function (): void {
    $teammate = User::factory()->create();
    $this->workspace->users()->attach($teammate, ['role' => 'member']);
    $theirs = SavedView::factory()->for($teammate)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'name' => 'Theirs']);
    $mine = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'name' => 'Mine']);

    $result = runSavedViewTool(UpdateSavedViewTool::class, $this->conversationId, ['records' => [['id' => $theirs->getKey(), 'name' => 'Stolen']]]);

    expect($result['error'])->toContain('No saved view of yours');

    $this->get("/r/table_view/{$theirs->getKey()}")->assertNotFound();
    $this->get("/r/board_view/{$mine->getKey()}")->assertNotFound();
    $this->get("/r/table_view/{$mine->getKey()}")->assertRedirectContains("view={$mine->getKey()}");
});
