<?php

declare(strict_types=1);

use App\Actions\Views\ReorderBoardStages;
use App\Actions\Views\SaveBoardState;
use App\Data\BoardStateData;
use App\Domain\Boards\Actions\MoveCard;
use App\Domain\Boards\Queries\BoardCardsQuery;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Enums\BoardCardSize;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\Task;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Web\Boards\Controllers\BoardController;
use App\Web\Boards\Controllers\BoardPageController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(BoardPageController::class, BoardController::class, OpenedBoardQuery::class, BoardCardsQuery::class, MoveCard::class, SaveBoardState::class, ReorderBoardStages::class);

dataset('boards', [
    'opportunities' => ['opportunities'],
    'tasks' => ['tasks'],
]);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->state = ['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => null, 'widths' => [], 'labels' => [], 'pinned' => []];
    $this->spec = fn (string $records): array => $records === 'opportunities'
        ? ['url' => route('app.opportunities.index', $this->workspace), 'model' => Opportunity::class, 'entity' => CrmEntity::Opportunity, 'title' => 'name', 'field' => 'stage', 'first' => 'Prospecting', 'second' => 'Qualification', 'value' => 'amount', 'grouping' => 'company']
        : ['url' => route('app.tasks.index', $this->workspace), 'model' => Task::class, 'entity' => CrmEntity::Task, 'title' => 'title', 'field' => 'status', 'first' => 'To do', 'second' => 'In progress', 'value' => 'due_date', 'grouping' => 'assignee'];
    $this->option = function (string $records, string $name): string {
        $spec = ($this->spec)($records);

        return (string) WorkspaceCustomAttribute::byCode($this->workspace->id, $spec['entity']->value, $spec['field'])->load('options')->options->firstWhere('name', $name)->getKey();
    };
    $this->ids = fn (string $records): array => stageIds(WorkspaceCustomAttribute::byCode($this->workspace->id, ($this->spec)($records)['entity']->value, ($this->spec)($records)['field']));
    $this->card = function (string $records, string $title, ?string $column = null, array $attributes = []): Model {
        $spec = ($this->spec)($records);

        return $spec['model']::factory()->recycle([$this->user, $this->workspace])->create([
            $spec['title'] => $title,
            'custom_attributes' => [$spec['field'] => ($this->option)($records, $column ?? $spec['first'])],
            ...$attributes,
        ]);
    };
    $this->sortable = function (string $records, ?Model $lane = null, array $rows = [['Bravo', '2026-01-01', 300, 1000], ['Charlie', '2026-01-03', 100, 2000], ['Alpha', '2026-01-02', 200, 3000]]): void {
        $spec = ($this->spec)($records);
        foreach ($rows as [$title, $created, $value, $position]) {
            $card = ($this->card)($records, $title, null, ['order_column' => $position, 'created_at' => Date::parse($created)]);
            $card->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, $spec['entity']->value, $spec['value']), $spec['value'] === 'amount' ? $value : Date::parse('2026-03-01')->addDays($value / 100));
            match (true) {
                $lane instanceof Company => $card->update(['company_id' => $lane->id]),
                $lane instanceof User => $card->assignees()->attach($lane),
                default => null,
            };
        }
    };
    $this->props = fn (string $records, string $query = ''): array => $this->get(($this->spec)($records)['url']."/board{$query}")->assertOk()->inertiaProps();
    $this->titles = function (string $records, string $query = '', ?string $column = null, int $lane = 0): array {
        $cards = ($this->props)($records, $query)['cards'];

        return array_map(fn (string $id): string => $cards['cards'][$id]['title'], $cards['lanes'][$lane]['cards'][$column ?? ($this->option)($records, ($this->spec)($records)['first'])] ?? []);
    };
    $this->change = fn (string $records, string $path, array $data = [], string $method = 'put'): TestResponse => $this->{$method}(($this->spec)($records)['url']."/board{$path}", ['state' => $this->state, ...$data]);
    $this->stored = fn (): BoardStateData => TablePreference::query()->sole()->board_state;
    $this->remember = fn (string $records, BoardStateData $state, ?User $user = null): TablePreference => rememberedBoard($this, ($this->spec)($records)['entity'], $state, $user);
    $this->filters = fn (array $rule): array => ['conditions' => ['match' => 'all', 'rules' => [$rule]], 'trashed' => ['value' => null]];
    $this->query = fn (array $rule): string => '?'.http_build_query(['filters' => ['conditions' => ['match' => 'all', 'rules' => [$rule]]]]);
    $this->writes = function (Closure $callback): int {
        $writes = 0;
        DB::listen(function (QueryExecuted $query) use (&$writes): void {
            $writes += preg_match('/^(update|insert into) "table_preferences"/', $query->sql);
        });
        $callback();

        return $writes;
    };
    $this->member = function (WorkspaceRole $role = WorkspaceRole::Member): User {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
});

