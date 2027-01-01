<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\Views\ExpandBoardColumns;
use App\Actions\Views\ReorderBoardStages;
use App\Actions\Views\SaveBoardState;
use App\Actions\Views\SetBoardColumnCollapsed;
use App\Actions\Views\SetBoardColumnField;
use App\Actions\Views\SetBoardColumnVisibility;
use App\Data\BoardStateData;
use App\Domain\Boards\Actions\CreateCard;
use App\Domain\Boards\Actions\MoveCard;
use App\Domain\Boards\Queries\OpenedBoardQuery;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Web\Boards\Controllers\BoardColumnCollapseController;
use App\Web\Boards\Controllers\BoardColumnOrderController;
use App\Web\Boards\Controllers\BoardColumnVisibilityController;
use App\Web\Boards\Controllers\BoardFieldController;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Relaticle\Flowforge\Services\DecimalPosition;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(
    SetBoardColumnVisibility::class,
    SetBoardColumnCollapsed::class,
    SetBoardColumnField::class,
    ExpandBoardColumns::class,
    ReorderBoardStages::class,
    SaveBoardState::class,
    OpenedBoardQuery::class,
    CreateCard::class,
    MoveCard::class,
    BoardColumnVisibilityController::class,
    BoardColumnCollapseController::class,
    BoardColumnOrderController::class,
    BoardFieldController::class,
);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.opportunities.index', $this->workspace);
    $this->stageField = WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'stage')->load('options');
    $this->ids = stageIds($this->stageField);
    $this->stageId = fn (string $name): string => (string) $this->stageField->options->firstWhere('name', $name)->getKey();
    $this->state = ['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => null, 'widths' => [], 'labels' => [], 'pinned' => []];
    $this->props = fn (string $query = ''): array => $this->get("{$this->url}/board{$query}")->assertOk()->inertiaProps();
    $this->shown = fn (string $query = ''): array => collect(($this->props)($query)['board']['columns'])->where('shown', true)->pluck('id')->all();
    $this->cardsIn = fn (string $column, string $query = ''): array => ($this->props)($query)['cards']['lanes'][0]['cards'][$column] ?? [];
    $this->change = fn (string $path, array $data = [], string $method = 'put'): TestResponse => $this->{$method}("{$this->url}/board{$path}", ['state' => $this->state, ...$data]);
    $this->stored = fn (): BoardStateData => TablePreference::query()->sole()->board_state;
    $this->stageOf = fn (Opportunity $opportunity): mixed => $opportunity->fresh(['customAttributeValues.customAttribute'])->getCustomAttributeValue($this->stageField);
    $this->bare = fn (string $name, array $attributes = []): Opportunity => Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => $name, ...$attributes]);
});

it('makes the columns from a custom select and puts each card in the column of its option', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $gold = (string) $tier->options->firstWhere('name', 'Gold')->getKey();
    $deal = opportunityInStage($this, 'Gold deal', 'Prospecting');
    $deal->saveCustomAttributeValue($tier, $gold);

    ($this->change)('/field', ['field' => $tier->code])->assertRedirect();

    expect(($this->shown)())->toBe(stageIds($tier))
        ->and(($this->cardsIn)($gold))->toBe([$deal->id]);
});

it('keeps the column attribute inside a board view and leaves the plain board on stage', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData]);

    ($this->change)('/field', ['field' => $tier->code, 'view' => $view->id])->assertRedirect("{$this->url}/board?view={$view->id}");

    expect($view->refresh()->boardState()->columnField)->toBe($tier->code)
        ->and(TablePreference::query()->count())->toBe(0)
        ->and(($this->shown)("?view={$view->id}"))->toBe(stageIds($tier))
        ->and(($this->shown)())->toBe($this->ids);
});

