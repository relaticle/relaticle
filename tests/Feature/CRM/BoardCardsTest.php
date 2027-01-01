<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Actions\CustomAttributes\DeleteCustomAttribute;
use App\Actions\Views\SetCardAttributes;
use App\Data\BoardStateData;
use App\Domain\Boards\Actions\CreateCard;
use App\Domain\Boards\Actions\MoveCard;
use App\Domain\Boards\Actions\PositionCard;
use App\Enums\BoardCardSize;
use App\Enums\CrmEntity;
use App\Enums\SavedViewType;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Export;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use App\Queries\Views\BoardCardAttributesQuery;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Web\Boards\Controllers\BoardCardAttributeController;
use App\Web\Boards\Controllers\BoardCardController;
use App\Web\Boards\Controllers\BoardSettingController;
use App\Web\Boards\Presenters\BoardCards;
use App\Web\Boards\Presenters\CardAttributes;
use App\Web\Boards\Presenters\CardDates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Flowforge\Services\DecimalPosition;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(CreateCard::class, MoveCard::class, PositionCard::class, SetCardAttributes::class, BoardCardController::class, BoardCardAttributeController::class, BoardSettingController::class, BoardCards::class, CardAttributes::class, CardDates::class, BoardCardAttributesQuery::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.opportunities.index', $this->workspace);
    $this->tasksUrl = route('app.tasks.index', $this->workspace);
    $this->stageField = WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'stage')->load('options');
    $this->statusField = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'status')->load('options');
    $this->priority = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'priority')->load('options');
    $this->stageId = fn (string $name): string => (string) $this->stageField->options->firstWhere('name', $name)->getKey();
    $this->statusId = fn (string $name): string => (string) $this->statusField->options->firstWhere('name', $name)->getKey();
    $this->state = ['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => null, 'widths' => [], 'labels' => [], 'pinned' => []];
    $this->props = fn (string $url, string $query = ''): array => $this->get("{$url}/board{$query}")->assertOk()->inertiaProps();
    $this->cards = fn (string $url, string $query = ''): array => collect(($this->props)($url, $query)['cards']['cards'])->keyBy('title')->all();
    $this->keys = fn (string $url, string $query = ''): array => array_column(($this->props)($url, $query)['board']['attributes'], 'key');
    $this->change = fn (string $url, string $path, array $data = [], string $method = 'put'): TestResponse => $this->{$method}("{$url}/board{$path}", ['state' => $this->state, ...$data]);
    $this->createOpportunity = fn (string $name, array $data = []): TestResponse => $this->postJson("{$this->url}/board/cards", ['name' => $name, 'custom_attributes' => [], ...$data]);
    $this->createTask = fn (string $title, array $data = []): TestResponse => $this->postJson("{$this->tasksUrl}/board/cards", ['title' => $title, 'custom_attributes' => [], 'assignee_ids' => [], 'relations' => [], ...$data]);
    $this->position = fn (Model $card): float => (float) $card->fresh()->order_column;
    $this->value = fn (Model $card, CustomAttribute $attribute): mixed => $card->fresh(['customAttributeValues.customAttribute'])->getCustomAttributeValue($attribute);
    $this->stored = fn (): BoardStateData => TablePreference::query()->sole()->board_state;
    $this->member = function (WorkspaceRole $role = WorkspaceRole::Member, string $name = 'Ben'): User {
        $member = User::factory()->create(['name' => $name]);
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
    $this->task = function (string $title, string $status = 'To do', ?string $description = null): Task {
        $task = taskInStatus($this, $title, $status);
        if ($description !== null) {
            $task->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'description'), $description);
        }

        return $task;
    };
});

