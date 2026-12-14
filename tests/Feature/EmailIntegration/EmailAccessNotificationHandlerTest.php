<?php

declare(strict_types=1);

use App\Enums\Notifications\NotificationReason;
use App\Livewire\App\AppDatabaseNotifications;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Actions\CancelEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\CancelQueuedEmailAction;
use Relaticle\EmailIntegration\Actions\RequestEmailAccessAction;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailReaderActions;
use Relaticle\EmailIntegration\Livewire\EmailAccessNotificationHandler;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Notifications\EmailAccessRequestedNotification;
use Relaticle\EmailIntegration\Notifications\EmailSendHeldNotification;
use Relaticle\EmailIntegration\Support\QueuedSendNotifier;

mutates(EmailAccessNotificationHandler::class, HasEmailReaderActions::class, EmailAccessRequestedNotification::class, EmailSendHeldNotification::class, QueuedSendNotifier::class, RequestEmailAccessAction::class, CancelQueuedEmailAction::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->actingAs($this->owner);
    $this->workspace = $this->owner->currentWorkspace;
    Filament::setTenant($this->workspace);

    $this->requester = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $this->workspace->users()->attach($this->requester, ['role' => 'member']);

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
    ]));

    $this->email = Email::factory()->private()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->owner->id,
        'connected_account_id' => $this->account->getKey(),
        'subject' => 'Q4 pipeline review',
    ]);
});

describe('EmailAccessRequestedNotification', function (): void {
    it('presents a request notice as the requester and the subject, with no actions', function (): void {
        $this->requester->update(['name' => 'Dana Whitfield']);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        inboxAccessRequestNotice($this->owner, $request);
        $notification = $this->owner->unreadNotifications()->latest()->first();

        $payload = EmailAccessRequestedNotification::present($notification)->getDatabaseMessage();

        expect($payload['actions'] ?? [])->toBe([])
            ->and($payload['body'])->toBe('Q4 pipeline review')
            ->and($payload['title'])->toBe('Dana Whitfield requested email access');

        $this->email->delete();
        expect(EmailAccessRequestedNotification::present($notification->fresh())->getBody())->toBe(__('filament/notifications/email-access-responded.unavailable'));
    });

    it('shows an access request notice written before this change in the bell', function (): void {
        $this->requester->update(['name' => 'Dana Whitfield']);
        resolve(CurrentWorkspace::class)->set($this->workspace);
        inboxAccessRequestNotice($this->owner, EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]));

        Livewire::actingAs($this->owner)->test(AppDatabaseNotifications::class)
            ->assertSee('Dana Whitfield requested email access')
            ->assertSee('Q4 pipeline review');
    });

    it('is sent when a teammate requests access', function (): void {
        NotificationFacade::fake();
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);

        resolve(RequestEmailAccessAction::class)->execute(
            $this->email,
            $this->requester,
            EmailPrivacyTier::FULL,
        );

        NotificationFacade::assertSentTo($this->owner, EmailAccessRequestedNotification::class);
    });
});

