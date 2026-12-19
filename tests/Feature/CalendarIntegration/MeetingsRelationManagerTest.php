<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\PeopleField;
use App\Filament\Resources\CompanyResource\Pages\ViewCompany;
use App\Filament\Resources\OpportunityResource\Pages\ViewOpportunity;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\MeetingsRelationManager;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\Locales;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Filament\Infolists\MeetingDetailInfolist;
use Relaticle\EmailIntegration\Filament\RelationManagers\BaseMeetingsRelationManager;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\MeetingParticipantStackPresenter;

mutates(MeetingsRelationManager::class, BaseMeetingsRelationManager::class, EmailVisibilityService::class, MeetingDetailInfolist::class, MeetingParticipantStackPresenter::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $this->account = ConnectedAccount::withoutEvents(
        fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->user->id,
        ])
    );
});

it('shows meetings linked to this person only', function (): void {
    $person = People::factory()->for($this->workspace)->create();

    $linked = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $linked->people()->attach($person, ['link_source' => 'manual']);

    $other = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);

    livewire(MeetingsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->loadTable()
        ->assertCanSeeTableRecords([$linked])
        ->assertCanNotSeeTableRecords([$other]);
});

it('labels the status column in the user language', function (): void {
    Locales::apply('fr');
    $person = People::factory()->for($this->workspace)->create();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    livewire(MeetingsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])->assertTableColumnExists('status', fn (TextColumn $column): bool => $column->getLabel() === 'Statut');
});

it('can render the meetings relation manager', function (): void {
    $person = People::factory()->for($this->workspace)->create();

    livewire(MeetingsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->loadTable()
        ->assertOk();
});

it('names meetings in the empty state heading', function (): void {
    $person = People::factory()->for($this->workspace)->create();

    livewire(MeetingsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->loadTable()
        ->assertSee('No meetings')
        ->assertDontSee('No :model');
});

it('shows one copy per occurrence and prefers the viewers calendar', function (string $type): void {
    [$person, $manager, $page] = match ($type) {
        'company' => [Company::factory()->for($this->workspace)->create(), App\Filament\Resources\CompanyResource\RelationManagers\MeetingsRelationManager::class, ViewCompany::class],
        'opportunity' => [Opportunity::factory()->for($this->workspace)->create(), App\Filament\Resources\OpportunityResource\RelationManagers\MeetingsRelationManager::class, ViewOpportunity::class],
        default => [People::factory()->for($this->workspace)->create(), MeetingsRelationManager::class, ViewPeople::class],
    };
    $teammate = User::factory()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $starts = now()->startOfHour();
    $otherCopy = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $otherAccount->id,
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts,
    ]);
    $ownCopy = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts,
    ]);
    $nextWeek = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'ical_uid' => 'weekly@example.test',
        'starts_at' => $starts->addWeek(),
    ]);
    foreach ([$otherCopy, $ownCopy, $nextWeek] as $meeting) {
        $person->meetings()->attach($meeting, ['link_source' => 'manual']);
    }

    livewire($manager, ['ownerRecord' => $person, 'pageClass' => $page])
        ->loadTable()
        ->assertCanSeeTableRecords([$ownCopy, $nextWeek])
        ->assertCanNotSeeTableRecords([$otherCopy])
        ->assertCountTableRecords(2);
})->with(['person', 'company', 'opportunity']);

it('does not merge meetings without a shared calendar identity', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $meetings = Meeting::factory()->count(2)->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Same title and time',
        'starts_at' => now()->startOfHour(),
        'ical_uid' => null,
    ]);
    $person->meetings()->attach($meetings->modelKeys(), ['link_source' => 'manual']);

    livewire(MeetingsRelationManager::class, ['ownerRecord' => $person, 'pageClass' => ViewPeople::class])
        ->loadTable()
        ->assertCanSeeTableRecords($meetings)
        ->assertCountTableRecords(2);
});