it('puts a card created from the header at the bottom of the column of its stage', function (): void {
    $prospecting = ['custom_attributes' => ['stage' => ($this->stageId)('Prospecting')]];
    $first = ($this->createOpportunity)('First', $prospecting)->assertCreated()->json('id');
    expect(($this->position)(Opportunity::query()->findOrFail($first)))->toBe((float) DecimalPosition::forEmptyColumn());

    $second = ($this->createOpportunity)('Second', $prospecting)->assertCreated()->json('id');
    expect(($this->position)(Opportunity::query()->findOrFail($second)))->toBeGreaterThan(($this->position)(Opportunity::query()->findOrFail($first)));

    opportunityInStage($this, 'Late', 'Qualification')->forceFill(['order_column' => 9000])->saveQuietly();
    $third = ($this->createOpportunity)('Third', ['custom_attributes' => ['stage' => ($this->stageId)('Qualification')]])->assertCreated()->json('id');
    expect(($this->position)(Opportunity::query()->findOrFail($third)))->toBe((float) DecimalPosition::after('9000'));

    Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bare', 'order_column' => 5000]);
    ($this->change)($this->url, '/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    $fourth = ($this->createOpportunity)('Fourth', ['custom_attributes' => ['stage' => null]])->assertCreated()->json('id');
    expect(($this->position)(Opportunity::query()->findOrFail($fourth)))->toBe((float) DecimalPosition::after('5000'))
        ->and(($this->props)($this->url)['cards']['lanes'][0]['cards'][BoardStateData::NO_VALUE_COLUMN])->toContain($fourth);
});

it('creates a card in the column of the board pressed and refuses a column of another workspace or none at all', function (string $records, string $case): void {
    $foreign = User::factory()->withWorkspace()->create()->currentWorkspace;
    $field = $records === 'opportunities' ? $this->stageField : $this->statusField;
    $column = match ($case) {
        'own' => (string) $field->options->get(1)->getKey(),
        'another workspace' => stageIds(WorkspaceCustomAttribute::byCode($foreign->id, $field->entity_type, $field->code))[1],
        'garbage' => 'not-an-option',
    };
    $create = $records === 'opportunities' ? $this->createOpportunity : $this->createTask;
    $model = $records === 'opportunities' ? Opportunity::class : Task::class;

    $response = $create('Pressed', ['column' => $column]);

    if ($case === 'own') {
        $response->assertCreated();
        expect(($this->value)($model::query()->findOrFail($response->json('id')), $field))->toBe($column);
    } else {
        $response->assertUnprocessable();
        expect($model::query()->withoutGlobalScopes()->count())->toBe(0);
    }
})->with(['opportunities', 'tasks'])->with(['own', 'another workspace', 'garbage']);

it('creates no card for a viewer and tells the page what a viewer may do', function (string $records): void {
    $this->actingAs(($this->member)(WorkspaceRole::Viewer));
    $create = $records === 'opportunities' ? $this->createOpportunity : $this->createTask;

    $create('Viewer card')->assertForbidden();

    expect(Opportunity::query()->withoutGlobalScopes()->count() + Task::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(($this->props)($records === 'opportunities' ? $this->url : $this->tasksUrl)['can'])->toMatchArray(['create' => false, 'update' => false, 'import' => false, 'export' => false, 'manageAttributes' => false]);
})->with(['opportunities', 'tasks']);

it('exports from the board the records its filter matches, hidden and empty columns included', function (string $records, bool $noValueColumn): void {
    Storage::fake('local');
    $url = $records === 'opportunities' ? $this->url : $this->tasksUrl;
    $title = $records === 'opportunities' ? 'name' : 'title';
    [$hidden, $shown] = $records === 'opportunities' ? ['Prospecting', 'Qualification'] : ['To do', 'In progress'];
    $make = fn (string $name, ?string $column): Model => $column === null
        ? ($records === 'opportunities' ? Opportunity::class : Task::class)::factory()->recycle([$this->user, $this->workspace])->create([$title => $name])
        : ($records === 'opportunities' ? opportunityInStage($this, $name, $column) : ($this->task)($name, $column));
    $make('Acme hidden', $hidden);
    $make('Acme shown', $shown);
    $make('Acme none', null);
    $make('Globex', $shown);
    ($this->change)($url, '/columns/'.(($records === 'opportunities' ? $this->stageId : $this->statusId)($hidden)).'/shown', ['shown' => false]);
    if ($noValueColumn) {
        ($this->change)($url, '/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    }
    $filter = http_build_query(['filters' => ['conditions' => ['rules' => [['field' => $title, 'condition' => 'contains', 'value' => 'Acme']]]]]);

    $this->postJson("{$url}/export?{$filter}", ['columns' => [['name' => $title, 'label' => 'Name']]])->assertOk();

    expect(Export::query()->sole())->total_rows->toBe(3)->successful_rows->toBe(3);
})->with(['opportunities', 'tasks'])->with(['no value column off' => false, 'no value column on' => true]);

it('shows the attributes chosen for the cards in their order, and nothing but the title once all are taken off', function (): void {
    $deal = opportunityInStage($this, 'Order deal', 'Prospecting');
    $deal->update(['contact_id' => People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Priya Contact'])->getKey()]);
    $deal->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'amount'), 5000);
    $deal->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'close_date'), Date::parse('2031-03-04', 'UTC'));

    ($this->change)($this->url, '/attributes', ['attributes' => ['custom_attributes.close_date', 'contact', 'created_at']])->assertRedirect();
    $card = ($this->cards)($this->url)['Order deal'];

    expect(($this->keys)($this->url))->toBe(['custom_attributes.close_date', 'contact', 'created_at'])
        ->and(array_keys((array) $card['cells']))->toBe(['custom_attributes.close_date', 'contact', 'created_at'])
        ->and(json_encode($card['cells']))->toContain('Priya Contact')->toContain('Mar 4')->not->toContain('5,000');

    ($this->change)($this->url, '/attributes', ['attributes' => []]);
    expect(($this->stored)()->cardAttributes)->toBe([])
        ->and((array) ($this->cards)($this->url)['Order deal']['cells'])->toBe([]);
});

it('keeps an attribute the card cannot show off the stored card', function (string $case): void {
    $foreign = User::factory()->withWorkspace()->create();
    $key = match ($case) {
        'another entity' => 'assignees',
        'another workspace' => 'custom_attributes.'.resolve(CreateCustomAttribute::class)->execute($foreign, ['name' => 'Foreign tier', 'type' => 'text', 'entity_type' => 'opportunity'])->code,
        'rich editor' => 'custom_attributes.'.resolve(CreateCustomAttribute::class)->execute($this->user, ['name' => 'Notes', 'type' => 'rich-editor', 'entity_type' => 'opportunity'])->code,
        'record' => 'custom_attributes.'.resolve(CreateCustomAttribute::class)->execute($this->user, ['name' => 'Employer', 'type' => 'record', 'entity_type' => 'opportunity', 'lookup_type' => 'company'])->code,
        'encrypted' => 'custom_attributes.'.CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'opportunity', 'code' => 'secret', 'name' => 'Secret', 'type' => 'text', 'settings' => new CustomAttributeSettingsData(encrypted: true)])->code,
        'unknown' => 'bogus',
    };

    ($this->change)($this->url, '/attributes', ['attributes' => ['company', $key]])->assertRedirect();

    expect(($this->stored)()->cardAttributes)->toBe(['company'])
        ->and(($this->props)($this->url)['board']['addable'])->not->toContain($key);
})->with(['another entity', 'another workspace', 'rich editor', 'record', 'encrypted', 'unknown']);