describe('EmailAccessNotificationHandler', function (): void {
    it('opens the emails-tab reader overlay from the notification event', function (): void {
        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey())
            ->assertSet('selectedEmailId', $this->email->getKey())
            ->assertSee(__('filament/pages/email-inbox.reader.heading'))
            ->assertSee('Q4 pipeline review')
            ->assertSee('fi-email-reader-panel')
            ->assertDispatched('inbox:close');
    });

    it('opens the reader from the email query parameter for a viewer with full access', function (): void {
        Livewire::withQueryParams(['email' => $this->email->getKey()])
            ->test(EmailAccessNotificationHandler::class)
            ->assertSet('selectedEmailId', $this->email->getKey())
            ->assertSee('Q4 pipeline review');
    });

    it('opens nothing from the email query parameter for a member who cannot read the email', function (): void {
        $this->actingAs($this->requester);

        Livewire::withQueryParams(['email' => $this->email->getKey()])
            ->test(EmailAccessNotificationHandler::class)
            ->assertSet('selectedEmailId', null)
            ->assertDontSee('Q4 pipeline review');
    });

    it('opens nothing from the email query parameter for an outsider', function (): void {
        $outsider = User::factory()->withWorkspace()->create();
        $this->actingAs($outsider);

        Livewire::withQueryParams(['email' => $this->email->getKey()])
            ->test(EmailAccessNotificationHandler::class)
            ->assertSet('selectedEmailId', null)
            ->assertDontSee('Q4 pipeline review');
    });

    it('ignores an unknown email query parameter', function (): void {
        Livewire::withQueryParams(['email' => 'not-an-email'])
            ->test(EmailAccessNotificationHandler::class)
            ->assertSet('selectedEmailId', null);
    });

    it('shows approve and deny controls in the overlay for a pending request', function (): void {
        EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey())
            ->assertSee($this->requester->name)
            ->assertSee('Share email and attachments with '.$this->requester->name)
            ->assertSee(__('filament/pages/email-inbox.pending_access.deny'));
    });

    it('limits the review link to the requested teammate and rejects a stale link', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->id,
        ]);
        $other = User::factory()->create(['name' => 'Dana Morgan']);
        $this->workspace->users()->attach($other, ['role' => 'member']);
        EmailAccessRequest::factory()->create(['requester_id' => $other->id, 'owner_id' => $this->owner->id, 'email_id' => $this->email->id]);

        Livewire::withQueryParams(['reviewEmail' => $request->id])->test(EmailAccessNotificationHandler::class)
            ->assertSee('Q4 pipeline review')->assertSee($this->requester->name)->assertDontSee('Dana Morgan');

        $request->update(['status' => EmailAccessRequestStatus::CANCELLED]);
        Livewire::withQueryParams(['reviewEmail' => $request->id])->test(EmailAccessNotificationHandler::class)
            ->assertDontSee('Q4 pipeline review')->assertNotified(__('filament/pages/email-access-requests.notifications.no_longer_pending'));
    });

    it('opens a review link only in the workspace the request was made in', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->id,
        ]);
        $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
        $otherWorkspace->users()->attach($this->owner, ['role' => 'member']);
        $this->owner->switchWorkspace($otherWorkspace);

        Livewire::withQueryParams(['reviewEmail' => $request->id])->test(EmailAccessNotificationHandler::class)
            ->assertSet('selectedEmailId', null)
            ->assertNotified(__('filament/pages/email-access-requests.notifications.no_longer_pending'))
            ->assertDontSee('Q4 pipeline review');

        $this->owner->switchWorkspace($this->workspace);

        Livewire::withQueryParams(['reviewEmail' => $request->id])->test(EmailAccessNotificationHandler::class)
            ->assertSet('selectedEmailId', $this->email->id)
            ->assertSee('Q4 pipeline review');
    });

    it('reports an email the viewer cannot read instead of opening it', function (bool $shared): void {
        $this->actingAs($this->requester);

        if ($shared) {
            EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create([
                'email_id' => $this->email->id,
                'shared_by' => $this->owner->id,
                'shared_with' => $this->requester->id,
            ]);
        }

        $handler = Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey());

        if ($shared) {
            $handler->assertSet('selectedEmailId', $this->email->getKey())->assertSee('Q4 pipeline review');

            return;
        }

        $handler->assertSet('selectedEmailId', null)
            ->assertNotified(__('filament/notifications/email-access-responded.unavailable'))
            ->assertDispatched('databaseNotificationsSent')
            ->assertDontSee('Q4 pipeline review');
    })->with(['not shared' => false, 'shared in full' => true]);

    it('refreshes the bell and history when Review opens a cancelled request', function (): void {
        $request = EmailAccessRequest::factory()->cancelled()->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->id,
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('review-email-access', requestId: $request->id)
            ->assertSet('selectedEmailId', null)
            ->assertSet('reviewRequestId', null)
            ->assertNotified(__('filament/pages/email-access-requests.notifications.no_longer_pending'))
            ->assertDispatched('databaseNotificationsSent')
            ->assertDispatched('inbox-requests:changed');
    });

    it('refreshes the bell and history when Request again is stale', function (bool $pending): void {
        if ($pending) {
            $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
            EmailAccessRequest::factory()->pending()->create([
                'requester_id' => $this->requester->id,
                'owner_id' => $this->owner->id,
                'email_id' => $this->email->id,
            ]);
        }

        Livewire::actingAs($this->requester)->test(EmailAccessNotificationHandler::class)
            ->dispatch('request-email-access', emailId: $this->email->id)
            ->assertSet('mountedActions', [])
            ->assertNotified($pending
                ? __('filament/pages/record-emails.notifications.pending_request.title')
                : __('filament/notifications/email-access-responded.unavailable'))
            ->assertDispatched('databaseNotificationsSent')
            ->assertDispatched('inbox-requests:changed');
    })->with(['already pending' => true, 'email unavailable' => false]);

    it('closes the overlay after approving from the reader bar', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        NotificationFacade::fake();

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey())
            ->assertSee('fi-email-reader-panel')
            ->callAction(TestAction::make('approveAccessRequest')->arguments(['requestId' => $request->getKey()]))
            ->assertSet('selectedEmailId', null)
            ->assertDontSee('fi-email-reader-panel')
            ->assertDispatched('databaseNotificationsSent')
            ->assertNotified(__('filament/pages/email-access-requests.notifications.approved'));

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
    });

    it('closes the overlay after denying from the reader bar', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        NotificationFacade::fake();

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey())
            ->assertSee('fi-email-reader-panel')
            ->callAction(TestAction::make('denyAccessRequest')->arguments(['requestId' => $request->getKey()]))
            ->assertSet('selectedEmailId', null)
            ->assertDontSee('fi-email-reader-panel')
            ->assertDispatched('databaseNotificationsSent')
            ->assertNotified(__('filament/pages/email-access-requests.notifications.denied'));

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
    });

    it('ignores approve for requests the viewer does not own', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        inboxAccessRequestNotice($this->owner, $request);

        $intruder = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->actingAs($intruder);

        NotificationFacade::fake();

        Livewire::test(EmailAccessNotificationHandler::class)
            ->callAction(TestAction::make('approveAccessRequest')->arguments(['requestId' => $request->getKey()]))
            ->assertNotNotified();

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('ignores deny for requests the viewer does not own', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        inboxAccessRequestNotice($this->owner, $request);

        $intruder = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->actingAs($intruder);

        NotificationFacade::fake();

        Livewire::test(EmailAccessNotificationHandler::class)
            ->callAction(TestAction::make('denyAccessRequest')->arguments(['requestId' => $request->getKey()]))
            ->assertNotNotified();

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('warns and refreshes the bell and history when the requester cancels during review', function (string $action): void {
        NotificationFacade::fake();
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->id,
        ]);
        $reader = Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('review-email-access', requestId: $request->id)
            ->assertSee($this->requester->name);

        resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester);

        $reader->callAction(TestAction::make($action)->arguments(['requestId' => $request->id]))
            ->assertNotified(Notification::make()->warning()->title(__('filament/pages/email-access-requests.notifications.no_longer_pending')))
            ->assertDispatched('databaseNotificationsSent')
            ->assertDispatched('inbox-requests:changed')
            ->assertDontSee($this->requester->name);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::CANCELLED);
        $this->assertDatabaseMissing('email_shares', ['email_id' => $this->email->id]);
        NotificationFacade::assertNothingSent();
    })->with(['approveAccessRequest', 'denyAccessRequest']);

    it('does not decide a request for another email owned by the reviewer', function (): void {
        $other = Email::factory()->private()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'connected_account_id' => $this->account->id,
        ]);
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $other->id,
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->id)
            ->callAction(TestAction::make('approveAccessRequest')->arguments(['requestId' => $request->id]))
            ->assertSet('selectedEmailId', $this->email->id);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
        $this->assertDatabaseMissing('email_shares', ['email_id' => $other->id]);
    });

    it('does not claim success when accepting a request that is no longer pending', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        inboxAccessRequestNotice($this->owner, $request);
        $request->update(['status' => EmailAccessRequestStatus::APPROVED]);
        NotificationFacade::fake();

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey())
            ->callAction(TestAction::make('approveAccessRequest')->arguments(['requestId' => $request->getKey()]))
            ->assertSet('selectedEmailId', $this->email->getKey())
            ->assertNotified(__('filament/pages/email-access-requests.notifications.no_longer_pending'));

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('offers no overdue request to approve', function (): void {
        $request = EmailAccessRequest::factory()->overdue()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        NotificationFacade::fake();

        $component = Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey())
            ->callAction(TestAction::make('approveAccessRequest')->arguments(['requestId' => $request->getKey()]))
            ->assertNotified(__('filament/pages/email-access-requests.notifications.no_longer_pending'));

        expect($component->instance()->pendingAccessRequests)->toHaveCount(0)
            ->and($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });

    it('dismisses the inline composer when selectedEmailId is cleared', function (): void {
        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('open-email-from-access-request', emailId: $this->email->getKey())
            ->assertSet('selectedEmailId', $this->email->getKey())
            ->set('selectedEmailId', null)
            ->assertDispatched('composer:dismiss-inline');
    });
});

