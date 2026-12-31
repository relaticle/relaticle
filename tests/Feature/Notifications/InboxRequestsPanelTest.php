<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Filament\Resources\PeopleResource\RelationManagers\EmailsRelationManager;
use App\Livewire\App\AppDatabaseNotifications;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Inbox\InboxRequests;
use Filament\Notifications\Events\DatabaseNotificationsSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Laravel\Pennant\Feature;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Filament\Pages\EmailAccessRequestsPage;
use Relaticle\EmailIntegration\Inbox\EmailAccessRequestSource;
use Relaticle\EmailIntegration\Livewire\AccessRequestsTable;
use Relaticle\EmailIntegration\Livewire\EmailAccessNotificationHandler;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Notifications\EmailAccessRespondedNotification;

mutates(
    InboxRequests::class,
    EmailAccessRequestSource::class,
    EmailAccessRespondedNotification::class,
    EmailAccessRequest::class,
);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    Feature::for(null)->activate(EmailIntegration::class);

    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspaceA = $this->user->currentWorkspace;
    $this->workspaceB = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $this->workspaceB->users()->attach($this->user, ['role' => 'member']);

    $this->user->switchWorkspace($this->workspaceA);
    resolve(CurrentWorkspace::class)->set($this->workspaceA);

    $this->panel = fn (?User $viewer = null) => Livewire::actingAs($viewer ?? $this->user)->test(AppDatabaseNotifications::class);
});

it('requires review of the exact email before sharing attachments', function (): void {
    $this->travelTo(now()->startOfSecond());
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');

    ($this->panel)()
        ->assertSee('Dana Whitfield requested the email and attachments')
        ->assertSee('Confidential Thread')
        ->assertSee('Expires '.$request->deadline()->diffForHumans())
        ->assertSee('Full email and attachments')
        ->assertSee('Review email')
        ->assertDontSeeHtml('data-inbox-approve')
        ->call('approveRequest', 'email_access', $request->id)
        ->assertForbidden();

    expect($request->fresh()->isOpen())->toBeTrue();
});

it('keeps denial available without offering a share that privacy settings prevent', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);
    $request->email->update(['is_internal' => true]);
    $warning = __('filament/pages/record-emails.notifications.sharing_unavailable.title');

    ($this->panel)()
        ->assertSeeText([$warning, 'Deny'])
        ->assertDontSeeHtml('data-inbox-approve')
        ->call('approveRequest', 'email_access', $request->id)
        ->assertSet('decidedRequests', [])
        ->assertDispatched('inbox-requests:changed');

    Livewire::actingAs($this->user)->test(EmailAccessNotificationHandler::class)
        ->dispatch('review-email-access', requestId: $request->id)
        ->assertSeeText([$warning, 'Deny'])
        ->assertDontSeeText('Share subject');

    Livewire::actingAs($this->user)->test(AccessRequestsTable::class)
        ->assertSeeText($warning)
        ->assertTableActionHidden('approveAccessRequest', $request)
        ->assertTableActionVisible('denyAccessRequest', $request);

    expect($request->refresh()->isOpen())->toBeTrue();
});

it('leaves no blank line in the detail when the email has no sender or date', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'June renewal', 'Dana Whitfield');
    $request->email->update(['is_internal' => true, 'sent_at' => null]);

    $detail = resolve(InboxRequests::class)->find($this->user, $this->workspaceA, EmailAccessRequestSource::KIND, $request->id)->detail;

    expect($detail)->toBe(__('filament/notifications/email-access-requested.level.full')."\n".__('filament/pages/record-emails.notifications.sharing_unavailable.title'));
});

it('identifies the requester and scope outside the reader buttons', function (EmailPrivacyTier $tier, string $scope, string $share): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => $tier->value]);

    Livewire::actingAs($this->user)->test(EmailAccessNotificationHandler::class)
        ->dispatch('review-email-access', requestId: $request->id)
        ->assertSeeText(['Dana Whitfield', $scope, $share, 'Deny'])
        ->assertDontSeeText(['1 pending access request', $share.' with Dana Whitfield'])
        ->assertSeeHtml('aria-label="'.$share.' with Dana Whitfield"')
        ->assertSeeHtml('aria-label="Deny request from Dana Whitfield"');
})->with([
    [EmailPrivacyTier::SUBJECT, 'Subject only', 'Share subject'],
    [EmailPrivacyTier::FULL, 'Full email and attachments', 'Share email and attachments'],
]);

