<?php

declare(strict_types=1);

use App\Data\BoardStateData;
use App\Domain\Boards\Actions\AddBoardColumn;
use App\Domain\Boards\Actions\ChangeBoardColumn;
use App\Domain\Boards\Actions\CreateCard;
use App\Domain\Boards\Actions\DeleteBoardColumn;
use App\Domain\Boards\Actions\MoveCard;
use App\Domain\Boards\Actions\PositionCard;
use App\Domain\Boards\Queries\BoardCardsQuery;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Domain\Records\Queries\RecordViewsQuery;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\TaskResource;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Boards\Presenters\BoardCards;
use App\Web\Boards\Presenters\BoardProps;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(OpenedBoardQuery::class, BoardCardsQuery::class, RecordViewsQuery::class, MoveCard::class, PositionCard::class, CreateCard::class, AddBoardColumn::class, ChangeBoardColumn::class, DeleteBoardColumn::class, BoardProps::class, BoardCards::class);

const NO_FILTERS = ['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => null, 'widths' => [], 'labels' => [], 'pinned' => []];

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = OpportunityResource::getUrl(tenant: $this->workspace);
    $this->tasksUrl = TaskResource::getUrl(tenant: $this->workspace);
    $this->stage = WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'stage')->load('options');
    $this->status = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'status')->load('options');
    $this->stageId = fn (string $name): string => (string) $this->stage->options->firstWhere('name', $name)->getKey();
    $this->foreign = fn (): Workspace => User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->deal = fn (string $name, ?string $stage, string $position, array $attributes = []): Opportunity => Opportunity::factory()->for($this->workspace)->create([
        'name' => $name,
        'order_column' => $position,
        'custom_attributes' => $stage === null ? [] : ['stage' => ($this->stageId)($stage)],
        ...$attributes,
    ]);
    $this->board = fn (string $url): array => $this->get($url)->assertOk()->inertiaProps();
    $this->visit = fn (string $url): array => $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->get("{$this->url}/board")->inertiaPage()['version']])->assertOk()->json();
    $this->names = fn (string $url, string $stage): array => collect(data_get($cards = ($this->board)($url)['cards'], 'lanes.0.cards.'.($this->stageId)($stage), []))
        ->map(fn (string $id): string => $cards['cards'][$id]['title'])->all();
    $this->change = fn (string $path, array $data = [], string $method = 'put'): TestResponse => $this->{$method}("{$this->url}/board{$path}", ['state' => NO_FILTERS, ...$data]);
});

it('draws a column for every stage with only the cards of the workspace, in their order', function (): void {
    $foreign = ($this->foreign)();
    Opportunity::factory()->for($foreign)->create(['name' => 'Foreign deal']);
    ($this->deal)('Second', 'Qualification', '20');
    ($this->deal)('First', 'Qualification', '10');
    ($this->deal)('Won', 'Closed Won', '10');
    ($this->deal)('No stage', null, '10');

    $props = ($this->board)("{$this->url}/board");

    expect(collect($props['board']['columns'])->where('shown', true)->pluck('name')->all())->toBe($this->stage->options->pluck('name')->all())
        ->and($props['board']['columns'][0])->toMatchArray(['id' => BoardStateData::NO_VALUE_COLUMN, 'shown' => false])
        ->and(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['First', 'Second'])
        ->and(collect($props['cards']['cards'])->pluck('title')->sort()->values()->all())->toBe(['First', 'Second', 'Won'])
        ->and($props['cards']['counts'])->toEqual([($this->stageId)('Qualification') => 2, ($this->stageId)('Closed Won') => 1]);
});

