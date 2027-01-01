<?php

declare(strict_types=1);

use App\Domain\Records\Queries\RecordsQuery;
use App\Models\Company;
use App\Models\User;
use App\Web\Records\Controllers\RecordActivityController;
use App\Web\Records\Presenters\RecordActivity;

mutates(RecordActivityController::class, RecordActivity::class, RecordsQuery::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    $this->company = Company::factory()->for($this->workspace)->create(['name' => 'Trashed Timeline Co']);
    $this->company->update(['name' => 'Renamed Before Deletion']);
    $this->company->delete();
});

it('opens the page of a trashed company', function (): void {
    $this->get(route('app.companies.view', ['workspace' => $this->workspace, 'record' => $this->company]))->assertOk();
});

it('lists the timeline of a trashed company', function (): void {
    $entries = $this->getJson(route('app.records.activity', ['workspace' => $this->workspace, 'records' => 'companies', 'record' => $this->company]))
        ->assertOk()
        ->collect('groups')
        ->flatMap(fn (array $group): array => $group['entries']);

    expect($entries)->not->toBeEmpty();
});