it('refuses a card attribute that is not a word and a task attribute of an opportunity', function (): void {
    ($this->change)($this->url, '/attributes', ['attributes' => [['x']]])->assertSessionHasErrors('attributes.0');
    ($this->change)($this->tasksUrl, '/attributes', ['attributes' => ['company', 'contact', 'bogus', 'custom_attributes.description', 'creator']]);

    expect(($this->stored)()->cardAttributes)->toBe(['creator']);
});

it('skips a stored attribute that was deleted, switched off or encrypted since, and rewrites nothing', function (): void {
    $fields = collect(['Gone' => 'GONE-VALUE', 'Off' => 'OFF-VALUE', 'Locked' => 'LOCKED-VALUE'])
        ->map(fn (string $value, string $name): CustomAttribute => resolve(CreateCustomAttribute::class)->execute($this->user, ['name' => $name, 'type' => 'text', 'entity_type' => 'opportunity']));
    $deal = opportunityInStage($this, 'Stale deal', 'Prospecting', Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Stale Corp']));
    foreach (['Gone' => 'GONE-VALUE', 'Off' => 'OFF-VALUE', 'Locked' => 'LOCKED-VALUE'] as $name => $value) {
        $deal->saveCustomAttributeValue($fields[$name], $value);
    }
    $keys = [...$fields->map(fn (CustomAttribute $field): string => 'custom_attributes.'.$field->code)->values()->all(), 'company'];
    $preference = rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(cardAttributes: $keys));
    $updatedAt = $preference->updated_at;
    expect(json_encode(($this->cards)($this->url)['Stale deal']['cells']))->toContain('GONE-VALUE', 'OFF-VALUE', 'LOCKED-VALUE');

    $fields['Gone']->delete();
    $fields['Off']->forceFill(['active' => false])->save();
    $fields['Locked']->forceFill(['settings' => new CustomAttributeSettingsData(encrypted: true)])->save();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    $cells = json_encode(($this->cards)($this->url)['Stale deal']['cells']);
    expect($cells)->toContain('Stale Corp')->not->toContain('GONE-VALUE')->not->toContain('OFF-VALUE')->not->toContain('LOCKED-VALUE')
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt)
        ->and($preference->board_state->cardAttributes)->toBe($keys);
});

it('keeps a switched off attribute on the stored card through a change and shows it again once it is on', function (): void {
    $score = resolve(CreateCustomAttribute::class)->execute($this->user, ['name' => 'Lead score', 'type' => 'text', 'entity_type' => 'opportunity']);
    $key = "custom_attributes.{$score->code}";
    opportunityInStage($this, 'Scored deal', 'Prospecting')->saveCustomAttributeValue($score, 'Hot 87');
    rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(cardAttributes: ['company', $key]));
    $score->forceFill(['active' => false])->save();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    expect(json_encode(($this->cards)($this->url)['Scored deal']['cells']))->not->toContain('Hot 87');
    ($this->change)($this->url, '/attributes', ['attributes' => ['company', 'contact']]);
    expect(($this->stored)()->cardAttributes)->toBe(['company', 'contact', $key]);

    $score->forceFill(['active' => true])->save();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());
    expect(json_encode(($this->cards)($this->url)['Scored deal']['cells']))->toContain('Hot 87');
});

it('keeps the attribute that makes the columns on the stored card, at its end, while the page cannot show it', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $tierKey = "custom_attributes.{$tier->code}";
    rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(cardAttributes: ['company', $tierKey, 'custom_attributes.amount']));
    ($this->change)($this->url, '/field', ['field' => $tier->code]);

    expect(($this->keys)($this->url))->toBe(['company', 'custom_attributes.amount'])
        ->and(array_column(($this->props)($this->url)['board']['addable'], 'key'))->not->toContain($tierKey);

    ($this->change)($this->url, '/attributes', ['attributes' => ['custom_attributes.amount', 'company']]);
    ($this->change)($this->url, '/field', ['field' => 'stage']);

    expect(($this->stored)()->cardAttributes)->toBe(['custom_attributes.amount', 'company', $tierKey]);
});

