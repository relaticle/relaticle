<?php

declare(strict_types=1);

use App\Enums\Notifications\NotificationReason;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Relaticle\EmailIntegration\Actions\CancelEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\CancelQueuedEmailAction;
use Relaticle\EmailIntegration\Actions\RequestEmailAccessAction;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Http\Controllers\ComposerSendController;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailController;
use Relaticle\EmailIntegration\Http\ViewModels\OpenedEmailViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Notifications\EmailAccessRequestedNotification;
use Relaticle\EmailIntegration\Notifications\EmailSendHeldNotification;
use Relaticle\EmailIntegration\Support\QueuedSendNotifier;

mutates(
    EmailController::class,
    OpenedEmailViewModel::class,
    EmailAccessRequestController::class,
    ComposerSendController::class,
    EmailAccessRequestedNotification::class,
    EmailSendHeldNotification::class,
    QueuedSendNotifier::class,
    RequestEmailAccessAction::class,
    CancelQueuedEmailAction::class,
);

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->actingAs($this->owner);
    $this->workspace = $this->owner->currentWorkspace;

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

function openedEmail(Email $email, ?EmailAccessRequest $request = null): TestResponse
{
    return test()->getJson(route('app.frame.emails.show', ['workspace' => $email->workspace_id === test()->workspace->id ? test()->workspace : $email->workspace, 'email' => $email->getKey(), ...$request instanceof EmailAccessRequest ? ['request' => $request->getKey()] : []]));
}

function decideRequest(EmailAccessRequest $request, string $decision, ?Email $email = null): TestResponse
{
    return test()->putJson(route('app.frame.emails.requests.update', ['workspace' => test()->workspace, 'email' => ($email ?? $request->email)->getKey(), 'accessRequest' => $request->getKey()]), ['decision' => $decision]);
}

function askedOf(User $owner, User $requester, Email $email, array $values = []): EmailAccessRequest
{
    return EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create(['requester_id' => $requester->id, 'owner_id' => $owner->id, 'email_id' => $email->getKey(), ...$values]);
}