it('opens the first view for a bare visit and keeps the list open when it is asked for by name', function (): void {
    $this->get($this->url)->assertRedirect("{$this->url}/board");
    $this->get("{$this->url}?view=board")->assertRedirect("{$this->url}/board");
    $this->get($this->tasksUrl)->assertOk();
    $this->get("{$this->tasksUrl}?view=all")->assertRedirect($this->tasksUrl);
    $this->get("{$this->url}?view=all")->assertOk();
    $this->put("{$this->url}/table", ['state' => [...NO_FILTERS, 'perPage' => 25]])->assertRedirect("{$this->url}?view=all");

    $view = SavedView::factory()->for($this->workspace)->for($this->user)->create(['entity' => CrmEntity::Task, 'type' => SavedViewType::Board, 'state' => new BoardStateData]);
    $this->put("{$this->tasksUrl}/views/order", ['order' => [$view->id, 'list', 'board']])->assertRedirect();
    $this->get($this->tasksUrl)->assertRedirect("{$this->tasksUrl}/board?view={$view->id}");
});

it('answers a visit inside the app with the board itself, under the address of the board', function (): void {
    $path = fn (string $url): string => (string) parse_url($url, PHP_URL_PATH);
    $view = SavedView::factory()->for($this->workspace)->for($this->user)->create(['entity' => CrmEntity::Task, 'type' => SavedViewType::Board, 'state' => new BoardStateData]);
    $this->put("{$this->tasksUrl}/views/order", ['order' => [$view->id, 'list', 'board']]);

    expect(($this->visit)($this->url))->toMatchArray(['component' => 'Boards/Index', 'url' => "{$path($this->url)}/board"])
        ->and($tasks = ($this->visit)($this->tasksUrl))->toMatchArray(['component' => 'Boards/Index', 'url' => "{$path($this->tasksUrl)}/board?view={$view->id}"])
        ->and($tasks['props']['views']['active'])->toBe($view->id)
        ->and(($this->visit)("{$this->tasksUrl}?view=all")['url'])->toBe("{$path($this->tasksUrl)}?view=all");
});

it('keeps the board of a workspace closed to members of another', function (): void {
    $stranger = ($this->foreign)()->owner;
    ($this->deal)('Figma', 'Qualification', '10');

    $this->actingAs($stranger)->get("{$this->url}/board")->assertNotFound();
    $this->put("{$this->url}/board/cards/x", ['state' => NO_FILTERS, 'column' => ($this->stageId)('Needs Analysis')])->assertNotFound();
});

it('drops a card between two others, in another stage and at the top', function (): void {
    $first = ($this->deal)('First', 'Qualification', '10');
    ($this->deal)('Second', 'Qualification', '20');
    $moved = ($this->deal)('Moved', 'Needs Analysis', '5');
    $drop = fn (array $to): TestResponse => ($this->change)("/cards/{$moved->id}", $to)->assertRedirect("{$this->url}/board")->assertSessionHasNoErrors();

    $drop(['column' => ($this->stageId)('Qualification'), 'after' => $first->id]);
    expect(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['First', 'Moved', 'Second']);

    $drop(['column' => ($this->stageId)('Qualification')]);
    expect(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['Moved', 'First', 'Second']);

    $drop(['column' => ($this->stageId)('Qualification'), 'atBottom' => true]);
    expect(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['First', 'Second', 'Moved']);
});

it('finds room between two cards that stand on the same position', function (): void {
    $first = ($this->deal)('First', 'Qualification', '10');
    $rest = collect(['Second', 'Third'])->map(fn (string $name): Opportunity => ($this->deal)($name, 'Qualification', '10'));
    $order = collect([$first, ...$rest])->sortBy('id')->values();
    $moved = ($this->deal)('Moved', 'Needs Analysis', '5');

    ($this->change)("/cards/{$moved->id}", ['column' => ($this->stageId)('Qualification'), 'after' => $order[1]->id])->assertSessionHasNoErrors();

    expect(($this->names)("{$this->url}/board", 'Qualification'))->toBe([$order[0]->name, $order[1]->name, 'Moved', $order[2]->name])
        ->and(DB::table('opportunities')->whereIn('id', $order->pluck('id'))->distinct()->count('order_column'))->toBe(3);
});

