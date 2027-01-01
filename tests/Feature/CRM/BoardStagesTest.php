<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\SetCustomAttributeOptions;
use App\Data\BoardStateData;
use App\Domain\Boards\Actions\AddBoardColumn;
use App\Domain\Boards\Actions\ChangeBoardColumn;
use App\Domain\Boards\Actions\DeleteBoardColumn;
use App\Enums\OptionColor;
use App\Enums\WorkspaceRole;
use App\Models\CustomAttributeOption;
use App\Models\Opportunity;
use App\Models\TablePreference;
use App\Models\User;
use App\Web\Boards\Controllers\BoardColumnController;
use App\Web\Boards\Support\BoardColumnRefusal;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Relaticle\CustomAttributes\Data\CustomAttributeOptionSettingsData;
use Relaticle\CustomAttributes\Enums\OptionCategory;
use Spatie\Activitylog\Models\Activity;
use Tests\Helpers\WorkspaceCustomAttribute;

mutates(AddBoardColumn::class, ChangeBoardColumn::class, DeleteBoardColumn::class, BoardColumnController::class, BoardColumnRefusal::class, SetCustomAttributeOptions::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.opportunities.index', $this->workspace);
    $this->tasksUrl = route('app.tasks.index', $this->workspace);
    $this->stageField = WorkspaceCustomAttribute::byCode($this->workspace->id, 'opportunity', 'stage')->load('options');
    $this->statusField = WorkspaceCustomAttribute::byCode($this->workspace->id, 'task', 'status')->load('options');
    $this->ids = stageIds($this->stageField);
    $this->state = ['columns' => [], 'sort' => null, 'rules' => [], 'deleted' => null, 'grouping' => null, 'perPage' => null, 'widths' => [], 'labels' => [], 'pinned' => []];
    $this->change = fn (string $path, array $data = [], string $method = 'put', ?string $url = null): TestResponse => $this->{$method}(($url ?? $this->url)."/board{$path}", ['state' => $this->state, ...$data]);
    $this->option = fn (string $id): ?CustomAttributeOption => CustomAttributeOption::query()->withoutGlobalScopes()->find($id);
    $this->columns = fn (?string $url = null): array => collect($this->get(($url ?? $this->url).'/board')->assertOk()->inertiaProps('board.columns'))->keyBy('id')->all();
    $this->question = fn (string $id, ?string $url = null): string => ($this->change)("/columns/{$id}/question", [], 'post', $url)->assertOk()->json('question');
    $this->member = function (WorkspaceRole $role): User {
        $member = User::factory()->create();
        $this->workspace->users()->attach($member, ['role' => $role->value]);
        $member->switchWorkspace($this->workspace);

        return $member;
    };
    $this->raceOptions = function (string $other): void {
        $armed = true;
        DB::listen(function (QueryExecuted $query) use (&$armed, $other): void {
            if ($armed && str_contains($query->sql, 'for no key update') && str_contains($query->sql, 'custom_attributes')) {
                $armed = false;
                DB::table('custom_attribute_options')->where('id', $other)->update(['name' => 'Raced']);
            }
        });
    };
});

it('renames a stage, trims the name, logs the change and keeps the order and the other stages', function (): void {
    $names = CustomAttributeOption::query()->withoutGlobalScopes()->whereIn('id', $this->ids)->pluck('name', 'id');

    ($this->change)("/columns/{$this->ids[2]}", ['name' => '  Discovery  '])->assertSessionHasNoErrors()->assertRedirect("{$this->url}/board");

    $after = CustomAttributeOption::query()->withoutGlobalScopes()->whereIn('id', $this->ids)->orderBy('sort_order')->pluck('name', 'id');
    expect($after->keys()->all())->toBe($this->ids)
        ->and($after[$this->ids[2]])->toBe('Discovery')
        ->and($after->except($this->ids[2])->all())->toBe($names->except($this->ids[2])->all())
        ->and(($this->columns)()[$this->ids[2]]['name'])->toBe('Discovery')
        ->and(Activity::withoutGlobalScopes()->where('subject_id', $this->ids[2])->where('event', 'updated')->exists())->toBeTrue();
});

