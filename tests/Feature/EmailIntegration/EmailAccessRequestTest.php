<?php

declare(strict_types=1);

use App\Enums\Notifications\NotificationReason;
use App\Models\ActivityLog\Activity;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Relaticle\EmailIntegration\Actions\ApproveEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\CancelEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\DecideEmailAccessRequest;
use Relaticle\EmailIntegration\Actions\DenyEmailAccessRequestAction;
use Relaticle\EmailIntegration\Actions\RequestEmailAccessAction;
use Relaticle\EmailIntegration\Console\Commands\ExpireEmailAccessRequestsCommand;
use Relaticle\EmailIntegration\Enums\AccessApprovalOutcome;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Controllers\EmailSharingController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Notifications\EmailAccessRequestedNotification;
use Relaticle\EmailIntegration\Notifications\EmailAccessRespondedNotification;
use Relaticle\EmailIntegration\Notifications\EmailSharedNotification;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;
use Relaticle\EmailIntegration\Services\PrivacyService;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    ApproveEmailAccessRequestAction::class,
    DecideEmailAccessRequest::class,
    CancelEmailAccessRequestAction::class,
    DenyEmailAccessRequestAction::class,
    RequestEmailAccessAction::class,
    EmailAccessRequestedNotification::class,
    EmailAccessRespondedNotification::class,
    ExpireEmailAccessRequestsCommand::class,
    EmailAccessRequestController::class,
    EmailSharingController::class,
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
        'subject' => 'Confidential Thread',
    ]);
});