it('narrows the cards with a rule on a field, a relation or a custom attribute', function (string $records, string $field): void {
    $spec = ($this->spec)($records);
    $keep = ($this->card)($records, 'Keep me');
    ($this->card)($records, 'Drop me');
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $mate = ($this->member)();
    if ($records === 'opportunities') {
        $keep->update(['company_id' => $company->id]);
        $keep->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'amount'), 5000);
    } else {
        $keep->assignees()->attach($mate);
        $keep->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'priority'), (string) WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'priority')->load('options')->options->first()->getKey());
    }
    $rule = match ($field) {
        'field' => ['field' => $spec['title'], 'condition' => 'contains', 'value' => 'Keep'],
        'relation' => $records === 'opportunities' ? ['field' => 'company', 'condition' => 'is_any_of', 'value' => [$company->id]] : ['field' => 'assignees', 'condition' => 'is_any_of', 'value' => [$mate->id]],
        'custom attribute' => $records === 'opportunities' ? ['field' => 'custom_attributes.amount', 'condition' => 'greater_than', 'value' => 1000] : ['field' => 'custom_attributes.priority', 'condition' => 'is_not_empty'],
    };

    expect(($this->titles)($records))->toEqualCanonicalizing(['Keep me', 'Drop me'])
        ->and(($this->titles)($records, ($this->query)($rule)))->toBe(['Keep me']);
})->with('boards')->with(['field', 'relation', 'custom attribute']);

it('orders the cards of a column by the sort and goes back to the hand order without one', function (string $records, string $sort, array $expected): void {
    ($this->sortable)($records);
    $sort = str_replace(['title', 'value'], [($this->spec)($records)['title'], 'custom_attributes.'.($this->spec)($records)['value']], $sort);

    expect(($this->titles)($records, "?sort={$sort}"))->toBe($expected)
        ->and(($this->titles)($records))->toBe(['Bravo', 'Charlie', 'Alpha']);
})->with('boards')->with([
    'newest first' => ['created_at:desc', ['Charlie', 'Alpha', 'Bravo']],
    'oldest first' => ['created_at:asc', ['Bravo', 'Alpha', 'Charlie']],
    'title a to z' => ['title:asc', ['Alpha', 'Bravo', 'Charlie']],
    'largest value first' => ['value:desc', ['Bravo', 'Alpha', 'Charlie']],
    'smallest value first' => ['value:asc', ['Charlie', 'Alpha', 'Bravo']],
]);

it('puts a card without a value last when sorting by a custom attribute', function (string $records, string $direction): void {
    ($this->sortable)($records);
    ($this->card)($records, 'Delta', null, ['order_column' => 500]);

    expect(last(($this->titles)($records, '?sort=custom_attributes.'.($this->spec)($records)['value'].":{$direction}")))->toBe('Delta');
})->with('boards')->with(['asc', 'desc']);

it('ignores a sort the board does not offer', function (string $records, string $sort): void {
    ($this->sortable)($records);

    expect(($this->titles)($records, '?sort='.urlencode($sort)))->toBe(['Bravo', 'Charlie', 'Alpha'])
        ->and(($this->props)($records, '?sort='.urlencode($sort))['table']['sort'])->toBeNull();

    ($this->change)($records, '', ['state' => [...$this->state, 'sort' => $sort]])->assertRedirect();
    expect(($this->stored)()->sort)->toBeNull();
})->with('boards')->with(['x;drop', 'order_column:asc', 'title:sideways', ':', 'custom_attributes.gone:asc']);