describe('undo queued send', function (): void {
    it('cancels the sender\'s queued email from the undo toast', function (): void {
        $email = Email::factory()->outbound()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'connected_account_id' => $this->account->getKey(),
            'status' => EmailStatus::QUEUED,
            'scheduled_for' => now()->addSeconds(5),
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('undo-queued-send', emailId: (string) $email->getKey())
            ->assertNotified(__('filament/concerns/email-compose.notifications.cancelled.title'))
            ->assertDispatched('outbox:changed');

        expect($email->refresh()->status)->toBe(EmailStatus::CANCELLED);
    });

    it('does not cancel another user\'s queued email from the undo toast', function (): void {
        $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $theirAccount = ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $teammate->id,
        ]));
        $theirs = Email::factory()->outbound()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $teammate->id,
            'connected_account_id' => $theirAccount->getKey(),
            'status' => EmailStatus::QUEUED,
            'scheduled_for' => now()->addSeconds(5),
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('undo-queued-send', emailId: (string) $theirs->getKey())
            ->assertNotified(__('filament/concerns/email-compose.notifications.not_found.title'));

        expect($theirs->refresh()->status)->toBe(EmailStatus::QUEUED);
    });

    it('says the email is already cancelled when undo is pressed twice', function (): void {
        $email = Email::factory()->outbound()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'connected_account_id' => $this->account->getKey(),
            'status' => EmailStatus::QUEUED,
            'scheduled_for' => now()->addSeconds(5),
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('undo-queued-send', emailId: (string) $email->getKey())
            ->dispatch('undo-queued-send', emailId: (string) $email->getKey())
            ->assertNotified(__('filament/concerns/email-compose.notifications.cancelled.title'))
            ->assertNotNotified(__('filament/concerns/email-compose.notifications.too_late.title'));

        expect($email->refresh()->status)->toBe(EmailStatus::CANCELLED);
    });

    it('notifies too late when the queued email has already been sent', function (): void {
        $email = Email::factory()->outbound()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'connected_account_id' => $this->account->getKey(),
            'status' => EmailStatus::SENT,
            'sent_at' => now(),
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('undo-queued-send', emailId: (string) $email->getKey())
            ->assertNotified(__('filament/concerns/email-compose.notifications.too_late.title'));

        expect($email->refresh()->status)->toBe(EmailStatus::SENT);
    });

    it('notifies too late when the queued email has already started sending', function (): void {
        $email = Email::factory()->outbound()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'connected_account_id' => $this->account->getKey(),
            'status' => EmailStatus::SENDING,
            'scheduled_for' => now()->subSecond(),
        ]);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('undo-queued-send', emailId: (string) $email->getKey())
            ->assertNotified(__('filament/concerns/email-compose.notifications.too_late.title'));

        expect($email->refresh()->status)->toBe(EmailStatus::SENDING);
    });
});