describe('ApproveEmailAccessRequestAction', function (): void {
    it('shares the email with the requester at the requested tier', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        $this->assertDatabaseHas('email_shares', [
            'email_id' => $this->email->getKey(),
            'shared_with' => $this->requester->id,
            'tier' => EmailPrivacyTier::FULL->value,
        ]);
        expect($this->requester->can('viewBody', $this->email->fresh()))->toBeTrue();
    });

    it('does not approve or leave a share when the workspace protects the sender during review', function (): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
        EmailParticipant::factory()->from()->create(['email_id' => $this->email->id, 'email_address' => 'clara@northwind.test']);
        expect($this->requester->can('requestAccess', $this->email))->toBeTrue();
        Notification::fake();
        $request = resolve(RequestEmailAccessAction::class)->execute($this->email, $this->requester, EmailPrivacyTier::FULL);
        $opened = route('app.frame.emails.show', ['workspace' => $this->workspace, 'email' => $this->email, 'request' => $request->id]);
        $this->getJson($opened)->assertOk()->assertJsonPath('requests.items.0.name', $this->requester->name);

        WorkspaceEmailBlocklist::factory()->protected()->email('clara@northwind.test')->create([
            'workspace_id' => $this->workspace->id,
            'created_by' => $this->owner->id,
        ]);
        $this->app->forgetInstance(EmailVisibilityService::class);

        $this->putJson(route('app.frame.emails.requests.update', ['workspace' => $this->workspace, 'email' => $this->email, 'accessRequest' => $request]), ['decision' => 'approved'])
            ->assertOk()
            ->assertJson(['status' => 'warning', 'title' => __('filament/pages/record-emails.notifications.sharing_unavailable.title')]);

        expect($this->requester->can('viewBody', $this->email->fresh()))->toBeFalse();
        $this->assertDatabaseMissing('email_shares', ['email_id' => $this->email->id]);
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
        Notification::assertNotSentTo($this->requester, EmailAccessRespondedNotification::class);
        $this->getJson($opened)->assertOk()->assertJsonPath('requests.items.0.id', $request->id);
    });

    it('keeps full access when the owner approves an earlier subject request', function (bool $direct): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        Notification::fake();
        $email = ['workspace' => $this->workspace, 'email' => $this->email];

        $this->putJson(route('app.frame.emails.sharing.update', $email), [
            'tier' => $direct ? EmailPrivacyTier::METADATA_ONLY->value : EmailPrivacyTier::FULL->value,
            'shares' => $direct ? [['shared_with' => [$this->requester->id], 'tier' => EmailPrivacyTier::FULL->value]] : [],
        ])->assertOk()->assertJsonPath('status', 'success');

        $privacy = resolve(PrivacyService::class);
        expect($privacy->effectiveTier($this->email->fresh(), $this->requester))->toBe(EmailPrivacyTier::FULL);

        $this->putJson(route('app.frame.emails.requests.update', [...$email, 'accessRequest' => $request]), ['decision' => 'approved'])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
        expect($privacy->effectiveTier($this->email->fresh(), $this->requester))->toBe(EmailPrivacyTier::FULL);
        expect($this->email->shares()->sole()->tier)->toBe(EmailPrivacyTier::FULL->value);
        Notification::assertSentToTimes($this->requester, EmailSharedNotification::class, $direct ? 1 : 0);
        Notification::assertSentToTimes($this->requester, EmailAccessRespondedNotification::class, 1);

        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);

        expect($privacy->effectiveTier($this->email->fresh(), $this->requester))->toBe(EmailPrivacyTier::FULL);
    })->with(['direct share' => true, 'email default' => false]);

    it('updates request status to APPROVED', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
    });

    it('keeps an archived legacy request notice when approved', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        $inbox = inboxAccessRequestNotice($this->owner, $request);
        $bell = bellAccessRequestNotice($this->owner, $request);
        $inbox->update(['archived_at' => now()]);
        $bell->update(['archived_at' => now()]);

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        expect($this->owner->notifications()->pluck('id')->all())->toEqualCanonicalizing([$inbox->getKey(), $bell->getKey()]);
    });

    it('sends a notification to the requester', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertSentTo($this->requester, EmailAccessRespondedNotification::class);
    });

    it('does nothing when request is already approved', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        inboxAccessRequestNotice($this->owner, $request);
        $request->update(['status' => EmailAccessRequestStatus::APPROVED]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertNothingSent();
        expect(EmailShare::query()->where('email_id', $this->email->getKey())->count())->toBe(0)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('does nothing when request is already denied', function (): void {
        $request = EmailAccessRequest::factory()->denied()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertNothingSent();
        expect(EmailShare::query()->where('email_id', $this->email->getKey())->count())->toBe(0);
    });

    it('aborts with 403 when actor is not the owner', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $intruder = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        inboxAccessRequestNotice($this->owner, $request);

        Notification::fake();

        expect(fn () => resolve(ApproveEmailAccessRequestAction::class)->execute($request, $intruder))
            ->toThrow(HttpException::class);

        Notification::assertNothingSent();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
        expect(EmailShare::query()->where('email_id', $this->email->getKey())->count())->toBe(0)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('approves when the requester switched workspaces but remains on the email team', function (): void {
        $otherTeam = Workspace::factory()->create();
        $otherTeam->users()->attach($this->requester, ['role' => 'member']);
        $this->requester->forceFill(['current_workspace_id' => $otherTeam->getKey()])->save();

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
    });

    it('aborts with 403 when the requester left the email team', function (): void {
        $this->workspace->users()->detach($this->requester);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        expect(fn () => resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner))
            ->toThrow(HttpException::class);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
        expect(EmailShare::query()->where('email_id', $this->email->getKey())->count())->toBe(0);
    });

    it('records who decided and when', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        $request->refresh();

        expect($request->decided_by)->toBe($this->owner->getKey())
            ->and($request->decided_at)->not->toBeNull()
            ->and(Activity::query()->where('subject_id', $request->getKey())->where('event', 'approved')->count())->toBe(1);
    });

    it('lets one decision win when the same request is decided twice', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        $staleCopy = EmailAccessRequest::query()->findOrFail($request->getKey());

        Notification::fake();

        $outcomes = [
            resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner),
            resolve(ApproveEmailAccessRequestAction::class)->execute($staleCopy, $this->owner),
            resolve(DenyEmailAccessRequestAction::class)->execute($staleCopy, $this->owner),
        ];

        expect($outcomes)->toBe([AccessApprovalOutcome::Approved, AccessApprovalOutcome::NoLongerPending, false]);
        Notification::assertSentToTimes($this->requester, EmailAccessRespondedNotification::class, 1);
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED)
            ->and(EmailShare::query()->where('email_id', $this->email->getKey())->count())->toBe(1);
    });

    it('does not approve an expired request', function (): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
        $request = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        $this->travelTo(now()->addDays(EmailAccessRequest::EXPIRES_AFTER_DAYS)->addMinute());

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertNothingSent();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
            ->and(EmailShare::query()->where('email_id', $this->email->getKey())->count())->toBe(0);
    });

    it('still approves a pending request that has no deadline', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
            'expires_at' => null,
        ]);

        Notification::fake();

        expect(resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner))->toBe(AccessApprovalOutcome::Approved);
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
    });

    it('reports that an overdue request was not approved', function (): void {
        $request = EmailAccessRequest::factory()->overdue()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        expect(resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner))->toBe(AccessApprovalOutcome::NoLongerPending);
    });
});

