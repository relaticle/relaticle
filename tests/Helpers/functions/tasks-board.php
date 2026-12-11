<?php

declare(strict_types=1);

use App\Data\BoardStateData;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\SavedViewType;
use App\Filament\Resources\TaskResource\Pages\TasksBoard;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\SavedView;
use App\Models\TablePreference;
use App\Models\Task;
use Illuminate\Support\Once;
use Livewire\Features\SupportTesting\Testable;

function tasksBoardChecklistHtml(): string
{
    return '<ul data-type="taskList">'
        .'<li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Call Bob</p></div></li>'
        .'<li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Send quote</p></div></li>'
        .'</ul>';
}

function tasksBoardCardWithDescription(mixed $test, string $description): Task
{
    $descriptionField = CustomAttribute::query()
        ->forEntity(Task::class)
        ->where('code', TaskField::DESCRIPTION)
        ->first();

    $task = Task::factory()->recycle([$test->user, $test->workspace])->create();
    $task->saveCustomAttributeValue($test->statusField, $test->statusField->options->firstWhere('name', 'To do')->getKey());
    $task->saveCustomAttributeValue($descriptionField, $description);

    return $task;
}

function taskInStatus(object $test, string $title, string $status): Task
{
    $task = Task::factory()->recycle([$test->user, $test->workspace])->create(['title' => $title]);
    $task->saveCustomAttributeValue($test->statusField, $test->statusField->options->firstWhere('name', $status)->getKey());

    return $task;
}

/**
 * @return list<string>
 */
function statusIds(CustomAttribute $field): array
{
    return CustomAttributeOption::query()->withoutGlobalScopes()->where('custom_attribute_id', $field->getKey())->orderBy('sort_order')->pluck('id')->map(strval(...))->all();
}

function freshTasksBoard(): Testable
{
    Once::flush();

    return livewire(TasksBoard::class);
}

function rememberedTaskBoard(object $test, BoardStateData $state): TablePreference
{
    return TablePreference::factory()->create([
        'user_id' => $test->user->getKey(),
        'workspace_id' => $test->workspace->getKey(),
        'entity' => CrmEntity::Task,
        'board_state' => $state,
    ]);
}

function taskBoardView(object $test, array $state = []): SavedView
{
    return SavedView::factory()->for($test->user)->for($test->workspace)->create([
        'entity' => CrmEntity::Task,
        'type' => SavedViewType::Board,
        'state' => new BoardStateData(...$state),
    ]);
}