it('refuses a card or a column the board does not show', function (): void {
    $foreign = Opportunity::factory()->for(($this->foreign)())->create();
    $card = ($this->deal)('Figma', 'Qualification', '10');

    ($this->change)("/cards/{$foreign->id}", ['column' => ($this->stageId)('Needs Analysis')])->assertSessionHasErrors('card');
    ($this->change)("/cards/{$card->id}", ['column' => (string) $this->status->options->first()->getKey()])->assertSessionHasErrors('card');
    ($this->change)("/cards/{$card->id}", ['column' => BoardStateData::NO_VALUE_COLUMN])->assertSessionHasErrors('card');

    expect(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['Figma']);
});

it('refuses every change of a viewer but the ones to the viewer\'s own board', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $card = ($this->deal)('Figma', 'Qualification', '10');
    $this->actingAs($viewer);

    ($this->change)("/cards/{$card->id}", ['column' => ($this->stageId)('Needs Analysis')])->assertSessionHasErrors('card');
    ($this->change)('/columns', ['name' => 'Legal'], 'post')->assertForbidden();
    ($this->change)('/columns/'.($this->stageId)('Needs Analysis'), ['name' => 'Offer'])->assertForbidden();
    ($this->change)('/columns/'.($this->stageId)('Needs Analysis'), [], 'delete')->assertForbidden();
    ($this->change)('/settings', ['showLabels' => true])->assertRedirect();

    $board = ($this->board)("{$this->url}/board")['board'];
    expect($board['showLabels'])->toBeTrue()
        ->and($board['canEditColumns'])->toBeFalse()
        ->and(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['Figma'])
        ->and($this->actingAs($this->user) && ($this->board)("{$this->url}/board")['board']['showLabels'])->toBeFalse();
});

it('keeps a sorted column in its order and puts a card from another column on top of the hand-made order', function (): void {
    ($this->deal)('Anna', 'Qualification', '20');
    $zoe = ($this->deal)('Zoe', 'Qualification', '10');
    $mia = ($this->deal)('Mia', 'Needs Analysis', '10');
    $sorted = ['state' => [...NO_FILTERS, 'sort' => 'name:asc']];

    ($this->change)("/cards/{$zoe->id}", [...$sorted, 'column' => ($this->stageId)('Qualification')])->assertSessionHasErrors('card');
    ($this->change)("/cards/{$mia->id}", [...$sorted, 'column' => ($this->stageId)('Qualification'), 'atBottom' => true])->assertSessionHasNoErrors();

    ($this->change)('', $sorted)->assertRedirect("{$this->url}/board?sort=name%3Aasc");
    expect(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['Anna', 'Mia', 'Zoe']);

    ($this->change)('');
    expect(($this->names)("{$this->url}/board", 'Qualification'))->toBe(['Mia', 'Zoe', 'Anna']);
});

it('moves an opportunity to the lane of another company', function (): void {
    $figma = Company::factory()->for($this->workspace)->create(['name' => 'Figma']);
    $notion = Company::factory()->for($this->workspace)->create(['name' => 'Notion']);
    $deal = ($this->deal)('Renewal', 'Qualification', '10', ['company_id' => $figma->id]);
    ($this->deal)('Trial', 'Qualification', '20', ['company_id' => null]);
    ($this->deal)('Upgrade', 'Needs Analysis', '10', ['company_id' => $notion->id]);
    $lanes = ['state' => [...NO_FILTERS, 'grouping' => 'company']];

    $shown = ($this->board)("{$this->url}/board?groupBy=company")['cards'];
    expect(array_column($shown['lanes'], 'name'))->toBe(['Figma', 'Notion', ''])
        ->and($shown['laneTotal'])->toBe(3);

    ($this->change)("/cards/{$deal->id}", [...$lanes, 'column' => ($this->stageId)('Needs Analysis'), 'fromLane' => $notion->id, 'toLane' => 'none'])->assertSessionHasErrors('card');
    expect($deal->refresh()->company_id)->toBe($figma->id);

    ($this->change)("/cards/{$deal->id}", [...$lanes, 'column' => ($this->stageId)('Needs Analysis'), 'fromLane' => $figma->id, 'toLane' => $notion->id])->assertSessionHasNoErrors();
    expect($deal->refresh()->company_id)->toBe($notion->id);

    ($this->change)("/cards/{$deal->id}", [...$lanes, 'column' => ($this->stageId)('Needs Analysis'), 'fromLane' => $notion->id, 'toLane' => 'none'])->assertSessionHasNoErrors();
    expect($deal->refresh()->company_id)->toBeNull();
});