describe('DenyEmailAccessRequestAction', function (): void {
    it('updates request status to DENIED', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
    });

    it('sends a notification to the requester', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertSentTo($this->requester, EmailAccessRespondedNotification::class);
    });

    it('does not create a share', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        expect(EmailShare::query()->where('email_id', $this->email->getKey())->count())->toBe(0);
    });

    it('does nothing when request is already approved', function (): void {
        $request = EmailAccessRequest::factory()->approved()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertNothingSent();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
    });

    it('does nothing when request is already denied', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        inboxAccessRequestNotice($this->owner, $request);
        $request->update(['status' => EmailAccessRequestStatus::DENIED]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertNothingSent();
        expect($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('aborts with 403 when actor is not the owner', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $intruder = User::factory()->create(['current_workspace_id' => $this->workspace->id]);

        Notification::fake();

        expect(fn () => resolve(DenyEmailAccessRequestAction::class)->execute($request, $intruder))
            ->toThrow(HttpException::class);

        Notification::assertNothingSent();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });

    it('records who decided and when', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        $request->refresh();

        expect($request->decided_by)->toBe($this->owner->getKey())
            ->and($request->decided_at)->not->toBeNull()
            ->and(Activity::query()->where('subject_id', $request->getKey())->where('event', 'denied')->count())->toBe(1);
    });

    it('does not deny an expired request', function (): void {
        $request = EmailAccessRequest::factory()->overdue()->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertNothingSent();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
    });

    it('reports whether it decided', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        $staleCopy = EmailAccessRequest::query()->findOrFail($request->getKey());

        Notification::fake();

        expect(resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner))->toBeTrue()
            ->and(resolve(DenyEmailAccessRequestAction::class)->execute($staleCopy, $this->owner))->toBeFalse();
    });
});

describe('CancelEmailAccessRequestAction', function (): void {
    it('keeps the request as cancelled', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester);

        $request->refresh();

        expect($request->status)->toBe(EmailAccessRequestStatus::CANCELLED)
            ->and($request->decided_by)->toBe($this->requester->getKey())
            ->and($request->decided_at)->not->toBeNull();
    });

    it('logs the cancellation against the requester', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester);

        $logged = Activity::query()->where('subject_id', $request->getKey())->where('event', 'cancelled')->get();

        expect($logged)->toHaveCount(1)
            ->and($logged->first()->causer_id)->toBe($this->requester->getKey());
    });

    it('does nothing when request is already approved', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        inboxAccessRequestNotice($this->owner, $request);
        $request->update(['status' => EmailAccessRequestStatus::APPROVED]);

        resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester);

        expect(EmailAccessRequest::query()->whereKey($request->getKey())->exists())->toBeTrue();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(1);
    });

    it('does nothing when request is already denied', function (): void {
        $request = EmailAccessRequest::factory()->denied()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester);

        expect(EmailAccessRequest::query()->whereKey($request->getKey())->exists())->toBeTrue();
        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
    });

    it('aborts when the actor is not the requester', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        expect(fn () => resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->owner))
            ->toThrow(HttpException::class);

        expect(EmailAccessRequest::query()->whereKey($request->getKey())->exists())->toBeTrue();
    });

    it('does not cancel a request someone else decided first', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        $staleCopy = EmailAccessRequest::query()->findOrFail($request->getKey());

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);
        resolve(CancelEmailAccessRequestAction::class)->execute($staleCopy, $this->requester);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
    });

    it('reports whether it cancelled', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        expect(resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester))->toBeTrue()
            ->and(resolve(CancelEmailAccessRequestAction::class)->execute($request, $this->requester))->toBeFalse();
    });
});