it('does not let a hidden or unrelated copy suppress a linked visible meeting', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $teammate = User::factory()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $attributes = ['workspace_id' => $this->workspace->id, 'ical_uid' => 'same@example.test', 'starts_at' => now()->startOfHour()];
    $hidden = Meeting::factory()->create([...$attributes, 'connected_account_id' => $this->account->id, 'organizer_email' => 'hidden@example.test']);
    $unrelated = Meeting::factory()->create([...$attributes, 'connected_account_id' => $this->account->id]);
    $visible = Meeting::factory()->create([...$attributes, 'connected_account_id' => $otherAccount->id]);
    $person->meetings()->attach([$hidden->id, $visible->id], ['link_source' => 'manual']);
    EmailBlocklist::factory()->email('hidden@example.test')->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->id,
    ]);

    livewire(MeetingsRelationManager::class, ['ownerRecord' => $person, 'pageClass' => ViewPeople::class])
        ->loadTable()
        ->assertCanSeeTableRecords([$visible])
        ->assertCanNotSeeTableRecords([$hidden, $unrelated])
        ->assertCountTableRecords(1);
});

it('shows the viewers response on a teammates linked copy', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $teammate = User::factory()->create();
    $otherAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $teammate->id,
    ]));
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $otherAccount->id,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'email_address' => $this->account->email_address,
        'response_status' => AttendeeResponseStatus::DECLINED,
    ]);

    livewire(MeetingsRelationManager::class, ['ownerRecord' => $person, 'pageClass' => ViewPeople::class])
        ->loadTable()
        ->assertTableColumnStateSet('response_status', AttendeeResponseStatus::DECLINED, $meeting);
});

it('hides meetings on a protected person', function (): void {
    $person = People::factory()->for($this->workspace)->create();

    $emailsField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->workspace->id)
        ->where('entity_type', 'people')
        ->where('code', PeopleField::EMAILS->value)
        ->firstOrFail();

    $person->saveCustomAttributeValue($emailsField, [$this->user->email], $this->workspace);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Hidden on the protected record',
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    livewire(MeetingsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->loadTable()
        ->assertSee(__('filament/pages/record-emails.protected.heading'))
        ->assertCanNotSeeTableRecords([$meeting]);
});

it('shows attendee avatars and overflow in the attendees column', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Stacked Attendees Meeting',
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);

    foreach (['Alice Alpha', 'Bob Beta', 'Carol Gamma', 'Dave Delta'] as $name) {
        MeetingAttendee::factory()->create([
            'meeting_id' => $meeting->id,
            'name' => $name,
            'email_address' => mb_strtolower(str_replace(' ', '.', $name)).'@example.test',
        ]);
    }

    livewire(MeetingsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->loadTable()
        ->assertSee('person-silhouette', escape: false)
        ->assertSee(__('filament/pages/dashboard.meetings.more_participants', ['count' => 1]));
});

it('shows the shared meeting detail in the relation manager view modal', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $starts = now()->startOfHour();
    $meeting = Meeting::factory()->create([
        'workspace_id' => $this->workspace->id,
        'connected_account_id' => $this->account->id,
        'title' => 'Shared Detail Meeting',
        'starts_at' => $starts,
        'ends_at' => $starts->copy()->addHour(),
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);
    $meeting->people()->attach($person, ['link_source' => 'manual']);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->id,
        'name' => 'Host Person',
        'is_organizer' => true,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    livewire(MeetingsRelationManager::class, [
        'ownerRecord' => $person,
        'pageClass' => ViewPeople::class,
    ])
        ->loadTable()
        ->mountAction(TestAction::make('view')->table($meeting))
        ->assertMountedActionModalSee('Shared Detail Meeting')
        ->assertMountedActionModalSee('Host Person')
        ->assertMountedActionModalSee(__('filament/resources/meeting.attendees.host'))
        ->assertMountedActionModalSee($person->name);
});