function undoSend(Email $email): TestResponse
{
    return test()->deleteJson(route('app.frame.composer.emails.destroy', ['workspace' => test()->workspace, 'email' => $email->getKey()]))->assertOk();
}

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

    it('shows an access request notice written before this change in the inbox', function (): void {
        $this->requester->update(['name' => 'Dana Whitfield']);
        inboxAccessRequestNotice($this->owner, askedOf($this->owner, $this->requester, $this->email));

        $this->getJson(route('app.frame.inbox.show', $this->workspace))->assertOk()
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

describe('reading and reviewing an email', function (): void {
    it('opens an email the viewer may read in full', function (): void {
        openedEmail($this->email)->assertOk()->assertJsonPath('subject', 'Q4 pipeline review')->assertJsonPath('id', $this->email->getKey());
    });

    it('opens no email a member may not read, nor one of another workspace, nor one that does not exist', function (string $viewer): void {
        $email = $this->email;

        if ($viewer === 'a member') {
            $this->actingAs($this->requester);
        }

        if ($viewer === 'an outsider') {
            $this->actingAs(User::factory()->withWorkspace()->create());
            $email = new Email(['id' => $this->email->getKey(), 'workspace_id' => auth()->user()->current_workspace_id]);
        }

        if ($viewer === 'nobody') {
            $email = new Email(['id' => 'not-an-email', 'workspace_id' => $this->workspace->id]);
        }

        openedEmail($email)->assertStatus($viewer === 'a member' ? 403 : 404)->assertDontSee('Q4 pipeline review');
    })->with(['a member', 'an outsider', 'nobody']);

    it('opens an email shared in full with a member', function (bool $shared): void {
        $this->actingAs($this->requester);

        if ($shared) {
            EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create(['email_id' => $this->email->id, 'shared_by' => $this->owner->id, 'shared_with' => $this->requester->id]);
        }

        $shared ? openedEmail($this->email)->assertOk()->assertJsonPath('subject', 'Q4 pipeline review') : openedEmail($this->email)->assertForbidden()->assertDontSee('Q4 pipeline review');
    })->with(['not shared' => false, 'shared in full' => true]);

    it('shows the owner who asks for the email and what sharing gives them', function (): void {
        askedOf($this->owner, $this->requester, $this->email);

        openedEmail($this->email)->assertOk()
            ->assertJsonPath('requests.items.0.name', $this->requester->name)
            ->assertJsonPath('requests.items.0.shareWith', 'Share email and attachments with '.$this->requester->name)
            ->assertJsonPath('requests.items.0.canShare', true);
    });

    it('shows the teammate of a review link only, and nothing once the request is closed', function (): void {
        $request = askedOf($this->owner, $this->requester, $this->email);
        $other = User::factory()->create(['name' => 'Dana Morgan']);
        $this->workspace->users()->attach($other, ['role' => 'member']);
        askedOf($this->owner, $other, $this->email);

        openedEmail($this->email, $request)->assertOk()->assertJsonCount(1, 'requests.items')->assertJsonPath('requests.items.0.name', $this->requester->name)->assertDontSee('Dana Morgan');

        $request->update(['status' => EmailAccessRequestStatus::CANCELLED]);
        openedEmail($this->email, $request)->assertOk()->assertJsonPath('requests', null);
    });

    it('opens a review link only in the workspace the request was made in', function (): void {
        $request = askedOf($this->owner, $this->requester, $this->email);
        $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
        $otherWorkspace->users()->attach($this->owner, ['role' => 'member']);

        $this->getJson(route('app.frame.emails.show', ['workspace' => $otherWorkspace, 'email' => $this->email->getKey(), 'request' => $request->getKey()]))->assertNotFound()->assertDontSee('Q4 pipeline review');
        $this->putJson(route('app.frame.emails.requests.update', ['workspace' => $otherWorkspace, 'email' => $this->email->getKey(), 'accessRequest' => $request->getKey()]), ['decision' => 'approved'])->assertNotFound();

        openedEmail($this->email, $request)->assertOk()->assertJsonPath('requests.items.0.id', $request->id);
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });

    it('says a request is already waiting, and refuses one for an email the member may not ask about', function (bool $pending): void {
        if ($pending) {
            $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
            EmailAccessRequest::factory()->pending()->create(['requester_id' => $this->requester->id, 'owner_id' => $this->owner->id, 'email_id' => $this->email->id]);
        }

        $this->actingAs($this->requester);
        $asked = $this->postJson(route('app.frame.emails.requests.store', ['workspace' => $this->workspace, 'email' => $this->email->getKey()]), ['tier' => 'full']);

        $pending
            ? $asked->assertOk()->assertJson(['status' => 'warning', 'title' => __('filament/pages/record-emails.notifications.pending_request.title')])
            : $asked->assertForbidden();
        expect(EmailAccessRequest::query()->count())->toBe($pending ? 1 : 0);
    })->with(['already pending' => true, 'email unavailable' => false]);

    it('approves and denies a request of the owner', function (string $decision, EmailAccessRequestStatus $status): void {
        NotificationFacade::fake();
        $request = askedOf($this->owner, $this->requester, $this->email);

        decideRequest($request, $decision)->assertOk()->assertJson(['status' => 'success', 'title' => __("filament/pages/email-access-requests.notifications.{$decision}")]);

        expect($request->fresh()->status)->toBe($status);
        openedEmail($this->email)->assertJsonPath('requests', null);
    })->with([
        'approve' => ['approved', EmailAccessRequestStatus::APPROVED],
        'deny' => ['denied', EmailAccessRequestStatus::DENIED],
    ]);

    it('decides nothing for a member who does not own the email', function (string $decision): void {
        $request = askedOf($this->owner, $this->requester, $this->email);
        inboxAccessRequestNotice($this->owner, $request);
        $intruder = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->workspace->users()->attach($intruder, ['role' => 'member']);
        $this->actingAs($intruder);
        NotificationFacade::fake();

        decideRequest($request, $decision)->assertForbidden();

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
        NotificationFacade::assertNothingSent();
    })->with(['approved', 'denied']);

    it('warns and shares nothing when the requester cancels during review', function (string $decision): void {
        NotificationFacade::fake();
        $request = askedOf($this->owner, $this->requester, $this->email);
        openedEmail($this->email, $request)->assertJsonPath('requests.items.0.name', $this->requester->name);

        resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester);

        decideRequest($request, $decision)->assertOk()->assertJson(['status' => 'warning', 'title' => __('filament/pages/email-access-requests.notifications.no_longer_pending')]);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::CANCELLED);
        $this->assertDatabaseMissing('email_shares', ['email_id' => $this->email->id]);
        NotificationFacade::assertNothingSent();
        openedEmail($this->email, $request)->assertJsonPath('requests', null);
    })->with(['approved', 'denied']);

    it('does not decide a request for another email owned by the reviewer', function (): void {
        $other = Email::factory()->private()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'connected_account_id' => $this->account->id]);
        $request = askedOf($this->owner, $this->requester, $other);

        decideRequest($request, 'approved', $this->email)->assertOk()->assertJsonPath('status', 'warning');

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
        $this->assertDatabaseMissing('email_shares', ['email_id' => $other->id]);
    });

    it('does not claim success when accepting a request that is no longer pending', function (): void {
        $request = askedOf($this->owner, $this->requester, $this->email);
        inboxAccessRequestNotice($this->owner, $request);
        $request->update(['status' => EmailAccessRequestStatus::APPROVED]);
        NotificationFacade::fake();

        decideRequest($request, 'approved')->assertOk()->assertJson(['status' => 'warning', 'title' => __('filament/pages/email-access-requests.notifications.no_longer_pending')]);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('offers no overdue request to approve', function (): void {
        $request = EmailAccessRequest::factory()->overdue()->forTier(EmailPrivacyTier::FULL)->create(['requester_id' => $this->requester->id, 'owner_id' => $this->owner->id, 'email_id' => $this->email->getKey()]);
        NotificationFacade::fake();

        openedEmail($this->email)->assertJsonPath('requests', null);
        decideRequest($request, 'approved')->assertOk()->assertJson(['status' => 'warning', 'title' => __('filament/pages/email-access-requests.notifications.no_longer_pending')]);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });
});