describe('RequestEmailAccessAction', function (): void {
    beforeEach(function (): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
    });

    it('creates a pending access request for a team member', function (): void {
        Notification::fake();

        $request = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        expect($request)->not->toBeNull()
            ->and($request->status)->toBe(EmailAccessRequestStatus::PENDING)
            ->and($request->owner_id)->toBe($this->owner->id);
    });

    it('does not create a second pending request for the same email', function (): void {
        Notification::fake();

        $first = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        $second = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::SUBJECT);

        expect($first)->not->toBeNull()
            ->and($second)->toBeNull()
            ->and(EmailAccessRequest::query()->where('email_id', $this->email->getKey())->count())->toBe(1)
            ->and($first?->fresh()?->tier_requested)->toBe(EmailPrivacyTier::FULL->value);

        Notification::assertSentToTimes($this->owner, EmailAccessRequestedNotification::class, 1);
    });

    it('keeps one pending request and one owner notice when two requests race', function (): void {
        Notification::fake();
        $action = resolve(RequestEmailAccessAction::class);
        $racing = true;

        DB::listen(function (QueryExecuted $query) use (&$racing, $action): void {
            if (! $racing || ! str_starts_with($query->sql, 'select exists') || ! str_contains($query->sql, 'from "email_access_requests"')) {
                return;
            }

            $racing = false;
            $action->execute($this->email, $this->requester, EmailPrivacyTier::FULL);
        });

        $loser = $action->execute($this->email, $this->requester, EmailPrivacyTier::SUBJECT);

        expect($loser)->toBeNull()
            ->and(EmailAccessRequest::query()->where('email_id', $this->email->getKey())->where('requester_id', $this->requester->id)->open()->count())->toBe(1);

        Notification::assertSentToTimes($this->owner, EmailAccessRequestedNotification::class, 1);
    });

    it('aborts with 403 when the requester is not in the email\'s team', function (): void {
        $outsider = User::factory()->withWorkspace()->create();

        expect($outsider->current_workspace_id)->not->toBe($this->workspace->id);

        expect(fn () => resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $outsider, EmailPrivacyTier::FULL))
            ->toThrow(HttpException::class);

        expect(EmailAccessRequest::query()->where('email_id', $this->email->getKey())->count())->toBe(0);
    });

    it('aborts with 403 when the requester cannot request access to the email', function (): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::PRIVATE]);

        expect($this->requester->can('requestAccess', $this->email))->toBeFalse()
            ->and($this->requester->can('viewBody', $this->email))->toBeFalse();

        expect(fn () => resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL))
            ->toThrow(HttpException::class);

        expect(EmailAccessRequest::query()->where('email_id', $this->email->getKey())->count())->toBe(0);
    });

    it('aborts with 403 when the requester already holds the requested access', function (EmailPrivacyTier $held, EmailPrivacyTier $requested): void {
        EmailShare::factory()->tier($held)->create([
            'email_id' => $this->email->getKey(),
            'shared_by' => $this->owner->id,
            'shared_with' => $this->requester->id,
        ]);

        expect(fn () => resolve(RequestEmailAccessAction::class)
            ->execute($this->email->fresh(), $this->requester, $requested))
            ->toThrow(HttpException::class);

        expect(EmailAccessRequest::query()->where('email_id', $this->email->getKey())->count())->toBe(0);
    })->with([
        'subject share asking for the subject' => [EmailPrivacyTier::SUBJECT, EmailPrivacyTier::SUBJECT],
        'full share asking for the full email' => [EmailPrivacyTier::FULL, EmailPrivacyTier::FULL],
    ]);

    it('opens a request for the full email when the requester holds only the subject', function (): void {
        Notification::fake();
        EmailShare::factory()->tier(EmailPrivacyTier::SUBJECT)->create([
            'email_id' => $this->email->getKey(),
            'shared_by' => $this->owner->id,
            'shared_with' => $this->requester->id,
        ]);

        $request = resolve(RequestEmailAccessAction::class)
            ->execute($this->email->fresh(), $this->requester, EmailPrivacyTier::FULL);

        expect($request?->tier_requested)->toBe(EmailPrivacyTier::FULL->value)
            ->and(EmailAccessRequest::query()->where('email_id', $this->email->getKey())->count())->toBe(1);
    });

    it('stores the email workspace and a thirty day expiry', function (): void {
        Notification::fake();

        $this->travelTo(now()->startOfSecond());

        $request = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        expect($request->workspace_id)->toBe($this->workspace->getKey())
            ->and($request->expires_at->equalTo(now()->addDays(30)))->toBeTrue();
    });

    it('allows a new request once the previous one ended', function (string $ending): void {
        Notification::fake();

        $first = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        match ($ending) {
            'cancelled' => resolve(CancelEmailAccessRequestAction::class)->execute($first, $this->requester),
            'denied' => resolve(DenyEmailAccessRequestAction::class)->execute($first, $this->owner),
            'expired' => $this->travelTo(now()->addDays(EmailAccessRequest::EXPIRES_AFTER_DAYS)->addMinute()),
        };

        $second = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::SUBJECT);

        expect($second)->not->toBeNull()
            ->and($second->getKey())->not->toBe($first->getKey());
    })->with(['cancelled', 'denied', 'expired']);

    it('closes an overdue request without telling the requester when they ask again', function (): void {
        Notification::fake();

        $first = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        $this->travelTo(now()->addDays(EmailAccessRequest::EXPIRES_AFTER_DAYS)->addMinute());

        resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::SUBJECT);

        $this->artisan('email:expire-access-requests')->expectsOutputToContain('Expired 0 access request(s).');

        expect($first->fresh()->status)->toBe(EmailAccessRequestStatus::EXPIRED);

        Notification::assertNotSentTo($this->requester, EmailAccessRespondedNotification::class);
    });
});