it('offers the attributes a card does not show yet and the switches stored for the board', function (string $records, array $shown, string $addable, array $notAddable): void {
    $url = $records === 'opportunities' ? $this->url : $this->tasksUrl;
    $board = ($this->props)($url)['board'];

    expect(array_column($board['attributes'], 'key'))->toBe($shown)
        ->and(array_column($board['addable'], 'key'))->toContain($addable)->not->toContain(...$notAddable)
        ->and($board)->toMatchArray(['showLabels' => false, 'hideEmpty' => true, 'cardSize' => 'full', 'columnsCollapsed' => false]);

    ($this->change)($url, '/settings', ['showLabels' => true, 'hideEmpty' => false, 'cardSize' => 'compact'])->assertRedirect();
    ($this->change)($url, '/collapsed', ['collapsed' => true]);

    expect(($this->props)($url)['board'])->toMatchArray(['showLabels' => true, 'hideEmpty' => false, 'cardSize' => 'compact', 'columnsCollapsed' => true])
        ->and(($this->stored)())->cardSize->toBe(BoardCardSize::Compact)->columnsCollapsed->toBeTrue();
})->with([
    'opportunities' => ['opportunities', ['company', 'custom_attributes.amount', 'custom_attributes.close_date'], 'contact', ['company', 'custom_attributes.stage']],
    'tasks' => ['tasks', ['description', 'checklist', 'custom_attributes.priority', 'custom_attributes.due_date', 'assignees'], 'creator', ['assignees', 'custom_attributes.status']],
]);

it('refuses a card size or a collapse the board does not have', function (array $data): void {
    $path = array_key_exists('collapsed', $data) ? '/collapsed' : '/settings';

    ($this->change)($this->url, $path, $data)->assertSessionHasErrors();

    expect(TablePreference::query()->count())->toBe(0);
})->with([[['cardSize' => 'wide']], [['cardSize' => ['wide']]], [['collapsed' => 'sideways']], [['collapsed' => null]]]);

it('keeps the card settings and the layout inside a board view and leaves the plain board alone', function (): void {
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(cardAttributes: ['company'])]);
    rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(cardAttributes: ['contact']));

    ($this->change)($this->url, '/attributes', ['view' => $view->id, 'attributes' => ['company', 'contact']]);
    ($this->change)($this->url, '/settings', ['view' => $view->id, 'showLabels' => true, 'hideEmpty' => false, 'cardSize' => 'compact']);
    ($this->change)($this->url, '/collapsed', ['view' => $view->id, 'collapsed' => true]);

    expect($view->refresh()->boardState())
        ->cardAttributes->toBe(['company', 'contact'])->showLabels->toBeTrue()->hideEmpty->toBeFalse()->cardSize->toBe(BoardCardSize::Compact)->columnsCollapsed->toBeTrue()
        ->and(($this->stored)())->cardAttributes->toBe(['contact'])->showLabels->toBeFalse()->columnsCollapsed->toBeFalse()
        ->and(($this->keys)($this->url, "?view={$view->id}"))->toBe(['company', 'contact'])
        ->and(($this->keys)($this->url))->toBe(['contact']);
});

it('restores what the cards of a view say and follows its lanes again', function (): void {
    $personal = rememberedBoard($this, CrmEntity::Opportunity, new BoardStateData(cardAttributes: []));
    $view = SavedView::factory()->for($this->user)->for($this->workspace)->create(['entity' => CrmEntity::Opportunity, 'type' => SavedViewType::Board, 'state' => new BoardStateData(grouping: 'company', cardAttributes: ['company'], showLabels: true, hideEmpty: false)]);

    ($this->change)($this->url, '/attributes', ['view' => $view->id, 'state' => [...$this->state, 'grouping' => 'company'], 'attributes' => null])->assertRedirect();

    expect($view->refresh()->boardState())->cardAttributes->toBeNull()->grouping->toBe('company')->showLabels->toBeTrue()->hideEmpty->toBeFalse()
        ->and($personal->refresh()->board_state->cardAttributes)->toBe([])
        ->and(($this->keys)($this->url, "?view={$view->id}"))->toBe(['custom_attributes.amount', 'custom_attributes.close_date'])
        ->and(($this->props)($this->url, "?view={$view->id}")['board']['hasOwnAttributes'])->toBeFalse();
});

it('shows status on the cards while priority makes the columns, until the member takes it off', function (): void {
    ($this->change)($this->tasksUrl, '/field', ['field' => 'priority']);

    expect(($this->keys)($this->tasksUrl))->toContain('custom_attributes.status')->not->toContain('custom_attributes.priority');

    ($this->change)($this->tasksUrl, '/attributes', ['attributes' => ['creator']]);
    expect(($this->keys)($this->tasksUrl))->toBe(['creator'])
        ->and(($this->stored)()->cardAttributes)->toContain('custom_attributes.priority');

    ($this->change)($this->tasksUrl, '/attributes', ['attributes' => null]);
    expect(($this->keys)($this->tasksUrl))->toContain('custom_attributes.status')->not->toContain('custom_attributes.priority');

    ($this->change)($this->tasksUrl, '/field', ['field' => 'status']);
    expect(($this->stored)()->columnField)->toBeNull();
});