it('identifies an approved email in the bell', function (EmailPrivacyTier $tier): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, $tier);

    $panel = ($this->panel)($request->requester)
        ->assertSee('June renewal')
        ->assertSee('From Alex Chen')
        ->assertSee('Jun 2');

    $requestUrl = EmailAccessRequestsPage::sentUrl($this->workspaceA, $request->id);
    if ($tier === EmailPrivacyTier::FULL) {
        $panel->assertSee('shared the email and attachments')
            ->assertSee('View email')
            ->assertSee('open-email-from-access-request')
            ->assertDontSee($requestUrl);
    } else {
        $panel->assertSee('shared the subject')
            ->assertDontSee('View email')
            ->assertSee('View request')
            ->assertSee($requestUrl);
    }

    expect($request->requester->notifications()->sole()->data)->toBe(['outcome' => 'approved']);
})->with([EmailPrivacyTier::FULL, EmailPrivacyTier::SUBJECT]);

it('flags changed access once a full grant drops to the subject', function (): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, EmailPrivacyTier::FULL);
    $request->email->shares()->update(['tier' => EmailPrivacyTier::SUBJECT]);

    ($this->panel)($request->requester)
        ->assertSee('Access has changed')
        ->assertSee('June renewal')
        ->assertDontSee('View email')
        ->assertSee(EmailAccessRequestsPage::sentUrl($this->workspaceA, $request->id));
});

it('keeps the subject request link when the grant widens to the full email', function (): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, EmailPrivacyTier::SUBJECT);
    $request->email->shares()->update(['tier' => EmailPrivacyTier::FULL]);

    ($this->panel)($request->requester)
        ->assertSee('June renewal')
        ->assertDontSee('Access has changed')
        ->assertDontSee('View email')
        ->assertSee(EmailAccessRequestsPage::sentUrl($this->workspaceA, $request->id));
});

it('hides the subject and keeps the request link once the grant is revoked', function (EmailPrivacyTier $tier): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, $tier);
    $request->email->shares()->delete();

    ($this->panel)($request->requester)
        ->assertDontSee('June renewal')
        ->assertDontSee('View email')
        ->assertSee('Access has changed')
        ->assertSee('From Alex Chen')
        ->assertSee('View request')
        ->assertSee(EmailAccessRequestsPage::sentUrl($this->workspaceA, $request->id));
})->with([EmailPrivacyTier::FULL, EmailPrivacyTier::SUBJECT]);

it('reports a deleted email without the sender or the request link', function (): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, EmailPrivacyTier::FULL);
    $request->email->delete();

    ($this->panel)($request->requester)
        ->assertDontSee('Alex Chen')
        ->assertDontSee(EmailAccessRequestsPage::sentUrl($this->workspaceA, $request->id))
        ->assertSee('This email is unavailable');
});

function approvedJuneRenewalRequest(User $owner, Workspace $workspace, EmailPrivacyTier $tier): EmailAccessRequest
{
    $request = pendingEmailAccessRequest($owner, $workspace, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => $tier->value]);
    $request->requester->switchWorkspace($workspace);
    $request->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY, 'sent_at' => '2026-06-02 12:00:00']);
    EmailParticipant::factory()->from()->create(['email_id' => $request->email_id, 'name' => 'Alex Chen', 'email_address' => 'alex@globex.com']);

    Livewire::actingAs($owner)->test(EmailAccessNotificationHandler::class)
        ->dispatch('review-email-access', requestId: $request->id)
        ->callAction('approveAccessRequest', arguments: ['requestId' => $request->id]);

    return $request;
}

it('links to sent requests even without incoming requests', function (): void {
    ($this->panel)()->assertSee('Sent requests')->assertSee(EmailAccessRequestsPage::sentUrl($this->workspaceA));
});