it('refuses a blank or taken name for a stage and words a taken name as an add does', function (string $name): void {
    $before = ($this->option)($this->ids[1])->name;
    $asked = match ($name) {
        'taken' => ($this->option)($this->ids[0])->name,
        'taken in another case' => strtoupper(($this->option)($this->ids[0])->name),
        default => $name,
    };

    $response = ($this->change)("/columns/{$this->ids[1]}", ['name' => $asked])->assertSessionHasErrors($name === '   ' ? 'name' : 'column');

    if ($name !== '   ') {
        $response->assertSessionHasErrors(['column' => "A stage named \"{$asked}\" already exists."]);
    }
    expect(($this->option)($this->ids[1])->name)->toBe($before);
})->with(['blank' => '   ', 'taken' => 'taken', 'taken in another case' => 'taken in another case']);

it('refuses a rename, a color or confetti for the no stage column and an option the board does not show', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $gold = (string) $tier->options->first()->getKey();

    ($this->change)("/columns/{$gold}", ['name' => 'Platinum'])->assertNotFound();
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN, ['name' => 'Nothing'])->assertUnprocessable();
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN, ['celebrate' => true])->assertUnprocessable();

    expect(($this->option)($gold)->name)->toBe('Gold')
        ->and(($this->columns)()[BoardStateData::NO_VALUE_COLUMN])->toMatchArray(['celebrates' => false, 'canDelete' => false]);
});

it('sets a stage color from the palette and turns option colors on, also for the color it already stores', function (bool $alreadyStored): void {
    $id = $this->ids[1];
    if ($alreadyStored) {
        ($this->option)($id)->update(['settings' => ['color' => OptionColor::Blue->value]]);
    }
    $settings = $this->stageField->settings;
    $settings->enable_option_colors = false;
    $this->stageField->update(['settings' => $settings]);

    ($this->change)("/columns/{$id}", ['color' => OptionColor::Blue->value])->assertSessionHasNoErrors();

    expect(($this->option)($id)->settings->color)->toBe(OptionColor::Blue->value)
        ->and($this->stageField->refresh()->settings->enable_option_colors)->toBeTrue()
        ->and(($this->columns)()[$id]['swatch'])->toBe(OptionColor::Blue->value);
})->with(['a new color' => false, 'the stored color' => true]);

it('writes nothing when the color asked is the stored one in another case', function (): void {
    $id = $this->ids[1];
    $settings = $this->stageField->settings;
    $settings->enable_option_colors = true;
    $this->stageField->update(['settings' => $settings]);
    ($this->option)($id)->update(['settings' => ['color' => strtoupper(OptionColor::Red->value)]]);

    ($this->change)("/columns/{$id}", ['color' => OptionColor::Red->value])->assertSessionHasNoErrors();

    expect(($this->option)($id)->settings->color)->toBe(strtoupper(OptionColor::Red->value));
});

it('takes the name and the confetti a stage already has as done', function (): void {
    $id = $this->ids[1];
    $before = ($this->option)($id)->toArray();

    ($this->change)("/columns/{$id}", ['name' => $before['name'], 'was' => $before['name']])->assertSessionHasNoErrors();
    ($this->change)("/columns/{$id}", ['celebrate' => ($this->columns)()[$id]['celebrates']])->assertSessionHasNoErrors();

    expect(($this->option)($id)->toArray())->toBe($before);
});

it('refuses every change to the stages of a member or a viewer and offers them none', function (WorkspaceRole $role): void {
    $id = $this->ids[1];
    $before = ($this->option)($id)->toArray();
    $count = count($this->ids);
    $this->actingAs(($this->member)($role));

    ($this->change)("/columns/{$id}", ['name' => 'Forged'])->assertForbidden();
    ($this->change)("/columns/{$id}", ['color' => OptionColor::Red->value])->assertForbidden();
    ($this->change)("/columns/{$id}", ['celebrate' => true])->assertForbidden();
    ($this->change)('/columns', ['name' => 'Forged'], 'post')->assertForbidden();
    ($this->change)("/columns/{$id}", [], 'delete')->assertForbidden();

    expect(($this->option)($id)->toArray())->toBe($before)
        ->and(stageIds($this->stageField))->toHaveCount($count)
        ->and($this->get("{$this->url}/board")->inertiaProps('board.canEditColumns'))->toBeFalse();

    ($this->change)("/columns/{$id}/collapsed", ['collapsed' => true])->assertRedirect();
    ($this->change)("/columns/{$this->ids[2]}/shown", ['shown' => false])->assertRedirect();
    expect(TablePreference::query()->sole()->board_state)->collapsedColumns->toBe([$id])->hiddenColumns->toBe([$this->ids[2]]);
})->with([WorkspaceRole::Member, WorkspaceRole::Viewer]);