it('tells the board whether a new attribute fits on a card, and gives a viewer no way to make one', function (string $type, bool $fits): void {
    $this->postJson("{$this->tasksUrl}/attributes", ['name' => 'Effort', 'type' => $type])->assertOk()
        ->assertJson(['code' => 'effort', 'fitsOnCards' => $fits, 'title' => 'Effort added to this view']);

    $this->actingAs(($this->member)(WorkspaceRole::Viewer));
    $this->postJson("{$this->tasksUrl}/attributes", ['name' => 'Viewer effort', 'type' => $type])->assertForbidden();
    expect(CustomAttribute::query()->where('name', 'Viewer effort')->exists())->toBeFalse();
})->with(['text' => ['text', true], 'rich text' => ['rich-editor', false]]);

it('makes the columns from a new select attribute and refuses one without options', function (): void {
    opportunityInStage($this, 'Untiered deal', 'Prospecting');

    $this->postJson("{$this->url}/attributes", ['name' => 'Bare tier', 'type' => 'select', 'options' => []])->assertUnprocessable();
    $code = $this->postJson("{$this->url}/attributes", ['name' => 'Tier', 'type' => 'select', 'options' => [['name' => 'Gold'], ['name' => 'Silver']]])->assertOk()->json('code');
    ($this->change)($this->url, '/field', ['field' => $code])->assertRedirect();
    ($this->change)($this->url, '/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);

    $props = ($this->props)($this->url);
    expect(CustomAttribute::query()->where('name', 'Bare tier')->exists())->toBeFalse()
        ->and(collect($props['board']['columns'])->where('shown', true)->pluck('name')->all())->toBe(['No Tier', 'Gold', 'Silver'])
        ->and(collect($props['board']['columns'])->firstWhere('isNoValue', true)['collapsed'])->toBeFalse()
        ->and(collect($props['cards']['cards'])->pluck('title')->all())->toBe(['Untiered deal']);
});

it('shows the value Rela wrote without a source mark', function (): void {
    $deal = opportunityInStage($this, 'Rela deal', 'Prospecting');
    $amount = WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'amount');
    CustomAttributes::writing(WriteSource::Ai, fn () => $deal->saveCustomAttributeValue($amount, 5000));

    $cell = (array) ($this->cards)($this->url)['Rela deal']['cells']['custom_attributes.amount'];

    expect(json_encode($cell))->toContain('5,000')
        ->and(array_filter(array_intersect_key($cell, array_flip(['source', 'enriched', 'autofill']))))->toBe([]);
});

it('words a close date and a due date in the calendar and the language of the member', function (string $records, string $timezone, string $now, string $date, string $locale, string $text): void {
    $this->travelTo(Date::parse($now, 'UTC'));
    $this->user->forceFill(['timezone' => $timezone, 'locale' => $locale])->save();
    [$card, $code] = $records === 'opportunities' ? [opportunityInStage($this, 'Dated', 'Prospecting'), 'close_date'] : [($this->task)('Dated'), 'due_date'];
    $card->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, $card instanceof Opportunity ? 'opportunity' : 'task', $code), Date::parse($date, 'UTC'));

    expect(($this->cards)($records === 'opportunities' ? $this->url : $this->tasksUrl)['Dated']['cells']["custom_attributes.{$code}"]['text'])->toBe($text);
})->with([
    'a close date east of utc' => ['opportunities', 'Asia/Tokyo', '2026-08-18 23:00:00', '2026-08-19 00:00:00', 'en', 'Closes Today'],
    'a close date west of utc' => ['opportunities', 'America/Los_Angeles', '2026-08-19 16:00:00', '2026-08-19 00:00:00', 'en', 'Closes Today'],
    'a close date in german' => ['opportunities', 'UTC', '2026-11-18 12:00:00', '2026-11-17 00:00:00', 'de', '17. Nov (überfällig)'],
    'a due date east of utc' => ['tasks', 'Asia/Tokyo', '2026-08-18 13:50:00', '2026-08-18 23:30:00', 'en', 'Due Tomorrow'],
    'a due date in german' => ['tasks', 'UTC', '2026-11-18 12:00:00', '2026-11-17 10:00:00', 'de', '17. Nov (überfällig)'],
]);