describe('undo queued send', function (): void {
    it('says the email is already cancelled when undo is pressed twice', function (): void {
        $email = Email::factory()->outbound()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'connected_account_id' => $this->account->getKey(), 'status' => EmailStatus::QUEUED, 'scheduled_for' => now()->addSeconds(5)]);

        undoSend($email)->assertJson(['status' => 'success', 'title' => __('filament/concerns/email-compose.notifications.cancelled.title')]);
        undoSend($email)->assertJsonPath('title', __('filament/concerns/email-compose.notifications.cancelled.title'));

        expect($email->refresh()->status)->toBe(EmailStatus::CANCELLED);
    });

    it('says it is too late once the email is sent or sending', function (EmailStatus $status): void {
        $email = Email::factory()->outbound()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'connected_account_id' => $this->account->getKey(), 'status' => $status, 'scheduled_for' => now()->subSecond(), 'sent_at' => $status === EmailStatus::SENT ? now() : null]);

        undoSend($email)->assertJsonPath('title', __('filament/concerns/email-compose.notifications.too_late.title'));

        expect($email->refresh()->status)->toBe($status);
    })->with([EmailStatus::SENT, EmailStatus::SENDING]);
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

        undoSend($this->held);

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

    it('shows the held notice in the inbox with cancel until the email is sent', function (): void {
        resolve(QueuedSendNotifier::class)->sendHeld($this->held, $this->owner, 'Claude', 300);
        $inbox = route('app.frame.inbox.show', $this->workspace);

        $this->getJson($inbox)->assertOk()
            ->assertSee('Claude queued an email')
            ->assertSee(__('filament/concerns/email-compose.actions.cancel_send.label'));

        $this->held->update(['status' => EmailStatus::SENT]);
        $this->travelTo(now()->addSeconds(301));

        $this->getJson($inbox)->assertOk()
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