it('turns confetti on and off for the whole workspace and keeps it through a rename and a recolor', function (): void {
    $id = $this->ids[1];
    ($this->change)("/columns/{$id}", ['color' => OptionColor::Red->value]);

    ($this->change)("/columns/{$id}", ['celebrate' => true])->assertSessionHasNoErrors();
    expect(($this->option)($id)->settings)->celebrate->toBeTrue()->color->toBe(OptionColor::Red->value);

    $this->actingAs(($this->member)(WorkspaceRole::Member));
    expect(($this->columns)()[$id]['celebrates'])->toBeTrue();
    $this->actingAs($this->user);

    ($this->change)("/columns/{$id}", ['name' => 'Renamed stage']);
    ($this->change)("/columns/{$id}", ['color' => OptionColor::Blue->value]);
    expect(($this->option)($id))->name->toBe('Renamed stage')
        ->and(($this->option)($id)->settings)->color->toBe(OptionColor::Blue->value)->celebrate->toBeTrue();

    ($this->option)($id)->update(['settings' => new CustomAttributeOptionSettingsData(color: OptionColor::Green->value)]);
    expect(($this->option)($id)->settings)->color->toBe(OptionColor::Green->value)->celebrate->toBeTrue();

    ($this->change)("/columns/{$id}", ['celebrate' => false]);
    expect(($this->option)($id)->settings->celebrate)->toBeFalse()
        ->and(($this->columns)()[$id]['celebrates'])->toBeFalse();
});

it('logs nothing when confetti already has the asked state', function (): void {
    ($this->change)("/columns/{$this->ids[1]}", ['celebrate' => false]);

    expect(Activity::query()->where('subject_type', (new CustomAttributeOption)->getMorphClass())->count())->toBe(0);
});

it('calls a column a stage, a status or an option after what the board is made from', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold']);

    expect($this->get("{$this->url}/board")->inertiaProps('board.noun'))->toBe('stage')
        ->and($this->get("{$this->tasksUrl}/board")->inertiaProps('board.noun'))->toBe('status');

    ($this->change)('/field', ['field' => $tier->code]);
    ($this->change)('/columns', ['name' => 'gold'], 'post')->assertSessionHasErrors('column');
    expect($this->get("{$this->url}/board")->inertiaProps('board.noun'))->toBe('option');
    ($this->change)('/columns', ['name' => 'done'], 'post', $this->tasksUrl)->assertSessionHasErrors(['column' => 'A status named "done" already exists.']);
});

it('deletes a stage, clears its cards and logs each record', function (): void {
    $name = ($this->option)($this->ids[1])->name;
    $first = opportunityInStage($this, 'Acme renewal', $name);
    $second = opportunityInStage($this, 'Globex upsell', $name);
    $kept = opportunityInStage($this, 'Initech', ($this->option)($this->ids[0])->name);
    $logged = fn (): int => Activity::withoutGlobalScopes()->where('event', 'custom_attribute_changes')->whereIn('subject_id', [$first->getKey(), $second->getKey()])->count();
    $before = $logged();
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/shown', ['shown' => true]);

    ($this->change)("/columns/{$this->ids[1]}", [], 'delete')->assertSessionHasNoErrors();

    $value = fn (Opportunity $opportunity): ?string => $opportunity->customAttributeValues()->where('custom_attribute_id', $this->stageField->getKey())->value('string_value');
    $cards = $this->get("{$this->url}/board")->inertiaProps('cards');
    expect(($this->option)($this->ids[1]))->toBeNull()
        ->and(($this->columns)())->not->toHaveKey($this->ids[1])
        ->and($value($first))->toBeNull()
        ->and($value($kept))->toBe($this->ids[0])
        ->and($logged() - $before)->toBe(2)
        ->and($cards['lanes'][0]['cards'][BoardStateData::NO_VALUE_COLUMN])->toEqualCanonicalizing([$first->id, $second->id]);
});

