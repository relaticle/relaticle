<?php

declare(strict_types=1);

use App\Domain\Workspaces\Queries\AuditTrailQuery;
use App\Domain\Workspaces\Support\AuditedRecords;
use App\Domain\Workspaces\Support\AuditLabels;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Filament\Pages\Workspace\ActivityLog;
use App\Models\ActivityLog\Activity;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use App\Web\Workspaces\Controllers\ActivityController;
use App\Web\Workspaces\Presenters\ActivityRow;
use App\Web\Workspaces\Requests\ActivityRequest;
use App\Web\Workspaces\ViewModels\ActivityViewModel;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;

mutates(
    ActivityController::class,
    ActivityRequest::class,
    ActivityRow::class,
    ActivityViewModel::class,
    AuditedRecords::class,
    AuditLabels::class,
    AuditTrailQuery::class,
);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');

    $this->foreign = User::factory()->withWorkspace()->create();
    $this->actingAs($this->foreign);
    Filament::setTenant($this->foreign->currentWorkspace);
    Company::factory()->for($this->foreign->currentWorkspace)->create(['name' => 'Foreign Holdings']);
    $this->theirs = Activity::withoutGlobalScopes()->where('workspace_id', $this->foreign->currentWorkspace->getKey())->latest('id')->firstOrFail();

    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Ada Owner', 'timezone' => 'America/New_York']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
    Filament::setTenant($this->workspace);
    $this->company = Company::factory()->for($this->workspace)->create(['name' => 'Lumen Robotics']);
    $this->task = Task::factory()->for($this->workspace)->create(['title' => 'Call the plant']);
    Activity::withoutGlobalScopes()->where('workspace_id', $this->workspace->getKey())->delete();

    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->page = "/app/{$this->workspace->slug}/workspace/activity";

    $this->rows = fn (string $query = ''): Collection => collect($this->get($this->page.$query)->assertOk()->inertiaProps('list.data'));
    $this->records = fn (string $query): array => ($this->rows)($query)->pluck('record')->all();
});

it('says who did what to which record, by which way and when, in the zone of the reader', function (): void {
    $this->company->update(['name' => 'Lumen Machines']);
    $this->task->delete();
    $this->travel(5)->minutes();

    expect(($this->rows)()->map(fn (array $row): array => [$row['who'], $row['event']['label'], $row['event']['tone'], $row['type']['label'], $row['record'], $row['source']['label'], $row['when']['full']])->all())->toBe([
        ['Ada Owner', 'Deleted', 'danger', 'Task', 'Call the plant', 'Web Interface', 'Nov 13, 2026 5:00 AM'],
        ['Ada Owner', 'Updated', 'gray', 'Company', 'Lumen Machines', 'Web Interface', 'Nov 13, 2026 5:00 AM'],
    ]);
});

it('links a record that still exists, also one in the bin, and names one that is gone', function (): void {
    $gone = Company::factory()->for($this->workspace)->create(['name' => 'Vanished Corp']);
    $gone->delete();
    $gone->forceDelete();
    $this->company->delete();

    $rows = ($this->rows)()->keyBy('record');

    expect($rows['Lumen Robotics']['url'])->toEndWith("/companies/{$this->company->getKey()}")
        ->and($rows['Lumen Robotics']['isGone'])->toBeFalse()
        ->and($rows['Vanished Corp']['url'])->toBeNull()
        ->and($rows['Vanished Corp']['isGone'])->toBeTrue();
});

it('shows the first change in the row and every change in the window', function (): void {
    $long = str_repeat('A long story. ', 15);
    $this->company->update(['name' => 'Lumen Machines', 'account_owner_id' => null]);
    $this->task->update(['title' => $long]);

    [$task, $company] = ($this->rows)()->all();

    expect($company['change']['old'])->not->toBe('')
        ->and(mb_strlen((string) $task['change']['new']))->toBeLessThan(70)
        ->and($task['hasMore'])->toBeTrue();

    $changes = $this->getJson("/app/{$this->workspace->slug}/frame/workspace/activity/{$task['id']}")->assertOk()->json();

    expect($changes[0]['full']['new'])->toBe(trim($long))->and($changes[0]['full']['old'])->toBe('Call the plant');
});