describe('EmailAccessRequestedNotification', function (): void {
    beforeEach(function (): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
    });

    it('mails the owner and stores no database row', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $notification = new EmailAccessRequestedNotification($request);

        $this->owner->notify($notification);

        expect($notification->via($this->owner))->toBe(['mail'])
            ->and($this->owner->notifications()->count())->toBe(0);
    });

    it('sends the owner mail when the Email access email preference is on', function (): void {
        Notification::fake();

        resolve(RequestEmailAccessAction::class)->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        Notification::assertSentTo($this->owner, EmailAccessRequestedNotification::class, fn (EmailAccessRequestedNotification $notification): bool => $notification->via($this->owner) === ['mail']);
    });

    it('sends no mail when the Email access email preference is off', function (): void {
        Notification::fake();
        $this->owner->update(['notification_preferences' => ['email_access' => ['email' => false]]]);

        resolve(RequestEmailAccessAction::class)->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        Notification::assertNothingSent();
    });

    it('names the requester and links to that exact review in the mail', function (): void {
        $this->requester->update(['name' => 'Dana *Whitfield*']);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $mail = new EmailAccessRequestedNotification($request->fresh())->toMail($this->owner);

        expect($mail->subject)->toBe('Dana *Whitfield* requested email access')
            ->and($mail->introLines)->toContain('Dana \\*Whitfield\\* asked for access to one of your emails.')
            ->and($mail->introLines)->toContain('Subject: Confidential Thread')
            ->and($mail->introLines)->toContain('Requested: Full email and attachments')
            ->and($mail->actionUrl)->toBe(route('app.home', ['workspace' => $this->workspace, 'reviewEmail' => $request->id]));
    });

    it('sends no mail once the owner can no longer read the email', function (string $change): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        $notification = new EmailAccessRequestedNotification($request->fresh());

        expect($notification->shouldSend($this->owner, 'mail'))->toBeTrue();

        if ($change === 'deleted') {
            $this->email->delete();
        } else {
            EmailParticipant::factory()->from()->create(['email_id' => $this->email->id, 'email_address' => 'clara@northwind.test']);
            WorkspaceEmailBlocklist::factory()->blocked()->email('clara@northwind.test')->create([
                'workspace_id' => $this->workspace->id,
                'created_by' => $this->owner->id,
            ]);
            $this->app->forgetInstance(EmailVisibilityService::class);
        }

        expect(new EmailAccessRequestedNotification($request->fresh())->shouldSend($this->owner, 'mail'))->toBeFalse();
    })->with(['deleted', 'sender blocked']);

    it('sends no mail once the request is decided before the job runs', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
            'status' => EmailAccessRequestStatus::DENIED,
        ]);

        expect(new EmailAccessRequestedNotification($request)->shouldSend($this->owner, 'mail'))->toBeFalse();
    });

    it('mails only while the request is still pending when the queued job runs', function (): void {
        Queue::fake();
        $sent = 0;
        Event::listen(MessageSent::class, function () use (&$sent): void {
            $sent++;
        });

        $request = resolve(RequestEmailAccessAction::class)
            ->execute($this->email, $this->requester, EmailPrivacyTier::FULL);

        $queued = Queue::pushed(
            SendQueuedNotifications::class,
            fn (SendQueuedNotifications $job): bool => $job->notification instanceof EmailAccessRequestedNotification,
        )->sole();

        unserialize(serialize($queued))->handle(resolve(ChannelManager::class));

        expect($sent)->toBe(1);

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        unserialize(serialize($queued))->handle(resolve(ChannelManager::class));

        expect($sent)->toBe(1)
            ->and($this->owner->notifications()->where('type', EmailAccessRequestedNotification::class)->count())->toBe(0);
    });

    it('keeps quotes and ampersands readable in the mail', function (): void {
        $this->requester->update(['name' => "Dana O'Brien"]);
        $this->email->update(['subject' => "Let's meet about Q&A <draft>"]);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $html = (string) new EmailAccessRequestedNotification($request->fresh())->toMail($this->owner)->render();

        expect($html)->toContain("Dana O'Brien")
            ->toContain("Let's meet about Q&amp;A &lt;draft&gt;")
            ->not->toContain('&amp;#039;')
            ->not->toContain('&amp;amp;')
            ->not->toContain('&amp;lt;');
    });
});

