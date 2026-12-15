<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Relaticle\EmailIntegration\Actions\LinkMeetingAction;
use Relaticle\EmailIntegration\Enums\AttendeeResponseStatus;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Models\MeetingAttendee;
use Relaticle\EmailIntegration\Models\PublicEmailDomain;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Support\PersonEmailMatcher;

mutates(LinkMeetingAction::class);
mutates(PersonEmailMatcher::class);

function savePersonEmail(People $person, string $email): void
{
    $field = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('code', 'emails')
        ->where('entity_type', 'people')
        ->where('tenant_id', $person->workspace_id)
        ->first();

    if ($field) {
        $person->saveCustomAttributeValue($field, [$email], $person->workspace);
    }
}

it('matches an existing person when the stored address differs only by case', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update(['contact_creation_mode' => ContactCreationMode::None]);

    $person = People::factory()->for($team)->create();
    savePersonEmail($person, 'Guest@Acme.COM');

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'guest@acme.com',
        'is_self' => false,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    $emailField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('code', 'emails')
        ->where('entity_type', 'people')
        ->where('tenant_id', $team->id)
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom attribute seeded for this team.');
    }

    expect($meeting->people()->count())->toBe(1)
        ->and($meeting->people()->first()?->is($person))->toBeTrue();
});

it('matches an existing person by email custom-attribute value', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update(['contact_creation_mode' => ContactCreationMode::None]);

    $person = People::factory()->for($team)->create();
    savePersonEmail($person, 'guest@acme.com');

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'guest@acme.com',
        'is_self' => false,
        'response_status' => AttendeeResponseStatus::ACCEPTED,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    $emailField = CustomAttribute::query()
        ->withoutGlobalScopes()
        ->where('code', 'emails')
        ->where('entity_type', 'people')
        ->where('tenant_id', $team->id)
        ->first();

    if (! $emailField) {
        $this->markTestSkipped('No emails custom attribute seeded for this team.');
    }

    expect($meeting->people()->count())->toBe(1);
    expect($meeting->people()->first()?->is($person))->toBeTrue();
});

it('auto-creates a person when contact_creation_mode=All', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update(['contact_creation_mode' => ContactCreationMode::All]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'new@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(People::query()->where('workspace_id', $team->id)->count())->toBe(1);
    expect($meeting->people()->count())->toBe(1);
});

it('skips person creation when contact_creation_mode=None', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::None,
        'auto_create_companies' => true,
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'new@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(People::query()->where('workspace_id', $team->id)->count())->toBe(0);
    expect(Company::query()->where('workspace_id', $team->id)->count())->toBe(0);
});

it('does not auto-create a company when the person already exists', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $person = People::factory()->for($team)->create();
    savePersonEmail($person, 'known@orphan-corp.com');

    $countBefore = Company::query()->where('workspace_id', $team->id)->count();

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'known@orphan-corp.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(Company::query()->where('workspace_id', $team->id)->count())->toBe($countBefore);
});

it('does not auto-create a person or company for an automated attendee', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'noreply@partner.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(People::query()->where('workspace_id', $team->id)->count())->toBe(0)
        ->and(Company::query()->where('workspace_id', $team->id)->count())->toBe(0);
});

it('does not auto-create a company for a www-prefixed public domain', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $countBefore = Company::query()->where('workspace_id', $team->id)->count();

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'user@www.gmail.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(Company::query()->where('workspace_id', $team->id)->count())->toBe($countBefore);
});

it('does not auto-create a company for a www-prefixed configured public domain', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    config()->set('email-integration.public_domains', [
        ...((array) config('email-integration.public_domains', [])),
        'www.example.com',
    ]);

    $countBefore = Company::query()->where('workspace_id', $team->id)->count();

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'user@www.example.com',
        'name' => 'Public Domain Attendee',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(Company::query()->where('workspace_id', $team->id)->count())->toBe($countBefore)
        ->and(People::query()->where('workspace_id', $team->id)->where('name', 'Public Domain Attendee')->exists())->toBeTrue();
});

it('does not auto-create a company for a www-prefixed team public domain', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    PublicEmailDomain::factory()->create([
        'workspace_id' => $team->id,
        'domain' => 'www.example.com',
    ]);

    $countBefore = Company::query()->where('workspace_id', $team->id)->count();

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'user@www.example.com',
        'name' => 'Team Public Domain Attendee',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(Company::query()->where('workspace_id', $team->id)->count())->toBe($countBefore)
        ->and(People::query()->where('workspace_id', $team->id)->where('name', 'Team Public Domain Attendee')->exists())->toBeTrue();
});