it('offers to sort by the fields of the shared sort language, under the labels the list gives them', function (string $records): void {
    $spec = ($this->spec)($records);
    $props = ($this->props)($records);
    $sortable = array_column($props['table']['columns'], 'label', 'name');
    $list = collect($this->get($spec['url'].($records === 'opportunities' ? '?view=all' : ''))->assertOk()->inertiaProps('fields'))->pluck('label', 'key');

    expect(array_keys($sortable))->toContain($spec['title'], 'created_at', 'updated_at', 'custom_attributes.'.$spec['value'])
        ->not->toContain('order_column')
        ->and(collect($props['fields'])->pluck('label', 'key')->all())->toEqual($list->all())
        ->and(array_intersect_key($sortable, $list->all()))->toEqual(array_intersect_key($list->all(), $sortable));
})->with('boards');

it('orders the cards of each lane by the sort and keeps the hand order without one', function (string $records, string $sort, array $first, array $second): void {
    $spec = ($this->spec)($records);
    [$one, $two] = $records === 'opportunities'
        ? Company::factory()->count(2)->recycle([$this->user, $this->workspace])->sequence(['name' => 'Acme'], ['name' => 'Beta'])->create()->all()
        : [tap($this->user)->update(['name' => 'Ann']), tap(($this->member)())->update(['name' => 'Ben'])];
    ($this->sortable)($records, $one);
    ($this->sortable)($records, $two, [['Foxtrot', '2026-01-04', 250, 1000], ['Delta', '2026-01-06', 50, 2000], ['Echo', '2026-01-05', 400, 3000]]);
    $sort = str_replace(['title', 'value'], [$spec['title'], 'custom_attributes.'.$spec['value']], $sort);
    $query = "?groupBy={$spec['grouping']}".($sort === '' ? '' : "&sort={$sort}");

    expect(($this->titles)($records, $query, lane: 0))->toBe($first)
        ->and(($this->titles)($records, $query, lane: 1))->toBe($second);
})->with('boards')->with([
    'hand order' => ['', ['Bravo', 'Charlie', 'Alpha'], ['Foxtrot', 'Delta', 'Echo']],
    'newest first' => ['created_at:desc', ['Charlie', 'Alpha', 'Bravo'], ['Delta', 'Echo', 'Foxtrot']],
    'title z to a' => ['title:desc', ['Charlie', 'Bravo', 'Alpha'], ['Foxtrot', 'Echo', 'Delta']],
    'largest value first' => ['value:desc', ['Bravo', 'Alpha', 'Charlie'], ['Echo', 'Foxtrot', 'Delta']],
]);

it('keeps the sort when lanes come and go, and a garbage grouping leaves the sort alone', function (string $records): void {
    ($this->sortable)($records);
    $grouping = ($this->spec)($records)['grouping'];
    ($this->change)($records, '', ['state' => [...$this->state, 'sort' => 'created_at:desc', 'grouping' => $grouping]]);

    expect(($this->stored)())->sort->toBe('created_at:desc')->grouping->toBe($grouping);

    ($this->change)($records, '', ['state' => [...$this->state, 'sort' => 'created_at:desc', 'grouping' => 'stage']]);
    expect(($this->stored)())->sort->toBe('created_at:desc')->grouping->toBeNull()
        ->and(($this->titles)($records))->toBe(['Charlie', 'Alpha', 'Bravo'])
        ->and(($this->props)($records, '?groupBy=stage&sort=created_at:desc')['board']['grouping'])->toBeNull();
})->with('boards');

it('moves a card to another lane while sorted, in the same column or another', function (string $records, bool $sameColumn): void {
    $spec = ($this->spec)($records);
    $from = $records === 'opportunities' ? Company::factory()->recycle([$this->user, $this->workspace])->create() : $this->user;
    $to = $records === 'opportunities' ? Company::factory()->recycle([$this->user, $this->workspace])->create() : ($this->member)();
    ($this->sortable)($records, $from);
    $other = ($this->card)($records, 'Other lane', null, $records === 'opportunities' ? ['company_id' => $to->id] : []);
    if ($other instanceof Task) {
        $other->assignees()->attach($to);
    }
    $card = $spec['model']::query()->where($spec['title'], 'Bravo')->sole();
    $column = ($this->option)($records, $sameColumn ? $spec['first'] : $spec['second']);

    ($this->change)($records, "/cards/{$card->id}", ['state' => [...$this->state, 'sort' => "{$spec['title']}:asc", 'grouping' => $spec['grouping']], 'column' => $column, 'fromLane' => $from->id, 'toLane' => $to->id])->assertSessionHasNoErrors();

    expect($records === 'opportunities' ? $card->fresh()->company_id : $card->assignees()->pluck('users.id')->all())->toBe($records === 'opportunities' ? $to->id : [$to->id]);
})->with('boards')->with(['the same column' => true, 'another column' => false]);

