<?php

declare(strict_types=1);

use App\Models\Task;

function tasksBoardChecklistHtml(): string
{
    return '<ul data-type="taskList">'
        .'<li data-checked="true" data-type="taskItem"><label><input type="checkbox" checked="checked"><span></span></label><div><p>Call Bob</p></div></li>'
        .'<li data-checked="false" data-type="taskItem"><label><input type="checkbox"><span></span></label><div><p>Send quote</p></div></li>'
        .'</ul>';
}

function taskInStatus(object $test, string $title, string $status): Task
{
    $task = Task::factory()->recycle([$test->user, $test->workspace])->create(['title' => $title]);
    $task->saveCustomAttributeValue($test->statusField, $test->statusField->options->firstWhere('name', $status)->getKey());

    return $task;
}
