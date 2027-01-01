<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Presenters\RecordOptions;
use App\Web\Records\Requests\RecordFormRequest;

mutates(RecordOptions::class, RecordForm::class, RecordFormRequest::class);

beforeEach(function (): void {
    $this->owner = User::factory()->create(['name' => 'Zoe Zimmer']);
    $this->workspace = Workspace::factory()->create(['user_id' => $this->owner->getKey()]);
    $this->member = User::factory()->create(['name' => 'Alice Anderson']);
    $this->workspace->users()->attach($this->member, ['role' => 'member']);
    $this->outsider = User::factory()->withWorkspace()->create(['name' => 'Aaron Outsider']);
    $this->url = route('app.tasks.index', $this->workspace);
});

function offeredAssignees(string $url): array
{
    return collect(test()->getJson("{$url}/forms/task")->assertOk()->json('fields'))->firstWhere('name', 'assignee_ids')['options'];
}

it('offers the acting user first and the other members by name', function (): void {
    $third = User::factory()->create(['name' => 'Bea Brown']);
    $this->workspace->users()->attach($third, ['role' => 'member']);
    $this->actingAs($this->owner);

    expect(array_column(offeredAssignees($this->url), 'id'))->toBe([$this->owner->id, $this->member->id, $third->id]);

    $this->actingAs($this->member);

    expect(array_column(offeredAssignees($this->url), 'id'))->toBe([$this->member->id, $third->id, $this->owner->id]);
});

it('includes the workspace owner, who holds no membership row, and leaves out users of another workspace', function (): void {
    $this->actingAs($this->member);

    $ids = array_column(offeredAssignees($this->url), 'id');

    expect($this->workspace->users()->whereKey($this->owner->getKey())->exists())->toBeFalse()
        ->and($ids)->toContain($this->owner->id)
        ->and($ids)->not->toContain($this->outsider->id);
});

it('labels the acting user with the you suffix and shows each member avatar', function (): void {
    $this->actingAs($this->owner);

    $options = offeredAssignees($this->url);

    expect(array_column($options, 'label'))->toBe([
        __('filament/panel.selects.member_self', ['name' => 'Zoe Zimmer']),
        'Alice Anderson',
    ])
        ->and($options[0]['image'])->toBe($this->owner->getFilamentAvatarUrl())
        ->and($options[0]['circular'])->toBeTrue();
});

it('refuses a user outside the workspace as an assignee', function (): void {
    $this->actingAs($this->owner);

    $this->postJson("{$this->url}/forms/task", ['title' => 'Call', 'relations' => [], 'assignee_ids' => [$this->outsider->id]])
        ->assertJsonValidationErrors('assignee_ids.0');
});