describe('EmailAccessRespondedNotification', function (): void {
    it('translates the response notice', function (string $status, string $title, string $body): void {
        $this->owner->update(['name' => 'Mira Okafor']);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $action = $status === 'approved' ? ApproveEmailAccessRequestAction::class : DenyEmailAccessRequestAction::class;
        resolve($action)->execute($request, $this->owner);

        $row = $this->requester->notifications()->sole();
        $presented = EmailAccessRespondedNotification::present($row);

        expect($row->workspace_id)->toBe($this->workspace->getKey())
            ->and($row->actor_id)->toBe($this->owner->getKey())
            ->and($row->subject_id)->toBe($request->getKey())
            ->and($row->reason)->toBe(NotificationReason::Requested)
            ->and($presented->getTitle())->toBe($title)
            ->and($presented->getBody())->toBe($body);
    })->with([
        'approved' => ['approved', 'Email access approved', 'Mira Okafor approved your request.'],
        'denied' => ['denied', 'Email access denied', 'Mira Okafor denied your request.'],
    ]);

    it('mails the outcome with the subject and a reader link once the requester can read the email', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertSentTo($this->requester, EmailAccessRespondedNotification::class, function (EmailAccessRespondedNotification $notification, array $channels): bool {
            $mail = $notification->toMail($this->requester);
            $html = (string) $mail->render();

            return in_array('mail', $channels, true)
                && $mail->subject === 'Email access approved'
                && str_contains($html, 'Confidential Thread')
                && $mail->actionText === 'View email'
                && str_contains($mail->actionUrl, 'email='.$this->email->getKey());
        });
    });

    it('mails an approval as unavailable once the requester can no longer see the email', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        Notification::fake();
        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);
        $this->email->shares()->delete();

        $mail = new EmailAccessRespondedNotification($request->fresh())->toMail($this->requester);

        expect($mail->introLines)->toContain(__('filament/notifications/email-access-responded.unavailable'))
            ->and($mail->actionText)->toBe(__('filament/notifications/email-access-responded.view_request'))
            ->and($mail->actionUrl)->toBe(EmailAccessRequest::sentUrl($this->workspace, $request->id))
            ->and((string) $mail->render())->not->toContain('Confidential Thread');
    });

    it('links an approved subject request to the sent request even when the requester can read the email', function (): void {
        $this->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        Notification::fake();
        resolve(ApproveEmailAccessRequestAction::class)->execute($request, $this->owner);
        $this->email->shares()->update(['tier' => EmailPrivacyTier::FULL->value]);

        expect($this->requester->can('viewBody', $this->email->fresh()))->toBeTrue();

        $mail = new EmailAccessRespondedNotification($request->fresh())->toMail($this->requester);

        expect($mail->actionUrl)->toBe(EmailAccessRequest::sentUrl($this->workspace, $request->id))
            ->and($mail->actionUrl)->not->toBe($this->email->appUrl(openReader: true))
            ->and((string) $mail->render())->toContain('Confidential Thread');
    });

    it('mails a denial without the subject and links to the sent request', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertSentTo($this->requester, EmailAccessRespondedNotification::class, function (EmailAccessRespondedNotification $notification): bool {
            $mail = $notification->toMail($this->requester);

            return $mail->subject === 'Email access denied'
                && ! str_contains((string) $mail->render(), 'Confidential Thread')
                && $mail->actionText === 'View request'
                && $mail->actionUrl === EmailAccessRequest::sentUrl($this->workspace, $notification->request->id)
                && ! str_contains($mail->actionUrl, 'email=');
        });
    });

    it('escapes Markdown in the owner name', function (): void {
        $this->owner->update(['name' => '[x](https://evil.example)']);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertSentTo($this->requester, EmailAccessRespondedNotification::class, fn (EmailAccessRespondedNotification $notification): bool => ! str_contains((string) $notification->toMail($this->requester)->render(), '<a href="https://evil.example'));
    });

    it('sends the outcome mail only while the Email channel of Email access is on', function (): void {
        $this->requester->update(['notification_preferences' => ['email_access' => ['email' => false]]]);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        Notification::fake();

        resolve(DenyEmailAccessRequestAction::class)->execute($request, $this->owner);

        Notification::assertSentTo($this->requester, EmailAccessRespondedNotification::class, fn (EmailAccessRespondedNotification $notification, array $channels): bool => array_values($channels) === ['database']);
    });

    it('presents an expired request in gray', function (): void {
        $this->owner->update(['name' => 'Mira Okafor']);

        $request = EmailAccessRequest::factory()->overdue()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $this->artisan('email:expire-access-requests')->assertSuccessful();

        $row = $this->requester->notifications()->sole();
        $presented = EmailAccessRespondedNotification::present($row);

        expect($row->data)->toBe(['outcome' => 'expired'])
            ->and($row->subject_id)->toBe($request->getKey())
            ->and($presented->getTitle())->toBe('Email access request expired')
            ->and($presented->getBody())->toBe('Mira Okafor did not respond in time.')
            ->and($presented->getColor())->toBe('gray');
    });

    it('still sends the denial notice after the mailbox is disconnected', function (): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $this->account->delete();

        expect($request->fresh()->email)->toBeNull();

        resolve(DenyEmailAccessRequestAction::class)->execute($request->fresh(), $this->owner);

        $row = $this->requester->notifications()->sole();

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED)
            ->and($row->type)->toBe(EmailAccessRespondedNotification::class)
            ->and($row->workspace_id)->toBe($this->workspace->getKey());
    });

    it('presents a response notice written before outcomes were stored', function (): void {
        $this->owner->update(['name' => 'Mira Okafor']);

        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $row = NotificationRow::factory()->create([
            'type' => EmailAccessRespondedNotification::class,
            'notifiable_type' => $this->requester->getMorphClass(),
            'notifiable_id' => $this->requester->getKey(),
            'actor_id' => $this->owner->getKey(),
            'subject_type' => $request->getMorphClass(),
            'subject_id' => $request->getKey(),
            'data' => ['approved' => true],
        ]);

        $presented = EmailAccessRespondedNotification::present($row);

        expect($presented->getTitle())->toBe('Email access approved')
            ->and($presented->getBody())->toBe('Mira Okafor approved your request.');
    });
});