it('refuses a drop inside a sorted column and names the sort', function (string $records): void {
    $spec = ($this->spec)($records);
    ($this->sortable)($records);
    $card = $spec['model']::query()->where($spec['title'], 'Bravo')->sole();
    $after = $spec['model']::query()->where($spec['title'], 'Alpha')->sole();

    ($this->change)($records, "/cards/{$card->id}", ['state' => [...$this->state, 'sort' => 'created_at:desc'], 'column' => ($this->option)($records, $spec['first']), 'after' => $after->id])
        ->assertSessionHasErrors(['card' => __('filament/pages/boards.sorted_no_reorder', ['field' => 'Created at'])]);

    expect((float) $card->fresh()->order_column)->toBe(1000.0);
})->with('boards');

it('puts a card from another column on top of the hand order while sorted, and leaves the others where they were', function (string $records): void {
    $spec = ($this->spec)($records);
    ($this->sortable)($records);
    $mover = ($this->card)($records, 'Mover', $spec['second']);
    $positions = fn (): array => $spec['model']::query()->whereIn($spec['title'], ['Alpha', 'Bravo', 'Charlie'])->orderBy($spec['title'])->pluck('order_column')->map(fn (mixed $value): float => (float) $value)->all();
    $before = $positions();

    ($this->change)($records, "/cards/{$mover->id}", ['state' => [...$this->state, 'sort' => 'created_at:desc'], 'column' => ($this->option)($records, $spec['first'])])->assertSessionHasNoErrors();

    expect((float) $mover->fresh()->order_column)->toBeLessThan(1000.0)
        ->and($positions())->toBe($before)
        ->and(($this->titles)($records))->toBe(['Mover', 'Bravo', 'Charlie', 'Alpha'])
        ->and(($this->titles)($records, '?sort=created_at:desc'))->toBe(['Mover', 'Charlie', 'Alpha', 'Bravo']);
})->with('boards');

it('puts a card created in a sorted column at the top of the hand order', function (string $records): void {
    $spec = ($this->spec)($records);
    ($this->sortable)($records);

    $this->postJson("{$spec['url']}/board/cards", [$spec['title'] => 'Fresh', 'column' => ($this->option)($records, $spec['first']), 'custom_attributes' => [], ...($records === 'tasks' ? ['assignee_ids' => [], 'relations' => []] : []), 'state' => [...$this->state, 'sort' => "{$spec['title']}:desc"]])->assertCreated();

    expect((float) $spec['model']::query()->where($spec['title'], 'Fresh')->sole()->order_column)->toBeLessThan(1000.0);
})->with('boards');

it('counts the cards a filter leaves while sorted', function (string $records, string $sort): void {
    $spec = ($this->spec)($records);
    ($this->sortable)($records);
    $query = ($this->query)(['field' => $spec['title'], 'condition' => 'contains', 'value' => 'Alp']).'&sort='.str_replace('value', 'custom_attributes.'.$spec['value'], $sort);

    $cards = ($this->props)($records, $query)['cards'];

    expect($cards['counts'][($this->option)($records, $spec['first'])])->toBe(1)
        ->and(($this->titles)($records, $query))->toBe(['Alpha']);
})->with('boards')->with(['a field' => 'created_at:desc', 'a custom attribute' => 'value:desc']);

it('never shows deleted records on a board and stores no deleted filter', function (string $records): void {
    ($this->card)($records, 'Live');
    ($this->card)($records, 'Gone')->delete();

    expect(($this->titles)($records, '?'.http_build_query(['filters' => ['trashed' => ['value' => '1']]])))->toBe(['Live'])
        ->and(($this->props)($records, '?'.http_build_query(['filters' => ['trashed' => ['value' => '0']]]))['table']['deleted'])->toBeNull();

    ($this->change)($records, '', ['state' => [...$this->state, 'deleted' => 'only']])->assertRedirect();
    expect(($this->stored)()->filters['trashed']['value'])->toBeNull()
        ->and(($this->titles)($records))->toBe(['Live']);
})->with('boards');