it('shows a task in the lane of each assignee and hands over only the dragged one', function (): void {
    $members = collect(['Ben', 'Cleo', 'Dina'])->map(function (string $name): User {
        $member = User::factory()->create(['name' => $name]);
        $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

        return $member;
    });
    [$ben, $cleo, $dina] = $members->all();
    $todo = (string) $this->status->options->first()->getKey();
    $task = Task::factory()->for($this->workspace)->create(['title' => 'Send contract', 'custom_attributes' => ['status' => $todo]]);
    $task->assignees()->sync([$ben->id, $cleo->id]);

    $cards = ($this->board)("{$this->tasksUrl}/board?groupBy=assignee")['cards'];
    expect(array_column($cards['lanes'], 'name'))->toBe(['Ben', 'Cleo'])
        ->and($cards['lanes'][0]['cards'][$todo])->toBe([$task->id])
        ->and($cards['lanes'][1]['cards'][$todo])->toBe([$task->id])
        ->and($cards['cards'])->toHaveCount(1)
        ->and($cards['counts'][$todo])->toBe(1);

    $this->put("{$this->tasksUrl}/board/cards/{$task->id}", ['state' => [...NO_FILTERS, 'grouping' => 'assignee'], 'column' => $todo, 'fromLane' => $ben->id, 'toLane' => $dina->id])->assertSessionHasNoErrors();
    expect($task->assignees()->pluck('name')->sort()->values()->all())->toBe(['Cleo', 'Dina']);
});

it('creates a card on top of the column whose plus was pressed, and at the bottom of its own from the header', function (): void {
    ($this->deal)('Old', 'Needs Analysis', '10');
    $create = fn (string $name, array $data): TestResponse => $this->postJson("{$this->url}/board/cards", ['name' => $name, ...$data]);

    $create('From plus', ['column' => ($this->stageId)('Needs Analysis'), 'custom_attributes' => []])->assertCreated()->assertJsonStructure(['id']);
    $create('From header', ['custom_attributes' => ['stage' => ($this->stageId)('Needs Analysis')]])->assertCreated();
    $create('Nowhere', ['column' => 'unknown', 'custom_attributes' => []])->assertUnprocessable();

    expect(($this->names)("{$this->url}/board", 'Needs Analysis'))->toBe(['From plus', 'Old', 'From header'])
        ->and(Opportunity::query()->withoutGlobalScopes()->where('name', 'Nowhere')->exists())->toBeFalse();
});

it('adds, renames, colors and deletes a stage from its column', function (): void {
    $names = fn (): array => CustomAttributeOption::query()->withoutGlobalScopes()->where('custom_attribute_id', $this->stage->getKey())->orderBy('sort_order')->pluck('name')->all();
    $card = ($this->deal)('Figma', 'Needs Analysis', '10');
    $proposal = ($this->stageId)('Needs Analysis');

    ($this->change)('/columns', ['name' => ' Legal review ', 'color' => null], 'post')->assertSessionHasNoErrors();
    expect($names())->toBe([...$this->stage->options->pluck('name')->all(), 'Legal review']);

    ($this->change)('/columns', ['name' => 'legal REVIEW'], 'post')->assertSessionHasErrors(['column' => 'A stage named "legal REVIEW" already exists.']);
    ($this->change)("/columns/{$proposal}", ['name' => 'Offer', 'was' => 'Someone changed me'])->assertSessionHasErrors('column');
    ($this->change)("/columns/{$proposal}", ['name' => 'Offer', 'was' => 'Needs Analysis'])->assertSessionHasNoErrors();
    ($this->change)("/columns/{$proposal}", ['celebrate' => true])->assertSessionHasNoErrors();
    ($this->change)("/columns/{$proposal}", ['color' => 'not a color'])->assertSessionHasErrors('color');

    $column = collect(($this->board)("{$this->url}/board")['board']['columns'])->firstWhere('id', $proposal);
    expect($column)->toMatchArray(['name' => 'Offer', 'celebrates' => true, 'canDelete' => true]);

    expect(($this->change)("/columns/{$proposal}/question", [], 'post')->assertOk()->json('question'))->toStartWith('1 opportunity will have no stage.');
    ($this->change)("/columns/{$proposal}", [], 'delete')->assertSessionHasNoErrors();
    expect($names())->not->toContain('Offer')
        ->and($card->refresh()->trashed())->toBeFalse();
});