it('narrows the list by the words the old page wrote into an address', function (): void {
    $member = User::factory()->create(['name' => 'Bo Admin']);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Admin->value]);
    $member->switchWorkspace($this->workspace);

    $this->company->update(['name' => 'Lumen Machines']);
    $this->travel(1)->minutes();
    $this->actingAs($member);
    CurrentSource::during(CreationSource::MCP, fn (): ?bool => $this->task->delete());

    expect(($this->records)('?filters[event][value]=deleted'))->toBe(['Call the plant'])
        ->and(($this->records)('?filters[subject_type][value]=company'))->toBe(['Lumen Machines'])
        ->and(($this->records)("?filters[causer][value]={$member->id}"))->toBe(['Call the plant'])
        ->and(($this->records)('?filters[source][value]=web'))->toBe(['Lumen Machines'])
        ->and(($this->records)('?filters[event][value]=deleted&filters[subject_type][value]=company'))->toBe([])
        ->and(($this->records)('?search=MACHINES'))->toBe(['Lumen Machines'])
        ->and(($this->records)('?search=%25'))->toBe([])
        ->and(($this->records)('?sort=created_at:asc'))->toBe(['Lumen Machines', 'Call the plant'])
        ->and(($this->records)('?sort=created_at:desc'))->toBe(['Call the plant', 'Lumen Machines']);
});

it('begins and ends a day where the reader is', function (): void {
    // 23:30 on the 12th and 00:30 on the 13th in New York.
    foreach (['2026-11-13 04:30:00' => 'Late', '2026-11-13 05:30:00' => 'Early'] as $moment => $name) {
        $this->travelTo($moment);
        $this->company->update(['name' => $name]);
    }

    expect(($this->records)('?filters[created_at][from]=2026-11-13'))->toBe(['Early'])
        ->and(($this->records)('?filters[created_at][until]=2026-11-12'))->toBe(['Late'])
        ->and(($this->records)('?filters[created_at][from]=2026-11-12&filters[created_at][until]=2026-11-13'))->toBe(['Early', 'Late']);
});

it('leaves out what an address asks and nobody knows', function (string $query): void {
    $this->company->update(['name' => 'Lumen Machines']);

    expect(($this->records)($query))->toBe(['Lumen Machines']);
})->with([
    '?filters[event][value]=nonsense',
    '?filters[subject_type][value]=user',
    '?filters[source][value]=nonsense',
    '?filters[created_at][from]=2026-13-45',
    '?filters[event][value][]=deleted',
    '?filters=x',
    '?sort=description:asc',
]);

it('splits a long trail into pages', function (): void {
    foreach (range(1, 27) as $number) {
        $this->travel(1)->minutes();
        $this->company->update(['name' => "Name {$number}"]);
    }

    $this->get("{$this->page}?page=2")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.total', 27)->where('list.lastPage', 2)->has('list.data', 2)->where('list.data.1.record', 'Name 1'));
});

it('shows nothing of another workspace', function (): void {
    $this->company->update(['name' => 'Lumen Machines']);

    expect(($this->records)(''))->toBe(['Lumen Machines'])
        ->and(($this->records)('?search=Foreign'))->toBe([])
        ->and(array_column($this->get($this->page)->inertiaProps('choices.causer'), 'label'))->toBe(['Ada Owner']);
    $this->getJson("/app/{$this->workspace->slug}/frame/workspace/activity/{$this->theirs->id}")->assertNotFound();
});

it('opens for an admin and stays shut for a member and a viewer', function (WorkspaceRole $role, bool $isOpen): void {
    $this->company->update(['name' => 'Lumen Machines']);
    $id = Activity::withoutGlobalScopes()->where('workspace_id', $this->workspace->getKey())->max('id');
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => $role->value]);
    $member->switchWorkspace($this->workspace);
    $this->actingAs($member);

    $status = $isOpen ? 200 : 403;
    $this->get($this->page)->assertStatus($status);
    $this->getJson("/app/{$this->workspace->slug}/frame/workspace/activity/{$id}")->assertStatus($status);
})->with([
    [WorkspaceRole::Admin, true],
    [WorkspaceRole::Member, false],
    [WorkspaceRole::Viewer, false],
]);

it('keeps the page from a stranger, a guest and a workspace that is not on React', function (): void {
    config()->set('relaticle.features.react_pages', []);
    $this->get($this->page)->assertOk()->assertSeeLivewire(ActivityLog::class);

    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->foreign)->get($this->page)->assertNotFound();

    auth()->logout();
    $this->get($this->page)->assertRedirect(Filament::getPanel('app')->getLoginUrl());
});