it('refuses columns made from an attribute that cannot make them', function (string $case): void {
    $foreign = User::factory()->withWorkspace()->create();
    $code = match ($case) {
        'another workspace' => resolve(CreateCustomAttribute::class)->execute($foreign, ['name' => 'Foreign tier', 'type' => 'select', 'entity_type' => 'opportunity', 'options' => [['name' => 'Gold']]])->code,
        'a text attribute' => resolve(CreateCustomAttribute::class)->execute($this->user, ['name' => 'Lead score', 'type' => 'text', 'entity_type' => 'opportunity'])->code,
        'another entity' => 'status',
        'unknown' => 'bogus',
    };

    ($this->change)('/field', ['field' => $code])->assertForbidden();

    expect(TablePreference::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['another workspace', 'a text attribute', 'another entity', 'unknown']);

it('keeps a hidden column in its slot when the shown columns are dragged', function (): void {
    $ids = $this->ids;
    ($this->change)("/columns/{$ids[1]}/shown", ['shown' => false])->assertRedirect();

    ($this->change)('/columns/order', ['order' => [$ids[2], $ids[0], ...array_slice($ids, 3)]])->assertRedirect();

    expect(($this->stored)()->stageOrder)->toBe([$ids[2], $ids[1], $ids[0], ...array_slice($ids, 3)])
        ->and(($this->shown)())->toBe([$ids[2], $ids[0], ...array_slice($ids, 3)]);
});

it('neither shows nor counts the cards of a hidden column, and refuses a card created or moved into it', function (): void {
    $prospecting = ($this->stageId)('Prospecting');
    opportunityInStage($this, 'Hidden deal', 'Prospecting');
    $card = opportunityInStage($this, 'Moving deal', 'Qualification');
    ($this->change)("/columns/{$prospecting}/shown", ['shown' => false]);

    $props = ($this->props)();
    expect(collect($props['board']['columns'])->firstWhere('id', $prospecting)['shown'])->toBeFalse()
        ->and((array) $props['cards']['counts'])->not->toHaveKey($prospecting)
        ->and(collect($props['cards']['cards'])->pluck('title')->all())->toBe(['Moving deal']);

    $this->postJson("{$this->url}/board/cards", ['name' => 'Hidden column deal', 'column' => $prospecting, 'custom_attributes' => []])->assertUnprocessable();
    ($this->change)("/cards/{$card->id}", ['column' => $prospecting])->assertSessionHasErrors('card');

    expect(Opportunity::query()->where('name', 'Hidden column deal')->exists())->toBeFalse()
        ->and(($this->stageOf)($card))->toBe(($this->stageId)('Qualification'));
});

it('refuses to hide the last shown column, the no stage column not counting', function (bool $noValueColumn): void {
    $ids = $this->ids;
    if ($noValueColumn) {
        ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    }
    foreach (array_slice($ids, 1) as $id) {
        ($this->change)("/columns/{$id}/shown", ['shown' => false])->assertRedirect();
    }

    ($this->change)("/columns/{$ids[0]}/shown", ['shown' => false])->assertUnprocessable();

    expect(($this->stored)()->hiddenColumns)->toHaveCount(count($ids) - 1)
        ->and(($this->shown)())->toBe($noValueColumn ? [BoardStateData::NO_VALUE_COLUMN, $ids[0]] : [$ids[0]]);
})->with(['no stage column off' => false, 'no stage column on' => true]);

it('refuses to hide, show or collapse an option of another attribute or workspace', function (string $case, string $route, array $data): void {
    $foreign = User::factory()->withWorkspace()->create();
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $foreignStage = WorkspaceCustomAttribute::byCode($foreign->currentWorkspace->id, 'opportunity', 'stage');
    $option = match ($case) {
        'another attribute' => (string) $tier->options->first()->getKey(),
        'another workspace' => stageIds($foreignStage)[0],
        'unknown' => 'not-an-option',
    };

    ($this->change)("/columns/{$option}/{$route}", $data)->assertForbidden();

    expect(TablePreference::query()->withoutGlobalScopes()->count())->toBe(0);
})->with(['another attribute', 'another workspace', 'unknown'])->with([
    'hide' => ['shown', ['shown' => false]],
    'collapse' => ['collapsed', ['collapsed' => true]],
]);

it('keeps the hidden columns of each attribute apart', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $gold = (string) $tier->options->firstWhere('name', 'Gold')->getKey();

    ($this->change)('/field', ['field' => $tier->code]);
    ($this->change)("/columns/{$gold}/shown", ['shown' => false])->assertRedirect();
    expect(($this->shown)())->not->toContain($gold);

    ($this->change)('/field', ['field' => 'stage']);
    expect(($this->shown)())->toBe($this->ids);

    ($this->change)('/field', ['field' => $tier->code]);
    expect(($this->shown)())->toBe([(string) $tier->options->firstWhere('name', 'Silver')->getKey()]);
});

it('shows a column again in the slot it had', function (): void {
    ($this->change)("/columns/{$this->ids[1]}/shown", ['shown' => false]);
    ($this->change)("/columns/{$this->ids[1]}/shown", ['shown' => true]);

    expect(($this->shown)())->toBe($this->ids)
        ->and(($this->stored)()->hiddenColumns)->toBe([]);
});

it('shows every column when the stored state hides every option, and lets the member hide one from there', function (): void {
    $ids = $this->ids;
    rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(hiddenColumns: $ids));

    expect(($this->shown)())->toBe($ids)
        ->and(($this->stored)()->hiddenColumns)->toBe($ids);

    ($this->change)("/columns/{$ids[0]}/shown", ['shown' => false])->assertRedirect();

    expect(($this->stored)()->hiddenColumns)->toBe([$ids[0]])
        ->and(($this->shown)())->toBe(array_slice($ids, 1));
});

