<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Task;
use App\Models\User;

pest()->group('webkit');

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner']);
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
});

it('starts the next page of a list at its top', function (): void {
    Company::factory()->count(60)->recycle([$this->user, $this->workspace])->create();
    $top = "document.querySelector('[data-table-box]').scrollTop";

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1280, 600)->assertVisible(byRole('button', 'Next'))->wait(0.5);
    $page->script("document.querySelector('[data-table-box]').scrollTo(0, 9999)");

    expect($page->script($top))->toBeGreaterThan(0);

    $page->click(byRole('button', 'Next'))
        ->assertQueryStringHas('page', '2')
        ->assertScript($top, 0)
        ->assertNoJavaScriptErrors();
});

it('keeps the assignees of a task on one row and shows the rest from the count', function (): void {
    $members = User::factory()->count(5)->sequence(fn ($sequence): array => ['name' => "Maximilian Montgomery {$sequence->index}"])->create();
    $this->workspace->users()->attach($members, ['role' => 'member']);
    $task = Task::factory()->recycle([$this->user, $this->workspace])->create(['title' => 'Send the proposal']);
    $task->assignees()->attach($members);
    $chips = "[...document.querySelectorAll('#field-assignee_ids ~ div li')].filter((chip) => chip.checkVisibility({ visibilityProperty: true })).length";
    $height = "document.querySelector('#field-assignee_ids').offsetHeight";

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/tasks?task={$task->getKey()}", 1280, 800)
        ->assertVisible('#field-assignee_ids')
        ->assertScript($chips, 1)
        ->assertScript("{$height} === document.querySelector('#field-title').offsetHeight", true);

    $page->click(byRole('button', 'Show 4 more'))
        ->assertScript($chips, 5)
        ->assertNoJavaScriptErrors();
});

it('puts the details beside the record again when the window grows', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $isBeside = "document.querySelector('[role=tablist]').getBoundingClientRect().left > 500";

    visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$company->getKey()}", 1440, 900)
        ->assertVisible(byRole('tab', 'Overview'))
        ->assertScript($isBeside, true)
        ->resize(820, 900)
        ->wait(0.3)
        ->assertScript($isBeside, false)
        ->resize(1440, 900)
        ->wait(0.3)
        ->assertScript($isBeside, true)
        ->assertNoJavaScriptErrors();
});