it('words the dates a task card shows and joins created and updated when they fall on one day', function (): void {
    $this->travelTo('2026-12-12 12:00:00');
    $task = ($this->task)('Follow up');
    $task->saveCustomAttributeValue(WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'due_date'), now()->subHour());
    $task->forceFill(['created_at' => now()->subHours(2), 'updated_at' => now()])->save();
    rememberedBoard($this, CrmEntity::Task, new BoardStateData(cardAttributes: ['updated_at', 'custom_attributes.due_date', 'created_at']));
    $texts = fn (): array => array_map(fn (array $cell): ?string => $cell['text'] ?? null, (array) ($this->cards)($this->tasksUrl)['Follow up']['cells']);

    expect($texts())->toBe(['updated_at' => 'Created and updated Dec 12', 'custom_attributes.due_date' => 'Overdue Dec 12']);

    ($this->change)($this->tasksUrl, '/settings', ['showLabels' => true]);
    expect($texts())->toBe(['updated_at' => 'Dec 12', 'custom_attributes.due_date' => 'Overdue Dec 12', 'created_at' => 'Dec 12']);

    ($this->change)($this->tasksUrl, '/settings', ['showLabels' => false]);
    $this->travel(1)->day();
    $task->touch();
    expect($texts())->toBe(['updated_at' => 'Updated Dec 13', 'custom_attributes.due_date' => 'Overdue Dec 12', 'created_at' => 'Created Dec 12']);
});

it('shows the words of a task description as text and counts its checklist', function (string $description, array $expected): void {
    ($this->task)('Plan', 'To do', $description);

    $cells = (array) ($this->cards)($this->tasksUrl)['Plan']['cells'];

    expect(array_intersect_key($cells, array_flip(['description', 'checklist'])))->toEqual($expected);
})->with([
    'words and a half done checklist' => ['<p>Agenda</p><p>Venue</p>'.tasksBoardChecklistHtml(), ['description' => ['text' => 'Agenda Venue Call Bob Send quote'], 'checklist' => ['text' => '1/2', 'title' => '1 of 2 items done', 'done' => false]]],
    'a finished checklist' => [str_replace('data-checked="false"', 'data-checked="true"', tasksBoardChecklistHtml()), ['description' => ['text' => 'Call Bob Send quote'], 'checklist' => ['text' => '2/2', 'title' => '2 of 2 items done', 'done' => true]]],
    'markup typed as text' => ['<p>&lt;b&gt;literal&lt;/b&gt;</p>', ['description' => ['text' => '<b>literal</b>']]],
]);

it('neither offers nor shows the description and the checklist while the description attribute is off', function (): void {
    ($this->task)('Plan', 'To do', '<p>Plan the visit</p>'.tasksBoardChecklistHtml());
    $preference = rememberedBoard($this, CrmEntity::Task, new BoardStateData(cardAttributes: ['description', 'checklist', 'creator'], hideEmpty: false));
    $updatedAt = $preference->updated_at;
    WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'description')->forceFill(['active' => false])->save();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    $props = ($this->props)($this->tasksUrl);

    expect(array_column($props['board']['attributes'], 'key'))->toBe(['creator'])
        ->and(array_column($props['board']['addable'], 'key'))->not->toContain('description', 'checklist')->toContain('assignees')
        ->and(collect($props['cards']['cards'])->sole()['cells'])->not->toHaveKey('description')->not->toHaveKey('checklist')
        ->and($preference->refresh()->updated_at)->toEqual($updatedAt);
});

it('reads every attribute of the cards without a query per card', function (string $records): void {
    Storage::fake('local');
    $url = $records === 'opportunities' ? $this->url : $this->tasksUrl;
    $entity = $records === 'opportunities' ? CrmEntity::Opportunity : CrmEntity::Task;
    $keys = resolve(BoardCardAttributesQuery::class)->get($this->user, $this->workspace, $entity);
    rememberedBoard($this, $entity, new BoardStateData(cardAttributes: $keys));
    $card = fn (): Model => $records === 'opportunities'
        ? tap(opportunityInStage($this, 'Related deal', 'Prospecting', Company::factory()->recycle([$this->user, $this->workspace])->create()))->update(['contact_id' => People::factory()->recycle([$this->user, $this->workspace])->withAvatar()->create()->getKey(), 'creator_id' => $this->user->getKey()])
        : tap(($this->task)('Related task', 'To do', tasksBoardChecklistHtml()), fn (Task $task) => $task->assignees()->attach(($this->member)()));
    $queries = function () use ($url): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->props)($url);
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    };

    $card();
    $queries();
    $one = count($queries());
    foreach (range(1, 4) as $ignored) {
        $card();
    }
    $full = $queries();

    expect($full)->toHaveCount($one)
        ->and(implode("\n", $full))->toContain($records === 'opportunities' ? 'from "media"' : '"task_user"');
})->with(['opportunities', 'tasks']);

it('refuses a viewer a move with the words of the board and tells the page the cards are read only', function (): void {
    $deal = opportunityInStage($this, 'Figma', 'Prospecting');
    expect(($this->cards)($this->url)['Figma'])->toMatchArray(['canUpdate' => true, 'canDelete' => true]);
    $this->actingAs(($this->member)(WorkspaceRole::Viewer));

    ($this->change)($this->url, "/cards/{$deal->id}", ['column' => ($this->stageId)('Qualification')])->assertSessionHasErrors(['card' => __('filament/pages/boards.move_denied')]);

    expect(($this->value)($deal, $this->stageField))->toBe(($this->stageId)('Prospecting'))
        ->and(($this->cards)($this->url)['Figma'])->toMatchArray(['canUpdate' => false, 'canDelete' => false]);
});