it('shows a no stage column first, holding exactly the opportunities with no stage, once it is switched on', function (): void {
    opportunityInStage($this, 'Acme renewal', 'Prospecting');
    $bare = ($this->bare)('Globex upsell');
    $cleared = opportunityInStage($this, 'Initech pilot', 'Prospecting');
    $cleared->saveCustomAttributeValue($this->stageField, null);

    expect(($this->shown)())->not->toContain(BoardStateData::NO_VALUE_COLUMN);

    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    $props = ($this->props)();

    expect(($this->shown)()[0])->toBe(BoardStateData::NO_VALUE_COLUMN)
        ->and($props['board']['columns'][0]['name'])->toBe('No Stage')
        ->and($props['cards']['lanes'][0]['cards'][BoardStateData::NO_VALUE_COLUMN])->toEqualCanonicalizing([$bare->id, $cleared->id])
        ->and($props['cards']['counts'][BoardStateData::NO_VALUE_COLUMN])->toBe(2)
        ->and(($this->stored)()->noValueColumns)->toBe(['stage']);
});

it('filters and sorts the no stage column like the others', function (): void {
    ($this->bare)('Acme alpha');
    ($this->bare)('Acme zulu');
    ($this->bare)('Globex');
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    $rules = http_build_query(['filters' => ['conditions' => ['match' => 'all', 'rules' => [['field' => 'name', 'condition' => 'contains', 'value' => 'Acme']]]], 'sort' => 'name:desc']);

    $cards = ($this->props)("?{$rules}")['cards'];

    expect(array_map(fn (string $id): string => $cards['cards'][$id]['title'], $cards['lanes'][0]['cards'][BoardStateData::NO_VALUE_COLUMN]))->toBe(['Acme zulu', 'Acme alpha']);
});

it('clears the stage when a card moves into the no stage column and sets it when it moves out', function (): void {
    $card = opportunityInStage($this, 'Acme renewal', 'Prospecting');
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);

    ($this->change)("/cards/{$card->id}", ['column' => BoardStateData::NO_VALUE_COLUMN])->assertSessionHasNoErrors();
    expect(($this->stageOf)($card))->toBeNull();

    ($this->change)("/cards/{$card->id}", ['column' => ($this->stageId)('Qualification')])->assertSessionHasNoErrors();
    expect(($this->stageOf)($card))->toBe(($this->stageId)('Qualification'));
});

it('creates an opportunity with no stage on top of the no stage column', function (): void {
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    $create = fn (string $name): TestResponse => $this->postJson("{$this->url}/board/cards", ['name' => $name, 'column' => BoardStateData::NO_VALUE_COLUMN, 'custom_attributes' => []])->assertCreated();

    $create('First bare deal');
    $first = Opportunity::query()->where('name', 'First bare deal')->sole();
    expect(($this->stageOf)($first))->toBeNull()
        ->and((float) $first->order_column)->toBe((float) DecimalPosition::forEmptyColumn());

    $first->forceFill(['order_column' => 5000])->saveQuietly();
    $create('Second bare deal');

    expect((float) Opportunity::query()->where('name', 'Second bare deal')->sole()->order_column)->toBe((float) DecimalPosition::before('5000'))
        ->and(($this->cardsIn)(BoardStateData::NO_VALUE_COLUMN))->toHaveCount(2);
});

it('refuses the no stage column as a target while it is off for the stage, even when it is on for another attribute', function (bool $onForAnother): void {
    $card = opportunityInStage($this, 'Acme renewal', 'Prospecting');
    if ($onForAnother) {
        $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
        ($this->change)('/field', ['field' => $tier->code]);
        ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
        ($this->change)('/field', ['field' => 'stage']);
    }

    ($this->change)("/cards/{$card->id}", ['column' => BoardStateData::NO_VALUE_COLUMN])->assertSessionHasErrors('card');
    $this->postJson("{$this->url}/board/cards", ['name' => 'Refused deal', 'column' => BoardStateData::NO_VALUE_COLUMN, 'custom_attributes' => []])->assertUnprocessable();

    expect(($this->stageOf)($card))->toBe(($this->stageId)('Prospecting'))
        ->and(Opportunity::query()->where('name', 'Refused deal')->exists())->toBeFalse()
        ->and(($this->shown)())->toBe($this->ids)
        ->and(($this->cardsIn)(($this->stageId)('Prospecting')))->toBe([$card->id]);
})->with(['off everywhere' => false, 'on for another attribute' => true]);