it('words what a delete does to the live cards of the column', function (): void {
    $name = ($this->option)($this->ids[1])->name;
    opportunityInStage($this, 'Acme renewal', $name);
    opportunityInStage($this, 'Globex upsell', $name);
    opportunityInStage($this, 'Trashed', $name)->delete();
    opportunityInStage($this, 'Initech', ($this->option)($this->ids[0])->name);
    opportunityInStage($this, 'Trashed only', ($this->option)($this->ids[2])->name)->delete();
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    $gold = (string) $tier->options->firstWhere('name', 'Gold')->getKey();
    Opportunity::query()->where('name', 'Initech')->sole()->saveCustomAttributeValue($tier, $gold);
    taskInStatus((object) ['user' => $this->user, 'workspace' => $this->workspace, 'statusField' => $this->statusField], 'Acme brief', 'To do');

    expect(($this->question)($this->ids[1]))->toBe('2 opportunities will have no stage. They show in the No Stage column when it is on in View settings.')
        ->and(($this->question)($this->ids[0]))->toBe('1 opportunity will have no stage. It shows in the No Stage column when it is on in View settings.')
        ->and(($this->question)($this->ids[2]))->toBe('')
        ->and(($this->question)((string) $this->statusField->options->firstWhere('name', 'To do')->getKey(), $this->tasksUrl))->toBe('1 task will have no status. It shows in the No Status column when it is on in View settings.');

    ($this->change)("/columns/{$this->ids[1]}/question", [], 'post')->assertOk();
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN.'/question', [], 'post')->assertNotFound();
    ($this->change)('/field', ['field' => $tier->code]);
    expect(($this->question)($gold))->toBe('1 opportunity will have no option. It shows in the No Tier column when it is on in View settings.');
});

it('refuses to delete the no stage column, the only option, the last shown stage and the last completed status', function (): void {
    ($this->change)('/columns/'.BoardStateData::NO_VALUE_COLUMN, [], 'delete')->assertUnprocessable();

    foreach (array_slice($this->ids, 1) as $id) {
        ($this->change)("/columns/{$id}/shown", ['shown' => false]);
    }
    ($this->change)("/columns/{$this->ids[0]}", [], 'delete')->assertSessionHasErrors(['column' => __('filament/pages/boards.stage_menu.delete_last_visible', ['noun' => 'stage'])]);

    $tier = opportunitySelectField($this, 'Tier', ['Gold']);
    $gold = (string) $tier->options->first()->getKey();
    ($this->change)('/field', ['field' => $tier->code]);
    ($this->change)("/columns/{$gold}", [], 'delete')->assertSessionHasErrors(['column' => __('filament/pages/boards.stage_menu.delete_only', ['noun' => 'option'])]);

    $done = (string) $this->statusField->options->firstWhere('name', 'Done')->getKey();
    $todo = (string) $this->statusField->options->firstWhere('name', 'To do')->getKey();
    $statuses = ($this->columns)($this->tasksUrl);
    ($this->change)("/columns/{$done}", [], 'delete', $this->tasksUrl)->assertSessionHasErrors('column');

    expect(($this->option)($this->ids[0]))->not->toBeNull()
        ->and(($this->option)($gold))->not->toBeNull()
        ->and(($this->option)($done))->not->toBeNull()
        ->and($statuses[$done]['canDelete'])->toBeFalse()
        ->and($statuses[$todo]['canDelete'])->toBeTrue();
});

it('keeps the stored board harmless when a collapsed, hidden and reordered stage is deleted', function (): void {
    ($this->change)("/columns/{$this->ids[1]}/collapsed", ['collapsed' => true]);
    ($this->change)("/columns/{$this->ids[2]}/shown", ['shown' => false]);
    ($this->change)('/columns/order', ['order' => array_reverse($this->ids)]);

    ($this->change)("/columns/{$this->ids[1]}", [], 'delete')->assertSessionHasNoErrors();
    ($this->change)("/columns/{$this->ids[2]}", [], 'delete')->assertSessionHasNoErrors();

    $columns = collect(($this->columns)())->where('shown', true);
    expect($columns->keys()->all())->not->toContain($this->ids[1], $this->ids[2])
        ->and($columns->where('collapsed', true)->all())->toBe([]);

    ($this->change)("/columns/{$this->ids[1]}/collapsed", ['collapsed' => true])->assertForbidden();
    $this->get("{$this->url}/board")->assertOk();
});

it('deletes a stage holding more cards than the assistant may move', function (): void {
    config(['chat.max_option_value_moves' => 1]);
    $name = ($this->option)($this->ids[1])->name;
    opportunityInStage($this, 'Acme renewal', $name);
    opportunityInStage($this, 'Globex upsell', $name);

    ($this->change)("/columns/{$this->ids[1]}", [], 'delete')->assertSessionHasNoErrors();

    expect(($this->option)($this->ids[1]))->toBeNull();
});