it('links a denial to the exact sent request without revealing the hidden subject', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Private renewal', 'Dana Whitfield');
    $request->requester->switchWorkspace($this->workspaceA);
    $request->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);

    ($this->panel)()->call('denyRequest', 'email_access', $request->id);

    ($this->panel)($request->requester)
        ->assertSee('denied your request for the email and attachments')
        ->assertDontSee('Private renewal')
        ->assertSee('View request')
        ->assertSee(EmailAccessRequestsPage::sentUrl($this->workspaceA, $request->id));
});

it('offers a new request after expiry until the requester sends it', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Private renewal', 'Dana Whitfield', attributes: ['expires_at' => now()->subMinute()]);
    $request->requester->switchWorkspace($this->workspaceA);
    $request->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
    $this->artisan('email:expire-access-requests')->assertSuccessful();

    $panel = ($this->panel)($request->requester)->assertSee('Request again')->assertDontSee('Private renewal');

    Livewire::actingAs($request->requester)->test(EmailAccessNotificationHandler::class)
        ->dispatch('request-email-access', emailId: $request->email_id)
        ->assertMountedActionModalSee('Subject only')
        ->setActionData(['tier_requested' => EmailPrivacyTier::SUBJECT->value])
        ->callMountedAction()
        ->assertDispatched('databaseNotificationsSent');

    $panel->call('$refresh')->assertDontSee('Request again')->assertSee('View request');
    expect($request->email->accessRequests()->open()->sole()->tier_requested)->toBe('subject');
});

it('reports the thirty day deadline of an undated open request', function (): void {
    $this->travelTo(now()->startOfSecond());
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', attributes: ['expires_at' => null]);

    ($this->panel)()
        ->assertSee('Expires '.$request->created_at->addDays(EmailAccessRequest::EXPIRES_AFTER_DAYS)->diffForHumans());
});

it('never shows a request to its requester', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');

    ($this->panel)($request->requester)
        ->assertDontSee('Dana Whitfield requested the email and attachments');
});

it('leaves out decided and overdue requests', function (): void {
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Approved Thread', 'Dana Whitfield', EmailAccessRequestStatus::APPROVED);
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Overdue Thread', 'Priya Natarajan', attributes: ['expires_at' => now()->subMinute()]);

    ($this->panel)()
        ->assertDontSee('Dana Whitfield requested the email and attachments')
        ->assertDontSee('Priya Natarajan requested the email and attachments');
});

it('lists the newest request first', function (): void {
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Older Thread', 'Dana Whitfield');
    $this->travelTo(now()->addMinute());
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Newer Thread', 'Priya Natarajan', attributes: ['tier_requested' => 'subject']);

    ($this->panel)()
        ->assertSeeInOrder(['Priya Natarajan requested the subject', 'Dana Whitfield requested the email and attachments']);
});

it('shows nothing and refuses a decision while the email integration flag is off', function (string $method): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');
    Feature::for(null)->deactivate(EmailIntegration::class);

    ($this->panel)()
        ->assertDontSee('Dana Whitfield requested the email and attachments')
        ->call($method, 'email_access', $request->getKey())
        ->assertNotFound();

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
})->with(['approveRequest', 'denyRequest']);

it('shares the email with the requester when the request is approved, and not when it is denied', function (): void {
    Notification::fake();
    $approved = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Approved Thread', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);
    $denied = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Denied Thread', 'Priya Natarajan');

    ($this->panel)()
        ->call('approveRequest', 'email_access', $approved->getKey())
        ->call('denyRequest', 'email_access', $denied->getKey());

    expect(EmailShare::query()->where('email_id', $approved->email_id)->where('shared_with', $approved->requester_id)->exists())->toBeTrue()
        ->and(EmailShare::query()->where('email_id', $denied->email_id)->exists())->toBeFalse();
});