it('opens a board whose address carries a search or garbage filters', function (string $records, string $query): void {
    ($this->card)($records, 'Findable');

    expect(($this->titles)($records, "?{$query}"))->toBe(['Findable']);
})->with('boards')->with([
    'a search' => 'search=zzqx-no-match',
    'trashed scalar' => 'filters[trashed]=x',
    'whole value a string' => 'filters=x',
    'conditions scalar' => 'filters[conditions]=x',
    'creation source nested junk' => 'filters[creation_source][values]=x',
]);

it('drops the removed company filter of an old link and turns an old assignees link into a rule', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    ($this->card)('opportunities', 'Unrelated');
    $mate = ($this->member)();
    ($this->card)('tasks', 'Keep me')->assignees()->attach($mate);
    ($this->card)('tasks', 'Drop me');

    $opportunities = '?'.http_build_query(['filters' => ['companies' => ['values' => [$company->id]]]]);
    $tasks = '?'.http_build_query(['filters' => ['assignees' => ['values' => [$mate->id]]]]);

    expect(($this->props)('opportunities', $opportunities)['table']['rules'])->toBe([])
        ->and(($this->titles)('opportunities', $opportunities))->toBe(['Unrelated'])
        ->and(array_column(($this->props)('tasks', $tasks)['table']['rules'], 'field'))->toBe(['assignees'])
        ->and(($this->titles)('tasks', $tasks))->toBe(['Keep me']);
});

it('draws a lane only for a company with an opportunity on the board and for a member of the workspace', function (): void {
    $with = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'With']);
    Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Without']);
    ($this->card)('opportunities', 'Renewal', null, ['company_id' => $with->id]);
    $member = tap(($this->member)())->update(['name' => 'Current member']);
    $former = User::factory()->create(['name' => 'Former member']);
    ($this->card)('tasks', 'Shared')->assignees()->attach([$member->id, $former->id]);
    Task::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['title' => 'Foreign task']);

    expect(array_column(($this->props)('opportunities', '?groupBy=company')['cards']['lanes'], 'name'))->toBe(['With'])
        ->and(array_column(($tasks = ($this->props)('tasks', '?groupBy=assignee')['cards'])['lanes'], 'name'))->toBe(['Current member'])
        ->and(collect($tasks['cards'])->pluck('title')->all())->toBe(['Shared']);
});

it('sends the old board addresses to the boards', function (string $records): void {
    $this->get(route("app.moved.{$records}-board", ['workspace' => $this->workspace->slug]))->assertRedirect(route("app.{$records}.board", $this->workspace));
})->with('boards');

it('reads the stored board of the member once and the column attribute once for a visit', function (string $records): void {
    $spec = ($this->spec)($records);
    ($this->remember)($records, new BoardStateData(sort: 'created_at:desc'));
    ($this->card)($records, 'Figma');
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());
    $preferences = 0;
    $columnAttribute = 0;
    DB::listen(function (QueryExecuted $query) use (&$preferences, &$columnAttribute, $spec): void {
        $preferences += preg_match('/^select .* from "table_preferences"/', $query->sql);
        $columnAttribute += (int) (str_contains($query->sql, 'from "custom_attributes"') && in_array($spec['field'], $query->bindings, true));
    });

    ($this->props)($records);

    expect($preferences)->toBe(1)
        ->and($columnAttribute)->toBeLessThanOrEqual(1);
})->with('boards');

it('keeps the stage order of each member and never writes the options', function (string $records): void {
    $spec = ($this->spec)($records);
    $ids = ($this->ids)($records);
    $reversed = array_reverse($ids);
    $sortOrders = CustomAttributeOption::query()->withoutGlobalScopes()->whereIn('id', $ids)->pluck('sort_order', 'id')->all();
    $shown = fn (): array => collect(($this->props)($records)['board']['columns'])->where('shown', true)->pluck('id')->all();

    expect($shown())->toBe($ids);
    ($this->change)($records, '/columns/order', ['order' => [...$reversed, $reversed[0]]])->assertRedirect("{$spec['url']}/board");

    expect($shown())->toBe($reversed)
        ->and(($this->stored)()->stageOrder)->toBe($reversed)
        ->and(CustomAttributeOption::query()->withoutGlobalScopes()->whereIn('id', $ids)->pluck('sort_order', 'id')->all())->toBe($sortOrders)
        ->and($this->actingAs(($this->member)()) && $shown() === $ids)->toBeTrue();
})->with('boards');