it('asks the member to reload when the stages change under a write', function (string $write): void {
    ($this->raceOptions)($this->ids[0]);

    $response = match ($write) {
        'delete' => ($this->change)("/columns/{$this->ids[1]}", [], 'delete'),
        'rename' => ($this->change)("/columns/{$this->ids[1]}", ['name' => 'Discovery']),
        'color' => ($this->change)("/columns/{$this->ids[1]}", ['color' => OptionColor::Red->value]),
        'add' => ($this->change)('/columns', ['name' => 'Negotiation'], 'post'),
    };

    $response->assertSessionHasErrors(['column' => __('filament/pages/boards.stage_menu.changed', ['noun' => 'stage'])]);
    expect(($this->option)($this->ids[1]))->not->toBeNull()
        ->and(($this->option)($this->ids[1])->name)->not->toBe('Discovery')
        ->and(CustomAttributeOption::query()->withoutGlobalScopes()->where('name', 'Negotiation')->exists())->toBeFalse();
})->with(['delete', 'rename', 'color', 'add']);

it('adds a gray stage after the last one, also after the member reordered the stages', function (): void {
    ($this->change)('/columns/order', ['order' => array_reverse($this->ids)]);

    ($this->change)('/columns', ['name' => '  Negotiation  '], 'post')->assertSessionHasNoErrors();

    $added = array_values(array_diff(stageIds($this->stageField), $this->ids));
    expect($added)->toHaveCount(1)
        ->and(($this->option)($added[0]))->name->toBe('Negotiation')
        ->and(($this->option)($added[0])->settings->color)->toBe(OptionColor::Gray->value)
        ->and(stageIds($this->stageField))->toBe([...$this->ids, $added[0]])
        ->and(collect(($this->columns)())->where('shown', true)->keys()->all())->toBe([...array_reverse($this->ids), $added[0]]);
});

it('refuses a blank or taken name for a new stage', function (string $name): void {
    $asked = $name === 'taken' ? strtoupper(($this->option)($this->ids[0])->name) : '   ';

    ($this->change)('/columns', ['name' => $asked], 'post')->assertSessionHasErrors($name === 'taken' ? 'column' : 'name');

    expect(stageIds($this->stageField))->toHaveCount(count($this->ids));
})->with(['taken', 'blank']);

it('adds an option to another attribute in gray and leaves its option colors off', function (): void {
    $tier = opportunitySelectField($this, 'Tier', ['Gold', 'Silver']);
    ($this->change)('/field', ['field' => $tier->code]);

    ($this->change)('/columns', ['name' => 'Bronze'], 'post')->assertSessionHasNoErrors();

    $bronze = CustomAttributeOption::query()->withoutGlobalScopes()->where('custom_attribute_id', $tier->getKey())->where('name', 'Bronze')->sole();
    expect(CustomAttributeOption::query()->withoutGlobalScopes()->where('custom_attribute_id', $tier->getKey())->orderBy('sort_order')->pluck('name')->all())->toBe(['Gold', 'Silver', 'Bronze'])
        ->and($bronze->settings->color)->toBe(OptionColor::Gray->value)
        ->and($tier->refresh()->settings->enable_option_colors ?? false)->toBeFalse();
});

it('renames the Done status without losing its completed category', function (): void {
    $done = (string) $this->statusField->options->firstWhere('name', 'Done')->getKey();
    $todo = (string) $this->statusField->options->firstWhere('name', 'To do')->getKey();

    ($this->change)("/columns/{$done}", ['name' => 'Finished'], url: $this->tasksUrl)->assertSessionHasNoErrors();
    ($this->change)("/columns/{$todo}", ['name' => 'FINISHED'], url: $this->tasksUrl)->assertSessionHasErrors(['column' => 'A status named "FINISHED" already exists.']);
    ($this->change)("/columns/{$done}", ['celebrate' => true], url: $this->tasksUrl)->assertSessionHasNoErrors();

    expect(($this->option)($done))->name->toBe('Finished')
        ->and(($this->option)($done)->settings)->category->toBe(OptionCategory::Completed)->celebrate->toBeTrue()
        ->and(($this->option)($todo)->name)->toBe('To do');
});
