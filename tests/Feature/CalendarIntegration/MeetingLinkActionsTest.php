<?php

declare(strict_types=1);

use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\MeetingsRelationManager;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Relaticle\EmailIntegration\Http\Controllers\RecordMeetingController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;

mutates(RecordMeetingController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;

    $this->account = ConnectedAccount::withoutEvents(
        fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
        ])
    );
});

it('links a meeting to a company via the modal action', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);
    $company = Company::factory()->for($this->workspace)->create();

    livewire(MeetingsRelationManager::class, ['ownerRecord' => $person, 'pageClass' => ViewPeople::class])
        ->callAction(TestAction::make('linkToRecord')->table($meeting), [
            'target_type' => 'Company',
            'target_id' => $company->getKey(),
        ])
        ->assertNotified();

    expect($meeting->fresh()?->companies()->count())->toBe(1);
});

it('unlinks a meeting from the owner record via the modal action', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    livewire(MeetingsRelationManager::class, ['ownerRecord' => $person, 'pageClass' => ViewPeople::class])
        ->callAction(TestAction::make('unlinkFromRecord')->table($meeting))
        ->assertNotified();

    expect($meeting->fresh()?->people()->count())->toBe(0);
});

it('hides link and unlink from a viewer who cannot update records', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    $viewer = User::factory()->create();
    $viewer->workspaces()->attach($this->workspace, ['role' => 'viewer']);
    $viewer->forceFill(['current_workspace_id' => $this->workspace->id])->save();
    $this->actingAs($viewer->fresh());

    livewire(MeetingsRelationManager::class, ['ownerRecord' => $person, 'pageClass' => ViewPeople::class])
        ->assertActionHidden(TestAction::make('linkToRecord')->table($meeting))
        ->assertActionHidden(TestAction::make('unlinkFromRecord')->table($meeting));
});