it('stores a partial stage order around the stages it leaves out', function (): void {
    $ids = ($this->ids)('opportunities');

    ($this->change)('opportunities', '/columns/order', ['order' => [$ids[2], $ids[0], $ids[2]]]);

    expect(($this->stored)()->stageOrder)->toBe([$ids[2], $ids[1], $ids[0], ...array_slice($ids, 3)]);
});

it('stores none of the ids of another workspace, another attribute or no option in a stage order', function (string $case): void {
    $ids = ($this->ids)('opportunities');
    $order = match ($case) {
        'another workspace' => stageIds(WorkspaceCustomAttribute::byCode(User::factory()->withWorkspace()->create()->currentWorkspace->id, 'opportunity', 'stage')),
        'another attribute' => ($this->ids)('tasks'),
        'unknown id' => ['not-an-option'],
    };

    ($this->change)('opportunities', '/columns/order', ['order' => [$ids[1], ...$order]])->assertRedirect();

    expect(($this->stored)()->stageOrder)->toBe($ids);
})->with(['another workspace', 'another attribute', 'unknown id']);

it('puts a stage added after a reorder at the end and drops one that was deleted', function (): void {
    $reversed = array_reverse(($this->ids)('opportunities'));
    ($this->change)('opportunities', '/columns/order', ['order' => $reversed]);
    $added = CustomAttributeOption::query()->create([
        'custom_attribute_id' => WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'stage')->getKey(),
        'tenant_id' => $this->workspace->getKey(),
        'name' => 'Negotiation round two',
        'sort_order' => 99,
    ]);
    CustomAttributeOption::query()->whereKey($reversed[0])->delete();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    expect(collect(($this->props)('opportunities')['board']['columns'])->where('shown', true)->pluck('id')->all())->toBe([...array_slice($reversed, 1), (string) $added->getKey()]);
});

it('keeps every other board setting and writes once when the stages are reordered', function (bool $inView): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $tierIds = $tier->options->pluck('id')->map(strval(...))->all();
    $state = new BoardStateData(stageOrder: array_reverse($tierIds), filters: ($this->filters)(['field' => 'name', 'condition' => 'contains', 'value' => 'Acme']), grouping: 'company', hiddenColumns: [$tierIds[0]], noValueColumns: ['stage'], cardAttributes: ['company'], showLabels: true, hideEmpty: false, collapsedColumns: [$tierIds[1]], columnsCollapsed: true, cardSize: BoardCardSize::Compact);
    $plain = ($this->remember)('opportunities', $inView ? new BoardStateData(sort: 'name:asc') : $state);
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => $state]);
    $hash = $plain->board_state->hash();
    $reversed = array_reverse(($this->ids)('opportunities'));

    $writes = ($this->writes)(fn () => ($this->change)('opportunities', '/columns/order', ['order' => $reversed, 'view' => $inView ? $view->id : null, 'state' => [...$this->state, 'rules' => $state->filters['conditions']['rules'], 'grouping' => 'company']]));

    $stored = $inView ? $view->refresh()->boardState() : ($this->stored)();
    expect($stored->orderStages(($this->ids)('opportunities')))->toBe($reversed)
        ->and($stored->toArray())->toEqual([...$state->toArray(), 'stage_order' => $stored->stageOrder])
        ->and($stored->orderStages($tierIds))->toBe(array_reverse($tierIds))
        ->and($writes)->toBe($inView ? 0 : 1)
        ->and($inView ? $plain->refresh()->board_state->hash() : $hash)->toBe($hash);
})->with(['on the plain board' => false, 'in a board view' => true]);

it('refuses a stage order while the stage attribute is off and lists the stages in order for an empty stored state', function (): void {
    $preference = ($this->remember)('opportunities', new BoardStateData);
    DB::table('table_preferences')->where('id', $preference->getKey())->update(['board_state' => null]);
    expect(collect(($this->props)('opportunities')['board']['columns'])->where('shown', true)->pluck('id')->all())->toBe(($this->ids)('opportunities'));

    WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'stage')->forceFill(['active' => false])->save();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    ($this->change)('opportunities', '/columns/order', ['order' => ($this->ids)('opportunities')])->assertNotFound();
});