it('keeps the no stage column out of the stored stage order', function (): void {
    $reversed = array_reverse($this->ids);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);

    ($this->change)('/columns/order', ['order' => [...$reversed, BoardStateData::NO_VALUE_COLUMN]])->assertRedirect();

    expect(($this->stored)()->stageOrder)->toBe($reversed)
        ->and(($this->shown)())->toBe([BoardStateData::NO_VALUE_COLUMN, ...$reversed]);
});

it('moves a card into the no stage column and to another company lane in one drop', function (): void {
    $acme = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme Corp']);
    $globex = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Globex']);
    $card = opportunityInStage($this, 'Acme renewal', 'Prospecting', $acme);
    opportunityInStage($this, 'Globex upsell', 'Prospecting', $globex);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);

    ($this->change)("/cards/{$card->id}", ['state' => [...$this->state, 'grouping' => 'company'], 'column' => BoardStateData::NO_VALUE_COLUMN, 'fromLane' => $acme->id, 'toLane' => $globex->id])->assertSessionHasNoErrors();

    expect(($this->stageOf)($card))->toBeNull()
        ->and($card->fresh()->company_id)->toBe($globex->id);
});

it('collapses a stage for the member alone and expands it again', function (): void {
    $ids = $this->ids;
    $collapsed = fn (): array => collect(($this->props)()['board']['columns'])->where('collapsed', true)->pluck('id')->all();

    ($this->change)("/columns/{$ids[1]}/collapsed", ['collapsed' => true])->assertRedirect();
    expect(($this->stored)()->collapsedColumns)->toBe([$ids[1]])
        ->and($collapsed())->toBe([$ids[1]]);

    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $colleague->switchWorkspace($this->workspace);
    expect($this->actingAs($colleague) && $collapsed() === [])->toBeTrue();

    $this->actingAs($this->user);
    ($this->change)("/columns/{$ids[1]}/collapsed", ['collapsed' => false]);
    expect(($this->stored)()->collapsedColumns)->toBe([])
        ->and($collapsed())->toBe([]);
});

it('opens only the stage asked for out of collapse all and keeps the others collapsed', function (): void {
    $ids = $this->ids;
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    ($this->change)('/collapsed', ['collapsed' => true]);

    ($this->change)("/columns/{$ids[2]}/collapsed", ['collapsed' => false])->assertRedirect();

    $state = ($this->stored)();
    expect($state->columnsCollapsed)->toBeFalse()
        ->and($state->collapsedColumns)->toEqualCanonicalizing(array_values(array_diff($ids, [$ids[2]])))
        ->and($state->collapsedNoValueColumns)->toBe(['stage']);
});

it('opens every collapsed column, with or without collapse all, and keeps the no value collapse of another attribute', function (bool $all): void {
    $ids = $this->ids;
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    ($this->change)('/field', ['field' => $tier->code]);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/collapsed', ['collapsed' => true]);
    ($this->change)('/field', ['field' => 'stage']);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    ($this->change)("/columns/{$ids[1]}/collapsed", ['collapsed' => true]);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/collapsed', ['collapsed' => true]);
    if ($all) {
        ($this->change)('/collapsed', ['collapsed' => true]);
        expect(($this->stored)()->columnsCollapsed)->toBeTrue()
            ->and(array_unique(array_column(($this->props)()['board']['columns'], 'collapsed')))->toBe([true]);
    }

    ($this->change)('/collapsed', ['collapsed' => false])->assertRedirect();

    $state = ($this->stored)();
    expect($state->columnsCollapsed)->toBeFalse()
        ->and($state->collapsedColumns)->toBe([])
        ->and($state->collapsedNoValueColumns)->toBe([$tier->code]);
})->with(['with collapse all' => true, 'without' => false]);