it('records no outcome for an overdue request and leaves it pending', function (string $method): void {
    Notification::fake();
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Overdue Thread', 'Dana Whitfield', attributes: ['expires_at' => now()->subMinute()]);

    $component = ($this->panel)()->call($method, 'email_access', $request->getKey());

    expect($component->get('decidedRequests'))->toBe([])
        ->and($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
        ->and(EmailShare::query()->exists())->toBeFalse();
})->with(['approveRequest', 'denyRequest']);

it('keeps the query count constant from one pending request to three', function (): void {
    $queriesPerRender = function (): int {
        $component = ($this->panel)();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $component->call('$refresh');

        return count(DB::getQueryLog());
    };

    pendingEmailAccessRequest($this->user, $this->workspaceA, 'First Thread', 'Dana Whitfield');
    $withOne = $queriesPerRender();

    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Second Thread', 'Priya Natarajan');
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Third Thread', 'Mira Okafor');

    expect($queriesPerRender())->toBe($withOne);
});

it('does not approve a request whose email was deleted, and still denies it', function (): void {
    Notification::fake();
    $unapproved = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Gone Thread', 'Dana Whitfield');
    $undenied = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Also Gone Thread', 'Priya Natarajan');
    $unapproved->email->delete();
    $undenied->email->delete();

    $component = ($this->panel)()
        ->call('approveRequest', 'email_access', $unapproved->getKey())
        ->call('denyRequest', 'email_access', $undenied->getKey())
        ->assertDontSee('Dana Whitfield requested the email and attachments');

    expect($unapproved->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
        ->and($undenied->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED)
        ->and($component->get('decidedRequests'))->toBe([]);
});

it('answers 404 for a request that belongs to another owner', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');
    $other = User::factory()->create(['current_workspace_id' => $this->workspaceA->id]);
    $this->workspaceA->users()->attach($other, ['role' => 'admin']);

    ($this->panel)($other)
        ->call('approveRequest', 'email_access', $request->getKey())
        ->assertNotFound();

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
});

it('answers 404 for an unknown kind of request', function (): void {
    ($this->panel)()
        ->call('approveRequest', 'workspace_join', 'any')
        ->assertNotFound();
});

describe('owner bell', function (): void {
    beforeEach(function (): void {
        $this->ownerChannel = 'private-App.Models.User.'.$this->user->getKey();
        $this->sentToOwner = fn (): bool => Event::dispatched(DatabaseNotificationsSent::class, fn (DatabaseNotificationsSent $event): bool => $event->broadcastOn() === $this->ownerChannel)->isNotEmpty();
    });

    it('refreshes when a teammate asks for access to an email', function (): void {
        Notification::fake();
        $existing = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', EmailAccessRequestStatus::CANCELLED);
        $email = $existing->email;
        $email->forceFill(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY])->save();
        $person = People::factory()->create(['workspace_id' => $this->workspaceA->id, 'creator_id' => $this->user->id]);
        $person->emails()->attach($email->getKey());
        $requester = $existing->requester;
        $requester->forceFill(['current_workspace_id' => $this->workspaceA->id])->save();
        $this->actingAs($requester);
        resolve(CurrentWorkspace::class)->set($this->workspaceA);
        Event::fake([DatabaseNotificationsSent::class]);

        Livewire::test(EmailsRelationManager::class, ['ownerRecord' => $person, 'pageClass' => ViewPeople::class])
            ->callAction('requestAccess', data: ['tier_requested' => EmailPrivacyTier::FULL->value], arguments: ['emailId' => $email->getKey()]);

        expect(($this->sentToOwner)())->toBeTrue();
    });

    it('refreshes when the requester cancels', function (): void {
        $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');
        $request->requester->forceFill(['current_workspace_id' => $this->workspaceA->id])->save();
        $this->actingAs($request->requester);
        resolve(CurrentWorkspace::class)->set($this->workspaceA);
        Event::fake([DatabaseNotificationsSent::class]);

        Livewire::test(AccessRequestsTable::class)
            ->filterTable('direction', 'outgoing')
            ->callTableAction('cancelAccessRequest', $request);

        expect(($this->sentToOwner)())->toBeTrue();
    });

    it('refreshes when a request expires', function (): void {
        Notification::fake();
        $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', attributes: ['expires_at' => now()->subMinute()]);
        Event::fake([DatabaseNotificationsSent::class]);

        $this->artisan('email:expire-access-requests')->assertSuccessful();

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::EXPIRED)
            ->and(($this->sentToOwner)())->toBeTrue();
    });
});