it('refuses a move to a column of another workspace or to no column, with the words of the board', function (string $records, string $case): void {
    $field = $records === 'opportunities' ? $this->stageField : $this->statusField;
    $card = $records === 'opportunities' ? opportunityInStage($this, 'Figma', 'Prospecting') : ($this->task)('Figma');
    $column = $case === 'garbage' ? 'not-an-option' : stageIds(WorkspaceCustomAttribute::byCode(User::factory()->withWorkspace()->create()->currentWorkspace->id, $field->entity_type, $field->code))[1];

    ($this->change)($records === 'opportunities' ? $this->url : $this->tasksUrl, "/cards/{$card->id}", ['column' => $column])->assertSessionHasErrors(['card' => __('flowforge::flowforge.unknown_column')]);

    expect(($this->value)($card, $field))->toBe((string) $field->options->first()->getKey());
})->with(['opportunities', 'tasks'])->with(['another workspace', 'garbage']);

it('makes the columns from the priority and writes the priority alone when a card moves between them', function (): void {
    $high = (string) $this->priority->options->firstWhere('name', 'High')->getKey();
    $low = (string) $this->priority->options->firstWhere('name', 'Low')->getKey();
    $task = ($this->task)('Ship it');
    $task->saveCustomAttributeValue($this->priority, $high);

    ($this->change)($this->tasksUrl, '/field', ['field' => 'priority']);
    $props = ($this->props)($this->tasksUrl);
    expect(collect($props['board']['columns'])->where('shown', true)->pluck('id')->all())->toBe(stageIds($this->priority))
        ->and($props['cards']['lanes'][0]['cards'][$high])->toBe([$task->id])
        ->and(array_column($props['board']['fields'], 'key'))->toBe(['status', 'priority']);

    ($this->change)($this->tasksUrl, "/cards/{$task->id}", ['column' => $low])->assertSessionHasNoErrors();
    $created = ($this->createTask)('Low task', ['column' => $low])->assertCreated()->json('id');

    expect(($this->value)($task, $this->priority))->toBe($low)
        ->and(($this->value)($task, $this->statusField))->toBe(($this->statusId)('To do'))
        ->and(($this->value)(Task::query()->findOrFail($created), $this->priority))->toBe($low);
});

it('refuses columns made from a task attribute that is off, encrypted or has no options', function (string $case): void {
    $attribute = resolve(CreateCustomAttribute::class)->execute($this->user, ['name' => 'Tier', 'type' => 'select', 'entity_type' => 'task', 'options' => [['name' => 'Gold']]]);
    match ($case) {
        'off' => $attribute->forceFill(['active' => false])->save(),
        'encrypted' => $attribute->forceFill(['settings' => new CustomAttributeSettingsData(encrypted: true)])->save(),
        'no options' => $attribute->options()->delete(),
    };
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    ($this->change)($this->tasksUrl, '/field', ['field' => $attribute->code])->assertForbidden();

    expect(TablePreference::query()->count())->toBe(0);
})->with(['off', 'encrypted', 'no options']);

it('goes back to the status columns when the stored attribute is deleted', function (): void {
    $tier = resolve(CreateCustomAttribute::class)->execute($this->user, ['name' => 'Tier', 'type' => 'select', 'entity_type' => 'task', 'options' => [['name' => 'Gold']]]);
    rememberedBoard($this, CrmEntity::Task, new BoardStateData(columnField: $tier->code));
    resolve(DeleteCustomAttribute::class)->execute($this->user, $tier);

    expect(collect(($this->props)($this->tasksUrl)['board']['columns'])->where('shown', true)->pluck('id')->all())->toBe(stageIds($this->statusField))
        ->and(($this->stored)()->columnField)->toBe($tier->code);
});

it('keeps the order of the status columns and of the priority columns apart', function (): void {
    $statuses = stageIds($this->statusField);
    $priorities = stageIds($this->priority);

    ($this->change)($this->tasksUrl, '/columns/order', ['order' => array_reverse($statuses)]);
    ($this->change)($this->tasksUrl, '/field', ['field' => 'priority']);
    ($this->change)($this->tasksUrl, '/columns/order', ['order' => array_reverse($priorities)]);
    ($this->change)($this->tasksUrl, '/field', ['field' => 'status']);
    ($this->change)($this->tasksUrl, '/columns/order', ['order' => $statuses]);

    expect(($this->stored)()->orderStages($statuses))->toBe($statuses)
        ->and(($this->stored)()->orderStages($priorities))->toBe(array_reverse($priorities));
});