it('hides, collapses and reorders the columns of one member', function (): void {
    [$first, $second] = $this->stage->options->take(2)->map(fn (CustomAttributeOption $option): string => (string) $option->getKey())->all();
    $columns = fn (): array => collect(($this->board)("{$this->url}/board")['board']['columns'])->keyBy('id')->all();

    ($this->change)("/columns/{$first}/shown", ['shown' => false])->assertRedirect();
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true])->assertRedirect();
    ($this->change)("/columns/{$second}/collapsed", ['collapsed' => true])->assertRedirect();
    expect($columns()[$first]['shown'])->toBeFalse()
        ->and($columns()[BoardStateData::NO_VALUE_COLUMN]['shown'])->toBeTrue()
        ->and($columns()[$second]['collapsed'])->toBeTrue();

    ($this->change)('/collapsed', ['collapsed' => true])->assertRedirect();
    expect(array_unique(array_column($columns(), 'collapsed')))->toBe([true]);

    ($this->change)('/collapsed', ['collapsed' => false])->assertRedirect();
    expect(array_unique(array_column($columns(), 'collapsed')))->toBe([false]);

    ($this->change)('/columns/order', ['order' => [$second, $first, BoardStateData::NO_VALUE_COLUMN]])->assertRedirect();
    expect(array_slice(array_keys($columns()), 0, 3))->toBe([BoardStateData::NO_VALUE_COLUMN, $second, $first]);
});

it('counts the cards without a stage once their column is shown', function (): void {
    ($this->deal)('No stage', null, '10');
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);

    $cards = ($this->board)("{$this->url}/board")['cards'];

    expect($cards['counts'])->toBe([BoardStateData::NO_VALUE_COLUMN => 1])
        ->and($cards['lanes'][0]['cards'][BoardStateData::NO_VALUE_COLUMN])->toHaveCount(1);
});

it('sets what the cards say and restores what they say by default', function (): void {
    $keys = fn (): array => array_column(($this->board)("{$this->url}/board")['board']['attributes'], 'key');
    $default = $keys();

    ($this->change)('/attributes', ['attributes' => ['creator', 'company', 'custom_attributes.stage', 'unknown']])->assertRedirect();
    expect($keys())->toBe(['creator', 'company']);

    ($this->change)('/attributes', ['attributes' => null])->assertRedirect();
    expect($keys())->toBe($default)->and($default)->toBe(['company', 'custom_attributes.amount', 'custom_attributes.close_date']);
});

it('makes the columns from another attribute and shows the stage on the cards instead', function (): void {
    $region = opportunitySelectField($this, 'Region', ['Europe', 'Asia']);
    ($this->deal)('Figma', 'Needs Analysis', '10', ['custom_attributes' => ['stage' => ($this->stageId)('Needs Analysis'), $region->code => (string) $region->options->firstWhere('name', 'Asia')->getKey()]]);

    ($this->change)('/field', ['field' => 'unknown'])->assertForbidden();
    ($this->change)('/field', ['field' => $region->code])->assertRedirect();

    $props = ($this->board)("{$this->url}/board");
    expect($props['board'])->toMatchArray(['field' => $region->code, 'noun' => 'option'])
        ->and(collect($props['board']['columns'])->where('isNoValue', false)->pluck('name')->all())->toBe(['Europe', 'Asia'])
        ->and(array_column($props['board']['attributes'], 'key'))->toContain('custom_attributes.stage')
        ->and(collect($props['cards']['cards'])->sole()['cells']['custom_attributes.stage']['badges'][0]['label'])->toBe('Needs Analysis');
});