it('remembers the filter, the sort and the lanes of the plain board for the next visit', function (string $records): void {
    $spec = ($this->spec)($records);
    ($this->card)($records, 'Keep me');
    ($this->card)($records, 'Drop me');
    $rule = ['field' => $spec['title'], 'condition' => 'contains', 'value' => 'Keep'];

    ($this->change)($records, '', ['state' => [...$this->state, 'rules' => [$rule], 'sort' => 'created_at:desc', 'grouping' => $spec['grouping']]])->assertRedirect();

    $board = ($this->props)($records);
    expect($board['board']['grouping'])->toBe($spec['grouping'])
        ->and($board['table']['sort'])->toBe('created_at:desc')
        ->and($board['table']['rules'])->toHaveCount(1)
        ->and(collect($board['cards']['cards'])->pluck('title')->all())->toBe(['Keep me'])
        ->and(($this->stored)()->grouping)->toBe($spec['grouping']);

    $this->actingAs(($this->member)());
    expect(($this->props)($records)['board']['grouping'])->toBeNull();
})->with('boards');

it('lets a filter in the address win for that visit and writes nothing on arrival', function (string $records): void {
    $spec = ($this->spec)($records);
    ($this->card)($records, 'Apple');
    ($this->card)($records, 'Banana');
    $preference = ($this->remember)($records, new BoardStateData(filters: ($this->filters)(['field' => $spec['title'], 'condition' => 'contains', 'value' => 'Apple'])));
    $updatedAt = $preference->updated_at;
    $this->travelTo(now()->addHour());

    expect(($this->titles)($records))->toBe(['Apple']);
    $writes = ($this->writes)(fn () => expect(($this->titles)($records, ($this->query)(['field' => $spec['title'], 'condition' => 'contains', 'value' => 'Banana'])))->toBe(['Banana']));

    expect($writes)->toBe(0)
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt)
        ->and($preference->board_state->filters['conditions']['rules'][0]['value'])->toBe('Apple');
})->with('boards');

it('writes nothing for a change that changes nothing', function (string $records): void {
    $grouping = ($this->spec)($records)['grouping'];
    ($this->change)($records, '', ['state' => [...$this->state, 'grouping' => $grouping]]);
    $preference = TablePreference::query()->sole();
    $updatedAt = $preference->updated_at;
    $this->travelTo(now()->addHour());

    $writes = ($this->writes)(fn () => ($this->change)($records, '', ['state' => [...$this->state, 'grouping' => $grouping]])->assertRedirect());

    expect($writes)->toBe(0)
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt);
})->with('boards');

it('opens a board whose remembered filter names a deleted custom attribute or option', function (): void {
    ($this->card)('opportunities', 'Figma');
    ($this->remember)('opportunities', new BoardStateData(filters: [
        'conditions' => ['match' => 'all', 'rules' => [
            ['field' => 'custom_attributes.gone', 'condition' => 'is_not_empty'],
            ['field' => 'custom_attributes.stage', 'condition' => 'is_any_of', 'value' => ['01jgone0000000000000000000']],
        ]],
        'trashed' => ['value' => null],
    ]));

    expect(($this->props)('opportunities')['table']['rules'])->toBe([]);
});

it('drops a grouping the board does not have from the stored state', function (string $records): void {
    ($this->remember)($records, new BoardStateData(grouping: 'stage'));

    expect(($this->props)($records)['board']['grouping'])->toBeNull();
})->with('boards');

it('keeps stored keys the bar does not own when a filter changes', function (): void {
    $order = array_reverse(($this->ids)('opportunities'));
    ($this->remember)('opportunities', new BoardStateData(stageOrder: $order, cardAttributes: ['company']));
    $rule = ['field' => 'name', 'condition' => 'contains', 'value' => 'Acme'];

    $writes = ($this->writes)(fn () => ($this->change)('opportunities', '', ['state' => [...$this->state, 'rules' => [$rule], 'grouping' => 'company']]));

    expect($writes)->toBe(1)
        ->and(($this->stored)())->stageOrder->toBe($order)->cardAttributes->toBe(['company'])->grouping->toBe('company')
        ->and(($this->stored)()->filters['conditions']['rules'])->toEqual([$rule]);
});