it('finds room between two cards of one priority that came from columns with the same position', function (): void {
    $high = (string) $this->priority->options->firstWhere('name', 'High')->getKey();
    [$first, $second, $third] = collect([['First', 'To do'], ['Second', 'Done'], ['Third', 'In progress']])->map(function (array $row) use ($high): Task {
        $task = ($this->task)(...$row);
        $task->saveCustomAttributeValue($this->priority, $high);

        return $task;
    })->all();
    Task::query()->whereKey([$first->id, $second->id])->update(['order_column' => 1000]);
    $third->forceFill(['order_column' => 3000])->saveQuietly();
    ($this->change)($this->tasksUrl, '/field', ['field' => 'priority']);
    $after = collect([$first, $second])->sortBy('id')->first();

    ($this->change)($this->tasksUrl, "/cards/{$third->id}", ['column' => $high, 'after' => $after->id])->assertSessionHasNoErrors();

    expect(Task::query()->whereKey([$first->id, $second->id, $third->id])->pluck('order_column')->unique())->toHaveCount(3);
});

it('adds a card with its assignees and tells each of them', function (): void {
    $assignee = ($this->member)(WorkspaceRole::Admin);
    $outsider = User::factory()->withWorkspace()->create();

    ($this->createTask)('Refused', ['column' => ($this->statusId)('To do'), 'assignee_ids' => [$outsider->id]])->assertJsonValidationErrors('assignee_ids.0');
    $id = ($this->createTask)('Prepare the renewal deck', ['column' => ($this->statusId)('To do'), 'assignee_ids' => [$assignee->id]])->assertCreated()->json('id');

    expect(Task::query()->findOrFail($id)->assignees->modelKeys())->toBe([$assignee->id])
        ->and($assignee->notifications()->sole()->type)->toBe(TaskAssignedNotification::class)
        ->and($outsider->notifications()->count())->toBe(0)
        ->and(Task::query()->where('title', 'Refused')->exists())->toBeFalse();
});

it('tells only the member a card is handed to and keeps its other assignees', function (): void {
    [$leaving, $joining, $staying] = [($this->member)(name: 'Ann'), ($this->member)(name: 'Ben'), ($this->member)(name: 'Cleo')];
    $task = ($this->task)('Write brief');
    $task->assignees()->attach([$leaving->id, $staying->id]);
    ($this->task)('Other')->assignees()->attach($joining);
    $lanes = ['state' => [...$this->state, 'grouping' => 'assignee']];

    ($this->change)($this->tasksUrl, "/cards/{$task->id}", [...$lanes, 'column' => BoardStateData::NO_VALUE_COLUMN, 'fromLane' => $leaving->id, 'toLane' => $joining->id])->assertSessionHasErrors('card');
    ($this->change)($this->tasksUrl, '/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);
    ($this->change)($this->tasksUrl, "/cards/{$task->id}", [...$lanes, 'column' => BoardStateData::NO_VALUE_COLUMN, 'fromLane' => $leaving->id, 'toLane' => $joining->id])->assertSessionHasNoErrors();

    expect($task->assignees()->pluck('users.id')->sort()->values()->all())->toBe(collect([$joining->id, $staying->id])->sort()->values()->all())
        ->and(($this->value)($task, $this->statusField))->toBeNull()
        ->and($joining->notifications()->count())->toBe(1)
        ->and($staying->notifications()->count())->toBe(0);

    ($this->change)($this->tasksUrl, "/cards/{$task->id}", [...$lanes, 'column' => BoardStateData::NO_VALUE_COLUMN, 'fromLane' => $joining->id, 'toLane' => 'none'])->assertSessionHasNoErrors();
    ($this->change)($this->tasksUrl, "/cards/{$task->id}", [...$lanes, 'column' => BoardStateData::NO_VALUE_COLUMN, 'fromLane' => $staying->id, 'toLane' => 'none'])->assertSessionHasNoErrors();
    expect($task->assignees()->exists())->toBeFalse();
});

it('keeps the assignees and the status of a card when only its title is edited, and tells only a newly added member', function (): void {
    [$kept, $added] = [($this->member)(name: 'Kept'), ($this->member)(name: 'Added')];
    $task = ($this->task)('Draft the proposal', 'In progress');
    $task->assignees()->attach($kept);
    $save = fn (array $assignees): TestResponse => $this->putJson("{$this->tasksUrl}/forms/task/{$task->id}", ['title' => 'Send the proposal', 'relations' => [], 'assignee_ids' => $assignees]);

    $save([$kept->id])->assertOk();
    expect($task->refresh()->title)->toBe('Send the proposal')
        ->and($task->assignees->modelKeys())->toBe([$kept->id])
        ->and(($this->value)($task, $this->statusField))->toBe(($this->statusId)('In progress'));

    $save([$kept->id, $added->id])->assertOk();
    expect($added->notifications()->count())->toBe(1)
        ->and($kept->notifications()->count())->toBe(0);
});

it('opens the board of a status attribute without options', function (): void {
    $this->statusField->options()->delete();
    resolve(WorkspaceCustomAttributes::class)->forget($this->workspace->getKey());

    $this->get($this->tasksUrl)->assertOk();
    $this->get("{$this->tasksUrl}/board")->assertSuccessful();
});