it('opens a board with the filters of the address and remembers them only once the member changes something', function (): void {
    ($this->deal)('Figma', 'Needs Analysis', '10');
    ($this->deal)('Notion', 'Needs Analysis', '20');
    $rules = [['field' => 'name', 'condition' => 'contains', 'value' => 'Figma']];
    $filtered = "{$this->url}/board?".http_build_query(['filters' => ['conditions' => ['match' => 'all', 'rules' => $rules]]]);

    expect(($this->names)($filtered, 'Needs Analysis'))->toBe(['Figma'])
        ->and(($this->names)("{$this->url}/board", 'Needs Analysis'))->toBe(['Figma', 'Notion']);

    ($this->change)('', ['state' => [...NO_FILTERS, 'rules' => $rules]])->assertRedirect();
    expect(($this->names)("{$this->url}/board", 'Needs Analysis'))->toBe(['Figma']);
});

it('saves a board as a view of its own that keeps its changes to itself', function (): void {
    $created = ($this->change)('/views', ['name' => 'By company', 'type' => 'board', 'state' => [...NO_FILTERS, 'grouping' => 'company']], 'post');
    $view = SavedView::query()->withoutGlobalScopes()->sole();
    $created->assertRedirect("{$this->url}/board?view={$view->id}");
    ($this->change)('/views', ['name' => 'by COMPANY', 'type' => 'board'], 'post')->assertSessionHasErrors('name');

    ($this->change)('/settings', ['view' => $view->id, 'state' => [...NO_FILTERS, 'grouping' => 'company'], 'cardSize' => 'compact'])->assertRedirect("{$this->url}/board?view={$view->id}");

    $saved = ($this->board)("{$this->url}/board?view={$view->id}");
    expect($saved['board'])->toMatchArray(['grouping' => 'company', 'cardSize' => 'compact'])
        ->and($saved['views']['active'])->toBe($view->id)
        ->and(($this->board)("{$this->url}/board")['board'])->toMatchArray(['grouping' => null, 'cardSize' => 'full']);
});

it('carries only the filters between a list and a board', function (): void {
    $rules = [['field' => 'name', 'condition' => 'contains', 'value' => 'Figma']];
    $state = [...NO_FILTERS, 'rules' => $rules, 'sort' => 'name:asc'];

    ($this->change)('/views', ['name' => 'Figma list', 'type' => 'table', 'state' => $state], 'post');
    $table = SavedView::query()->withoutGlobalScopes()->where('name', 'Figma list')->sole();
    expect($table->tableState()->sort)->toBeNull()
        ->and($table->tableState()->filters['conditions']['rules'][0]['value'])->toBe('Figma');

    $this->post("{$this->url}/views", ['name' => 'Figma board', 'type' => 'board', 'state' => $state])
        ->assertRedirect("{$this->url}/board?view=".($board = SavedView::query()->withoutGlobalScopes()->where('name', 'Figma board')->sole())->id);
    expect($board->boardState()->sort)->toBeNull()
        ->and($board->boardState()->filters['conditions']['rules'][0]['value'])->toBe('Figma');

    $this->get("{$this->url}?view={$board->id}")->assertRedirect("{$this->url}/board?view={$board->id}");
    $this->get("{$this->url}/board?view={$table->id}")->assertRedirect("{$this->url}?view={$table->id}");
});