it('keeps a collapsed stage and the collapsed no stage column with the attribute they were set on', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $collapsed = fn (): array => collect(($this->props)()['board']['columns'])->where('collapsed', true)->pluck('id')->all();
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/collapsed', ['collapsed' => true]);
    ($this->change)("/columns/{$this->ids[1]}/collapsed", ['collapsed' => true]);

    ($this->change)('/field', ['field' => $tier->code]);
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    expect($collapsed())->toBe([]);

    ($this->change)('/field', ['field' => 'stage']);
    expect($collapsed())->toBe([BoardStateData::NO_VALUE_COLUMN, $this->ids[1]])
        ->and(($this->stored)()->collapsedColumns)->toBe([$this->ids[1]]);
});

it('keeps collapsed stages inside an open board view only', function (): void {
    $plain = rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(sort: 'name:asc'));
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData]);
    $hash = $plain->board_state->hash();

    ($this->change)("/columns/{$this->ids[0]}/collapsed", ['view' => $view->id, 'collapsed' => true])->assertRedirect("{$this->url}/board?view={$view->id}");

    expect($view->refresh()->boardState()->collapsedColumns)->toBe([$this->ids[0]])
        ->and(collect(($this->props)("?view={$view->id}")['board']['columns'])->where('collapsed', true)->pluck('id')->all())->toBe([$this->ids[0]])
        ->and($plain->refresh()->board_state->hash())->toBe($hash);
});

it('draws a board whose collapsed stage was deleted or hidden since, and collapses another', function (string $case): void {
    ($this->change)("/columns/{$this->ids[1]}/collapsed", ['collapsed' => true]);
    if ($case === 'deleted') {
        CustomAttributeOption::query()->withoutGlobalScopes()->whereKey($this->ids[1])->delete();
        resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());
    } else {
        ($this->change)("/columns/{$this->ids[1]}/shown", ['shown' => false]);
    }

    $columns = collect(($this->props)()['board']['columns']);
    expect($columns->where('shown', true)->pluck('id')->all())->not->toContain($this->ids[1])
        ->and($columns->where('shown', true)->where('collapsed', true)->all())->toBe([]);

    ($this->change)("/columns/{$this->ids[0]}/collapsed", ['collapsed' => true])->assertRedirect();
    expect(collect(($this->props)()['board']['columns'])->where('shown', true)->where('collapsed', true)->pluck('id')->all())->toBe([$this->ids[0]]);
})->with(['deleted', 'hidden']);

it('keeps the collapsed stages of other attributes when one attribute collapses', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $tierId = (string) $tier->options->first()->getKey();
    rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(collapsedColumns: [$tierId]));

    ($this->change)("/columns/{$this->ids[0]}/collapsed", ['collapsed' => true]);

    expect(($this->stored)()->collapsedColumns)->toEqualCanonicalizing([$tierId, $this->ids[0]]);
});

it('reads a stored board state that still carries the retired column width', function (): void {
    $preference = rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData);
    DB::table('table_preferences')->where('id', $preference->getKey())->update(['board_state' => json_encode(['column_width' => 'narrow', 'card_size' => 'compact'])]);

    expect(($this->props)()['board'])->toMatchArray(['columnsCollapsed' => false, 'cardSize' => 'compact']);
});

it('writes nothing when the bar asks for the collapse state the board already has', function (bool $collapsed): void {
    rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(columnsCollapsed: $collapsed));
    $writes = 0;
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        $writes += preg_match('/^(insert into|update) "table_preferences"/', $query->sql);
    });

    ($this->change)('/collapsed', ['collapsed' => $collapsed])->assertRedirect();

    expect($writes)->toBe(0);
})->with(['collapsed' => true, 'expanded' => false]);

it('reads the cards of a collapsed stage that a phone opens and keeps it collapsed', function (): void {
    $deal = opportunityInStage($this, 'Halden rollout', 'Prospecting');
    $prospecting = ($this->stageId)('Prospecting');
    ($this->change)("/columns/{$prospecting}/collapsed", ['collapsed' => true]);

    $this->withHeader('X-Board-Reach', (string) json_encode(['unfolded' => [$prospecting, 'not-a-stage']]));

    expect(($this->cardsIn)($prospecting))->toBe([$deal->id])
        ->and(($this->stored)()->collapsedColumns)->toBe([$prospecting]);
});

it('writes nothing when the board opens', function (bool $stored): void {
    if ($stored) {
        rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(sort: 'name:asc'));
    }
    $writes = 0;
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        $writes += preg_match('/^(insert into|update|delete from) "(table_preferences|saved_views)"/', $query->sql);
    });

    ($this->props)();

    expect($writes)->toBe(0);
})->with(['a member with no row' => false, 'a member with a stored row' => true]);