describe('EmailSendHeldNotification', function (): void {
    beforeEach(function (): void {
        $this->held = Email::factory()->outbound()->create([
            'workspace_id' => $this->workspace->id,
            'user_id' => $this->owner->id,
            'connected_account_id' => $this->account->getKey(),
            'subject' => 'Next steps',
            'status' => EmailStatus::QUEUED,
            'scheduled_for' => now()->addSeconds(300),
        ]);
    });

    it('stores the held notice in the email\'s workspace', function (): void {
        $elsewhere = Workspace::factory()->create();
        $elsewhere->users()->attach($this->owner, ['role' => 'member']);
        $held = Email::factory()->outbound()->create([
            'workspace_id' => $elsewhere->id,
            'user_id' => $this->owner->id,
            'subject' => 'Next steps',
            'status' => EmailStatus::QUEUED,
            'scheduled_for' => now()->addSeconds(300),
        ]);

        resolve(QueuedSendNotifier::class)->sendHeld($held, $this->owner, 'Claude', 300);

        $row = $this->owner->notifications()->sole();

        expect($this->owner->current_workspace_id)->toBe($this->workspace->getKey())
            ->and($row->type)->toBe(EmailSendHeldNotification::class)
            ->and($row->workspace_id)->toBe($elsewhere->getKey())
            ->and($row->subject_type)->toBe('email')
            ->and($row->subject_id)->toBe($held->getKey())
            ->and($row->reason)->toBe(NotificationReason::System)
            ->and($row->group_key)->toBe("send-held:{$held->getKey()}")
            ->and($row->data['minutes'])->toBe(5)
            ->and($row->data['via'])->toBe('Claude');
    });

    it('takes the deadline from the time the email is scheduled for', function (): void {
        $this->held->update(['scheduled_for' => now()->addSeconds(200)]);

        resolve(QueuedSendNotifier::class)->sendHeld($this->held->fresh(), $this->owner, 'Claude', 300);

        expect($this->owner->notifications()->sole()->data['deadline'])->toBe($this->held->fresh()->scheduled_for->toIso8601ZuluString());
    });

    it('offers cancel while the hold lasts and stops once the email is sent', function (): void {
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);

        Livewire::test(AppDatabaseNotifications::class)
            ->assertSee('undo-queued-send')
            ->assertDontSeeHtml('data-inbox-hint');

        $held = EmailSendHeldNotification::present($this->owner->notifications()->sole());

        expect($held->getActions())->toHaveCount(1)
            ->and($held->getActions()[0]->getName())->toBe('cancelSend')
            ->and($held->getBody())->toContain('goes to');

        $this->held->update(['status' => EmailStatus::SENT]);
        $this->travelTo(now()->addSeconds(301));

        $sent = EmailSendHeldNotification::present($this->owner->notifications()->sole());

        expect($sent->getActions())->toBe([])
            ->and($sent->getBody())->toBe(__('filament/concerns/email-compose.notifications.held.sent_body', [
                'subject' => 'Next steps',
                'recipients' => '',
                'workspace' => e($this->workspace->name),
            ]));
    });

    it('keeps offering cancel for a held email still waiting to send after its hold', function (): void {
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);

        $this->travelTo(now()->addSeconds(301));

        $waiting = EmailSendHeldNotification::present($this->owner->notifications()->sole());

        expect($waiting->getActions())->toHaveCount(1)
            ->and($waiting->getActions()[0]->getName())->toBe('cancelSend')
            ->and($waiting->getBody())->toBe('"Next steps" to  is waiting to send. Workspace: '.e($this->workspace->name).'. Cancel it if you did not ask for it.');
    });

    it('says a cancelled held email was cancelled, also after the hold has passed', function (): void {
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);

        Livewire::test(EmailAccessNotificationHandler::class)
            ->dispatch('undo-queued-send', emailId: (string) $this->held->getKey());

        $this->travelTo(now()->addSeconds(301));

        $notice = EmailSendHeldNotification::present($this->owner->notifications()->sole());

        expect($this->held->fresh()->status)->toBe(EmailStatus::CANCELLED)
            ->and($notice->getActions())->toBe([])
            ->and($notice->getBody())->toBe(__('filament/concerns/email-compose.notifications.held.cancelled_body', [
                'subject' => 'Next steps',
                'recipients' => '',
                'workspace' => e($this->workspace->name),
            ]));
    });

    it('says a held email that failed to send was not sent', function (): void {
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);
        $this->held->update(['status' => EmailStatus::FAILED]);

        $this->travelTo(now()->addSeconds(301));

        $notice = EmailSendHeldNotification::present($this->owner->notifications()->sole());

        expect($notice->getActions())->toBe([])
            ->and($notice->getBody())->toBe(__('filament/concerns/email-compose.notifications.held.failed_body', [
                'subject' => 'Next steps',
                'recipients' => '',
                'workspace' => e($this->workspace->name),
            ]));
    });

    it('says a held email was sent once it is sent', function (): void {
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);
        $this->held->update(['status' => EmailStatus::SENT]);

        $notice = EmailSendHeldNotification::present($this->owner->notifications()->sole());

        expect($notice->getActions())->toBe([])
            ->and($notice->getBody())->toBe(__('filament/concerns/email-compose.notifications.held.sent_body', [
                'subject' => 'Next steps',
                'recipients' => '',
                'workspace' => e($this->workspace->name),
            ]));
    });

    it('follows the clock when the held email can no longer be loaded', function (): void {
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);

        $row = $this->owner->notifications()->sole()->setRelation('subject', null);

        expect(EmailSendHeldNotification::present($row)->getActions())->toHaveCount(1);

        $this->travelTo(now()->addSeconds(301));

        expect(EmailSendHeldNotification::present($row)->getActions())->toBe([]);
    });

    it('shows the held notice in the bell with cancel until the email is sent', function (): void {
        resolve(CurrentWorkspace::class)->set($this->workspace);
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);

        Livewire::actingAs($this->owner)->test(AppDatabaseNotifications::class)
            ->assertSee('Claude queued an email')
            ->assertSee(__('filament/concerns/email-compose.actions.cancel_send.label'));

        $this->held->update(['status' => EmailStatus::SENT]);
        $this->travelTo(now()->addSeconds(301));

        Livewire::actingAs($this->owner)->test(AppDatabaseNotifications::class)
            ->assertSee('Claude queued an email')
            ->assertDontSee(__('filament/concerns/email-compose.actions.cancel_send.label'));
    });

    it('stores the notice at once instead of queueing it', function (): void {
        Queue::fake();

        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);

        expect($this->owner->notifications()->count())->toBe(1);
        Queue::assertNotPushed(SendQueuedNotifications::class);
    });
});