it('stays on the board after a view is renamed, copied, ordered or deleted there', function (): void {
    $view = SavedView::factory()->for($this->workspace)->for($this->user)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'name' => 'Mine', 'state' => new BoardStateData]);
    $here = ['layout' => 'board', 'view' => $view->id];
    $address = "{$this->url}/board?view={$view->id}";

    $this->put("{$this->url}/views/{$view->id}", [...$here, 'name' => 'Ours'])->assertRedirect($address);
    $this->post("{$this->url}/views/{$view->id}/copy", $here)->assertRedirect($address);
    $this->put("{$this->url}/views/order", [...$here, 'order' => [$view->id, 'board', 'list']])->assertRedirect($address);
    expect(array_column(($this->board)($address)['views']['entries'], 'label'))->toBe(['Ours', 'Pipeline', 'All opportunities', 'Ours copy']);

    $this->delete("{$this->url}/views/{$view->id}", [...$here, 'state' => NO_FILTERS])->assertRedirect("{$this->url}/board");
    $this->get($address)->assertRedirect("{$this->url}/board");
});

it('leaves the board view of another member alone', function (): void {
    $other = User::factory()->create();
    $this->workspace->users()->attach($other, ['role' => WorkspaceRole::Member->value]);
    $view = SavedView::factory()->for($this->workspace)->for($other)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData]);

    ($this->change)('/settings', ['view' => $view->id, 'showLabels' => true])->assertRedirect("{$this->url}/board");

    expect($view->refresh()->boardState()->showLabels)->toBeFalse()
        ->and(($this->board)("{$this->url}/board")['board']['showLabels'])->toBeFalse();
});

it('reads twenty cards of a column until more are asked for', function (): void {
    Opportunity::factory()->for($this->workspace)->count(23)->sequence(fn ($sequence): array => ['order_column' => (string) $sequence->index])
        ->create(['custom_attributes' => ['stage' => ($this->stageId)('Needs Analysis')]]);

    expect(($this->names)("{$this->url}/board", 'Needs Analysis'))->toHaveCount(20)
        ->and(($this->board)("{$this->url}/board")['cards']['counts'][($this->stageId)('Needs Analysis')])->toBe(23);

    $this->withHeader('X-Board-Reach', (string) json_encode(['cards' => ['|'.($this->stageId)('Needs Analysis') => 40]]));

    expect(($this->names)("{$this->url}/board", 'Needs Analysis'))->toHaveCount(23);
});

it('adds up the amounts of a stage and marks a close date that has passed', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $values = fn (string $stage, int $amount, string $date): array => ['custom_attributes' => ['stage' => ($this->stageId)($stage), 'amount' => $amount, 'close_date' => $date]];
    ($this->deal)('Late', 'Needs Analysis', '10', $values('Needs Analysis', 1000, '2026-11-12'));
    ($this->deal)('Today', 'Needs Analysis', '20', $values('Needs Analysis', 250, '2026-11-13'));
    ($this->deal)('Won late', 'Closed Won', '10', $values('Closed Won', 70, '2026-11-01'));

    $cards = ($this->board)("{$this->url}/board")['cards'];
    $dates = collect($cards['cards'])->mapWithKeys(fn (array $card): array => [$card['title'] => $card['cells']['custom_attributes.close_date']]);

    expect($cards['sums'][($this->stageId)('Needs Analysis')])->toBe('$1,250')
        ->and($dates['Late'])->toBe(['late' => true, 'text' => 'Overdue Nov 12'])
        ->and($dates['Today'])->toBe(['late' => false, 'text' => 'Closes Today'])
        ->and($dates['Won late'])->toBe(['late' => false, 'text' => 'Nov 1']);
});

it('answers not found for the board of a record type that has none', function (): void {
    $this->postJson(str_replace('/opportunities', '/companies', $this->url).'/board/cards', ['name' => 'Figma'])->assertNotFound();
});

it('sends the member back to the list when the workspace has no attribute to make columns from', function (): void {
    CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'opportunity')->update(['active' => false]);

    $this->get($this->url)->assertOk();
    $this->get("{$this->url}/board")->assertNotFound();
});