it('opens the remembered board when the address state comes to nothing', function (string $records, array $query): void {
    $spec = ($this->spec)($records);
    ($this->card)($records, 'Keep me');
    ($this->card)($records, 'Drop me');
    $preference = ($this->remember)($records, new BoardStateData(filters: ($this->filters)(['field' => $spec['title'], 'condition' => 'contains', 'value' => 'Keep']), grouping: $spec['grouping'], sort: 'created_at:desc'));
    $updatedAt = $preference->updated_at;
    $this->travelTo(now()->addHour());

    $board = ($this->props)($records, '?'.http_build_query($query));

    expect($board['board']['grouping'])->toBe($spec['grouping'])
        ->and($board['table']['sort'])->toBe('created_at:desc')
        ->and($board['table']['rules'])->toHaveCount(1)
        ->and(collect($board['cards']['cards'])->pluck('title')->all())->toBe(['Keep me'])
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt);
})->with('boards')->with([
    'an unknown grouping' => [['groupBy' => 'stage']],
    'a legacy company filter' => [['filters' => ['companies' => ['values' => ['x']]]]],
    'an empty rule list' => [['filters' => ['conditions' => ['rules' => '']]]],
    'a garbage sort' => [['sort' => 'garbage']],
]);

it('narrows a board view with its own filter and stage order and writes no preference', function (string $records): void {
    $spec = ($this->spec)($records);
    ($this->card)($records, 'Keep me');
    ($this->card)($records, 'Drop me');
    $reversed = array_reverse(($this->ids)($records));
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => $spec['entity'], 'type' => SavedViewType::Board, 'state' => new BoardStateData(stageOrder: $reversed, filters: ($this->filters)(['field' => $spec['title'], 'condition' => 'contains', 'value' => 'Keep']))]);
    $updatedAt = $view->updated_at;
    $this->travelTo(now()->addHour());

    $board = ($this->props)($records, "?view={$view->id}");

    expect(collect($board['cards']['cards'])->pluck('title')->all())->toBe(['Keep me'])
        ->and(collect($board['board']['columns'])->where('shown', true)->pluck('id')->all())->toBe($reversed)
        ->and($view->refresh()->updated_at)->toEqual($updatedAt)
        ->and(TablePreference::query()->count())->toBe(0);
})->with('boards');

it('saves the board as a view with its filter, its lanes and its stage order', function (): void {
    $order = array_reverse(($this->ids)('tasks'));
    ($this->change)('tasks', '/columns/order', ['order' => $order]);
    $rule = ['field' => 'title', 'condition' => 'contains', 'value' => 'Keep'];
    $state = [...$this->state, 'rules' => [$rule], 'grouping' => 'assignee'];
    ($this->change)('tasks', '', ['state' => $state]);

    ($this->change)('tasks', '/views', ['name' => 'My tasks', 'type' => 'board', 'state' => $state], 'post')->assertRedirect();

    $view = SavedView::query()->withoutGlobalScopes()->sole();
    expect($view)->type->toBe(SavedViewType::Board)->entity->toBe(CrmEntity::Task)
        ->and($view->boardState())->grouping->toBe('assignee')->stageOrder->toBe($order)
        ->and($view->boardState()->filters['conditions']['rules'][0]['value'])->toBe('Keep');

    ($this->change)('tasks', '', ['view' => $view->id, 'state' => [...$this->state, 'grouping' => null]]);
    expect($view->refresh()->boardState()->grouping)->toBeNull()
        ->and(($this->stored)()->grouping)->toBe('assignee');
});

it('refuses the board view of another member and changes neither it nor the plain board', function (): void {
    $other = ($this->member)();
    $theirs = SavedView::factory()->for($other)->for($this->workspace)->create(['entity' => CrmEntity::Task, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'assignee')]);
    $updatedAt = $theirs->updated_at;
    $this->travelTo(now()->addHour());

    $this->get(route('app.tasks.index', $this->workspace)."/board?view={$theirs->id}")->assertRedirect(route('app.tasks.index', $this->workspace).'/board');
    ($this->change)('tasks', '', ['view' => $theirs->id, 'state' => [...$this->state, 'grouping' => 'assignee']])->assertRedirect(route('app.tasks.index', $this->workspace).'/board');

    expect($theirs->refresh()->updated_at)->toEqual($updatedAt)
        ->and(TablePreference::query()->count())->toBe(0);
});