describe('open requests', function (): void {
    it('counts a pending request until its deadline and one without a deadline', function (): void {
        $make = fn (array $state): EmailAccessRequest => EmailAccessRequest::factory()->create([
            'requester_id' => User::factory()->create(['current_workspace_id' => $this->workspace->id])->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
            ...$state,
        ]);

        $current = $make([]);
        $noDeadline = $make(['expires_at' => null]);
        $overdue = $make(['expires_at' => now()->subMinute()]);
        $denied = $make(['status' => EmailAccessRequestStatus::DENIED]);

        expect(EmailAccessRequest::query()->open()->pluck('id')->sort()->values()->all())
            ->toBe(collect([$current, $noDeadline])->pluck('id')->sort()->values()->all())
            ->and(EmailAccessRequest::query()->pendingIncomingFor($this->owner, $this->workspace)->count())->toBe(2)
            ->and([$current->isOpen(), $noDeadline->isOpen(), $overdue->isOpen(), $denied->isOpen()])->toBe([true, true, false, false]);
    });
});

describe('email:expire-access-requests', function (): void {
    it('expires a request without a deadline thirty days after it was made', function (): void {
        $undated = EmailAccessRequest::factory()->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
            'expires_at' => null,
        ]);

        $this->travelTo(now()->addDays(EmailAccessRequest::EXPIRES_AFTER_DAYS - 1));
        $this->artisan('email:expire-access-requests')->expectsOutputToContain('Expired 0 access request(s).');

        expect($undated->fresh()->isOpen())->toBeTrue();

        $this->travelTo(now()->addDays(2));
        $this->artisan('email:expire-access-requests')->expectsOutputToContain('Expired 1 access request(s).');

        expect($undated->fresh()->status)->toBe(EmailAccessRequestStatus::EXPIRED);
    });

    it('expires only overdue pending requests and tells the requester once', function (): void {
        $overdue = EmailAccessRequest::factory()->overdue()->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        $current = EmailAccessRequest::factory()->create([
            'requester_id' => User::factory()->create(['current_workspace_id' => $this->workspace->id])->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);
        $denied = EmailAccessRequest::factory()->denied()->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
            'expires_at' => now()->subDay(),
        ]);
        $noDeadline = EmailAccessRequest::factory()->create([
            'requester_id' => User::factory()->create(['current_workspace_id' => $this->workspace->id])->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
            'expires_at' => null,
        ]);
        $this->artisan('email:expire-access-requests')
            ->expectsOutputToContain("Expiring access request `{$overdue->getKey()}`")
            ->expectsOutputToContain('Expired 1 access request(s).')
            ->assertSuccessful();

        $overdue->refresh();

        expect($overdue->status)->toBe(EmailAccessRequestStatus::EXPIRED)
            ->and($overdue->decided_at)->not->toBeNull()
            ->and($overdue->decided_by)->toBeNull()
            ->and($current->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
            ->and($noDeadline->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
            ->and($denied->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED)
            ->and($this->requester->notifications()->where('type', EmailAccessRespondedNotification::class)->count())->toBe(1);

        $this->artisan('email:expire-access-requests')
            ->expectsOutputToContain('Expired 0 access request(s).')
            ->assertSuccessful();

        expect($this->requester->notifications()->where('type', EmailAccessRespondedNotification::class)->count())->toBe(1);
    });

    it('logs the expiry with no causer', function (): void {
        $overdue = EmailAccessRequest::factory()->overdue()->create([
            'requester_id' => $this->requester->id,
            'owner_id' => $this->owner->id,
            'email_id' => $this->email->getKey(),
        ]);

        $this->artisan('email:expire-access-requests')->assertSuccessful();

        $logged = Activity::query()->where('subject_id', $overdue->getKey())->where('event', 'expired')->get();

        expect($logged)->toHaveCount(1)
            ->and($logged->first()->causer_id)->toBeNull();
    });
});