it('does not auto-create a person or company when the connected account is soft-deleted', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $account->delete();

    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'guest@newcorp.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(People::query()->where('workspace_id', $team->id)->count())->toBe(0)
        ->and(Company::query()->where('workspace_id', $team->id)->count())->toBe(0);
});

it('auto-creates a person on the first meeting in Selective mode', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update(['contact_creation_mode' => ContactCreationMode::Selective]);

    $meeting = Meeting::factory()->create(['workspace_id' => $account->workspace_id, 'connected_account_id' => $account->getKey()]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(), 'email_address' => 'new-guest@acme.com', 'is_self' => false,
    ]);
    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(People::query()->where('workspace_id', $team->id)->count())->toBe(1);
});

it('increments meeting_count metrics on matched records', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'x@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    $person = People::query()->where('workspace_id', $team->id)->first();
    expect($person?->meeting_count)->toBe(1);
    expect(Date::parse($person?->last_meeting_at)->timestamp)->toBe($meeting->starts_at->timestamp);
});

it('does not double-count metrics when a meeting is re-linked on re-sync', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'y@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());
    (app(LinkMeetingAction::class))->execute($meeting->fresh());
    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    $person = People::query()->where('workspace_id', $team->id)->first();
    expect($person?->meeting_count)->toBe(1);
});

it('never regresses last_meeting_at when an older meeting is linked after a newer one', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $recent = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
        'starts_at' => Date::now()->addDays(3),
        'ends_at' => Date::now()->addDays(3)->addHour(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $recent->getKey(),
        'email_address' => 'z@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($recent->fresh());

    $older = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
        'starts_at' => Date::now()->subDays(30),
        'ends_at' => Date::now()->subDays(30)->addHour(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $older->getKey(),
        'email_address' => 'z@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($older->fresh());

    $person = People::query()->where('workspace_id', $team->id)->first();
    expect($person?->meeting_count)->toBe(2);
    expect(Date::parse($person?->last_meeting_at)->timestamp)->toBe($recent->starts_at->timestamp);
});

it('does not auto-create a person for a workspace-blocked attendee', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    WorkspaceEmailBlocklist::factory()->blocked()->email('blocked@acme.com')->create([
        'workspace_id' => $team->id,
        'created_by' => $user->id,
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'blocked@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(People::query()->where('workspace_id', $team->id)->count())->toBe(0);
    expect(Company::query()->where('workspace_id', $team->id)->count())->toBe(0);
});

it('does not auto-create a person or company for a colleague attendee on the workspace domain', function (): void {
    $user = User::factory()->withWorkspace()->create(['email' => 'owner@ownco.com']);
    $this->actingAs($user);
    $team = $user->currentWorkspace;
    Filament::setTenant($team);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $team->id,
        'user_id' => $user->id,
    ]));
    $team->update([
        'contact_creation_mode' => ContactCreationMode::All,
        'auto_create_companies' => true,
    ]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $account->workspace_id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'colleague@ownco.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect(People::query()->where('workspace_id', $team->id)->count())->toBe(0);
    expect(Company::query()->where('workspace_id', $team->id)->count())->toBe(0);
});

it('advances the meeting count of an opportunity whose point of contact attended', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    $workspace = $user->currentWorkspace;
    Filament::setTenant($workspace);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $user->id,
    ]));

    $emailsField = CustomAttribute::query()
        ->where('tenant_id', $workspace->getKey())
        ->where('entity_type', 'people')
        ->where('code', 'emails')
        ->firstOrFail();

    $person = People::factory()->create(['workspace_id' => $workspace->id]);
    $person->saveCustomAttributeValue($emailsField, ['buyer@acme.com'], $workspace);
    $opportunity = Opportunity::factory()->create(['workspace_id' => $workspace->id, 'contact_id' => $person->getKey()]);

    $meeting = Meeting::factory()->create([
        'workspace_id' => $workspace->id,
        'connected_account_id' => $account->getKey(),
    ]);
    MeetingAttendee::factory()->create([
        'meeting_id' => $meeting->getKey(),
        'email_address' => 'buyer@acme.com',
        'is_self' => false,
    ]);

    (app(LinkMeetingAction::class))->execute($meeting->fresh());

    expect($opportunity->fresh()->meeting_count)->toBe(1);
});
