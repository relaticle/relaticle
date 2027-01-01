<?php

declare(strict_types=1);

use App\Domain\Inbox\Actions\DecideInboxRequest;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Inbox\InboxRequests;
use App\Web\Inbox\Controllers\InboxController;
use App\Web\Inbox\Controllers\InboxRequestController;
use App\Web\Inbox\Presenters\InboxPanel;
use Filament\Notifications\Events\DatabaseNotificationsSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Inbox\EmailAccessRequestSource;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailParticipant;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Notifications\EmailAccessRespondedNotification;

mutates(
    DecideInboxRequest::class,
    EmailAccessRequest::class,
    EmailAccessRequestSource::class,
    EmailAccessRespondedNotification::class,
    InboxController::class,
    InboxPanel::class,
    InboxRequestController::class,
    InboxRequests::class,
);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    Feature::for(null)->activate(EmailIntegration::class);

    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->workspaceA = $this->user->currentWorkspace;
    $this->workspaceB = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $this->workspaceB->users()->attach($this->user, ['role' => 'member']);
    $this->user->switchWorkspace($this->workspaceA);

    $this->frame = "/app/{$this->workspaceA->slug}/frame";
    $this->inbox = fn (?User $viewer = null): TestResponse => $this->actingAs($viewer ?? $this->user)->getJson("{$this->frame}/inbox")->assertOk();
    $this->decide = fn (EmailAccessRequest|string $request, bool $approve, ?User $viewer = null): TestResponse => $this->actingAs($viewer ?? $this->user)
        ->putJson("{$this->frame}/requests/email_access/".($request instanceof EmailAccessRequest ? $request->getKey() : $request), ['approve' => $approve]);
    $this->notice = fn (User $viewer): array => ($this->inbox)($viewer)->json('days.0.rows.0');
});

function approvedJuneRenewalRequest(User $owner, Workspace $workspace, EmailPrivacyTier $tier): EmailAccessRequest
{
    $request = pendingEmailAccessRequest($owner, $workspace, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => $tier->value]);
    $request->requester->switchWorkspace($workspace);
    $request->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY, 'sent_at' => '2026-06-02 12:00:00']);
    EmailParticipant::factory()->from()->create(['email_id' => $request->email_id, 'name' => 'Alex Chen', 'email_address' => 'alex@globex.com']);

    test()->actingAs($owner)
        ->putJson("/app/{$workspace->slug}/frame/emails/{$request->email_id}/requests/{$request->id}", ['decision' => EmailAccessRequestStatus::APPROVED->value])
        ->assertOk();

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);

    return $request;
}

it('requires review of the exact email before sharing attachments', function (): void {
    $this->travelTo(now()->startOfSecond());
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');

    $shown = ($this->inbox)()->json('requests.0');

    expect($shown)
        ->title->toBe('Dana Whitfield requested the email and attachments')
        ->body->toBe('Confidential Thread')
        ->expires->toBe('Expires '.$request->deadline()->diffForHumans())
        ->detail->toStartWith('Full email and attachments')
        ->reviewEvent->toBe('review-email-access');

    ($this->decide)($request, true)->assertForbidden();

    expect($request->fresh()->isOpen())->toBeTrue();
});

it('keeps denial available without offering a share that privacy settings prevent', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);
    $request->email->update(['is_internal' => true]);
    $warning = __('filament/pages/record-emails.notifications.sharing_unavailable.title');

    expect(($this->inbox)()->json('requests.0'))->primary->toBeNull()->detail->toContain($warning);

    ($this->decide)($request, true)->assertOk()->assertJsonPath('decided', null);
    $this->putJson("{$this->frame}/emails/{$request->email_id}/requests/{$request->id}", ['decision' => 'approved'])->assertOk();

    expect($request->refresh()->isOpen())->toBeTrue()
        ->and(EmailShare::query()->exists())->toBeFalse();

    ($this->decide)($request, false)->assertJsonPath('decided.outcome.label', 'Denied');
    expect($request->refresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
});

it('leaves no blank line in the detail when the email has no sender or date', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'June renewal', 'Dana Whitfield');
    $request->email->update(['is_internal' => true, 'sent_at' => null]);

    ($this->inbox)()->assertJsonPath('requests.0.detail', __('filament/notifications/email-access-requested.level.full')."\n".__('filament/pages/record-emails.notifications.sharing_unavailable.title'));
});

it('names the requester, the scope and the share it offers', function (EmailPrivacyTier $tier, string $title, string $scope, string $share, ?string $review): void {
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => $tier->value]);

    expect(($this->inbox)()->json('requests.0'))
        ->title->toBe($title)
        ->detail->toStartWith($scope)
        ->primary->toBe($share)
        ->reviewEvent->toBe($review);
})->with([
    [EmailPrivacyTier::SUBJECT, 'Dana Whitfield requested the subject', 'Subject only', 'Share subject', null],
    [EmailPrivacyTier::FULL, 'Dana Whitfield requested the email and attachments', 'Full email and attachments', 'Review email', 'review-email-access'],
]);

it('identifies an approved email in the inbox of the requester', function (EmailPrivacyTier $tier): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, $tier);

    $row = ($this->notice)($request->requester);

    expect($row['body'])->toContain('June renewal', 'From Alex Chen', 'Jun 2');

    if ($tier === EmailPrivacyTier::FULL) {
        expect($row['title'])->toContain('shared the email and attachments')
            ->and($row['main'])->label->toBe('View email')->event->toBe('open-email-from-access-request')->url->toBeNull();
    } else {
        expect($row['title'])->toContain('shared the subject')
            ->and($row['main'])->label->toBe('View request')->url->toBe(EmailAccessRequest::sentUrl($this->workspaceA, $request->id));
    }

    expect($request->requester->notifications()->sole()->data)->toBe(['outcome' => 'approved']);
})->with([EmailPrivacyTier::FULL, EmailPrivacyTier::SUBJECT]);

it('flags changed access once a full grant drops to the subject', function (): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, EmailPrivacyTier::FULL);
    $request->email->shares()->update(['tier' => EmailPrivacyTier::SUBJECT]);

    $row = ($this->notice)($request->requester);

    expect($row['body'])->toContain('Access has changed', 'June renewal')
        ->and($row['main'])->label->toBe('View request')->url->toBe(EmailAccessRequest::sentUrl($this->workspaceA, $request->id));
});

it('keeps the subject request link when the grant widens to the full email', function (): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, EmailPrivacyTier::SUBJECT);
    $request->email->shares()->update(['tier' => EmailPrivacyTier::FULL]);

    $row = ($this->notice)($request->requester);

    expect($row['body'])->toContain('June renewal')->not->toContain('Access has changed')
        ->and($row['main'])->label->toBe('View request')->url->toBe(EmailAccessRequest::sentUrl($this->workspaceA, $request->id));
});

it('hides the subject and keeps the request link once the grant is revoked', function (EmailPrivacyTier $tier): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, $tier);
    $request->email->shares()->delete();

    $row = ($this->notice)($request->requester);

    expect($row['body'])->toContain('Access has changed', 'From Alex Chen')->not->toContain('June renewal')
        ->and($row['main'])->label->toBe('View request')->url->toBe(EmailAccessRequest::sentUrl($this->workspaceA, $request->id));
})->with([EmailPrivacyTier::FULL, EmailPrivacyTier::SUBJECT]);

it('reports a deleted email without the sender or the request link', function (): void {
    $request = approvedJuneRenewalRequest($this->user, $this->workspaceA, EmailPrivacyTier::FULL);
    $request->email->delete();

    $row = ($this->notice)($request->requester);

    expect($row['body'])->toContain('This email is unavailable')
        ->and(json_encode($row))->not->toContain('Alex Chen', 'request='.$request->id);
});

it('links to sent requests even without incoming requests', function (): void {
    ($this->inbox)()->assertJsonPath('history', [['url' => EmailAccessRequest::sentUrl($this->workspaceA), 'label' => 'Sent requests']]);
});

it('links a denial to the exact sent request without revealing the hidden subject', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Private renewal', 'Dana Whitfield');
    $request->requester->switchWorkspace($this->workspaceA);
    $request->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);

    ($this->decide)($request, false)->assertOk();

    $row = ($this->notice)($request->requester);

    expect($row['title'])->toContain('denied your request for the email and attachments')
        ->and(json_encode($row))->not->toContain('Private renewal')
        ->and($row['main'])->label->toBe('View request')->url->toBe(EmailAccessRequest::sentUrl($this->workspaceA, $request->id));
});

it('offers a new request after expiry until the requester sends it', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Private renewal', 'Dana Whitfield', attributes: ['expires_at' => now()->subMinute()]);
    $requester = $request->requester;
    $requester->switchWorkspace($this->workspaceA);
    $request->email->update(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY]);
    $this->artisan('email:expire-access-requests')->assertSuccessful();

    $row = ($this->notice)($requester);
    expect($row['main'])->label->toBe('Request again')->event->toBe('request-email-access')
        ->and(json_encode($row))->not->toContain('Private renewal');

    $this->getJson("{$this->frame}/inbox-emails/access/{$request->email_id}")->assertOk()->assertJsonPath('id', $request->email_id)->assertJsonMissingPath('notice');
    $this->postJson("{$this->frame}/emails/{$request->email_id}/requests", ['tier' => EmailPrivacyTier::SUBJECT->value])->assertOk();

    expect(($this->notice)($requester)['main']['label'])->toBe('View request')
        ->and($request->email->accessRequests()->open()->sole()->tier_requested)->toBe('subject');
});

it('reports the thirty day deadline of an undated open request', function (): void {
    $this->travelTo(now()->startOfSecond());
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', attributes: ['expires_at' => null]);

    ($this->inbox)()->assertJsonPath('requests.0.expires', 'Expires '.$request->created_at->addDays(EmailAccessRequest::EXPIRES_AFTER_DAYS)->diffForHumans());
});

it('never shows a request to its requester', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');

    ($this->inbox)($request->requester)->assertJsonPath('pending', 0)->assertJsonPath('requests', []);
});

it('leaves out decided and overdue requests', function (): void {
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Approved Thread', 'Dana Whitfield', EmailAccessRequestStatus::APPROVED);
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Overdue Thread', 'Priya Natarajan', attributes: ['expires_at' => now()->subMinute()]);

    ($this->inbox)()->assertJsonPath('pending', 0)->assertJsonPath('requests', []);
});

it('lists the newest request first', function (): void {
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Older Thread', 'Dana Whitfield');
    $this->travelTo(now()->addMinute());
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Newer Thread', 'Priya Natarajan', attributes: ['tier_requested' => 'subject']);

    expect(array_column(($this->inbox)()->json('requests'), 'title'))->toBe(['Priya Natarajan requested the subject', 'Dana Whitfield requested the email and attachments']);
});

it('shows nothing and refuses a decision while the email integration flag is off', function (bool $approve): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');
    Feature::for(null)->deactivate(EmailIntegration::class);

    ($this->inbox)()->assertJsonPath('pending', 0)->assertJsonPath('requests', []);
    ($this->decide)($request, $approve)->assertNotFound();

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
})->with(['approve' => true, 'deny' => false]);

it('shares the email with the requester when the request is approved, and not when it is denied', function (): void {
    Notification::fake();
    $approved = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Approved Thread', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);
    $denied = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Denied Thread', 'Priya Natarajan');

    ($this->decide)($approved, true)->assertOk();
    ($this->decide)($denied, false)->assertOk();

    expect(EmailShare::query()->where('email_id', $approved->email_id)->where('shared_with', $approved->requester_id)->exists())->toBeTrue()
        ->and(EmailShare::query()->where('email_id', $denied->email_id)->exists())->toBeFalse();
});

it('records no outcome for an overdue request and leaves it pending', function (bool $approve): void {
    Notification::fake();
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Overdue Thread', 'Dana Whitfield', attributes: ['expires_at' => now()->subMinute()]);

    ($this->decide)($request, $approve)->assertOk()->assertJsonPath('decided', null);

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
        ->and(EmailShare::query()->exists())->toBeFalse();
})->with(['approve' => true, 'deny' => false]);

it('keeps the query count constant from one pending request to three', function (): void {
    $queries = function (): int {
        ($this->inbox)();
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->inbox)()->assertOk();

        return count(DB::getQueryLog());
    };

    pendingEmailAccessRequest($this->user, $this->workspaceA, 'First Thread', 'Dana Whitfield');
    $withOne = $queries();

    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Second Thread', 'Priya Natarajan');
    pendingEmailAccessRequest($this->user, $this->workspaceA, 'Third Thread', 'Mira Okafor');

    expect($queries())->toBe($withOne);
});

it('does not approve a request whose email was deleted, and still denies it', function (): void {
    Notification::fake();
    $unapproved = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Gone Thread', 'Dana Whitfield');
    $undenied = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Also Gone Thread', 'Priya Natarajan');
    $unapproved->email->delete();
    $undenied->email->delete();

    ($this->decide)($unapproved, true)->assertOk()->assertJsonPath('decided', null);
    ($this->decide)($undenied, false)->assertOk()->assertJsonPath('decided', null)->assertJsonPath('inbox.requests', []);

    expect($unapproved->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)
        ->and($undenied->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
});

it('answers 404 for a request that belongs to another owner', function (): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);
    $other = User::factory()->create(['current_workspace_id' => $this->workspaceA->id]);
    $this->workspaceA->users()->attach($other, ['role' => 'admin']);

    ($this->decide)($request, true, $other)->assertNotFound();

    expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING);
});

it('answers 404 for an unknown kind of request', function (): void {
    $this->actingAs($this->user)->putJson("{$this->frame}/requests/workspace_join/any", ['approve' => true])->assertNotFound();
});

describe('owner inbox', function (): void {
    beforeEach(function (): void {
        $this->ownerChannel = 'private-App.Models.User.'.$this->user->getKey();
        $this->sentToOwner = fn (): bool => Event::dispatched(DatabaseNotificationsSent::class, fn (DatabaseNotificationsSent $event): bool => $event->broadcastOn() === $this->ownerChannel)->isNotEmpty();
    });

    it('refreshes when a member asks for access to an email', function (): void {
        Notification::fake();
        $existing = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield', EmailAccessRequestStatus::CANCELLED);
        $email = $existing->email;
        $email->forceFill(['privacy_tier' => EmailPrivacyTier::METADATA_ONLY])->save();
        $person = People::factory()->create(['workspace_id' => $this->workspaceA->id, 'creator_id' => $this->user->id]);
        $person->emails()->attach($email->getKey());
        $requester = $existing->requester;
        $requester->forceFill(['current_workspace_id' => $this->workspaceA->id])->save();
        Event::fake([DatabaseNotificationsSent::class]);

        $this->actingAs($requester)->postJson("{$this->frame}/emails/{$email->getKey()}/requests", ['tier' => EmailPrivacyTier::FULL->value])->assertOk();

        expect(($this->sentToOwner)())->toBeTrue();
    });

    it('refreshes when the requester cancels', function (): void {
        $request = pendingEmailAccessRequest($this->user, $this->workspaceA, 'Confidential Thread', 'Dana Whitfield');
        $request->requester->forceFill(['current_workspace_id' => $this->workspaceA->id])->save();
        Event::fake([DatabaseNotificationsSent::class]);

        $this->actingAs($request->requester)->deleteJson("{$this->frame}/emails/{$request->email_id}/requests/{$request->id}")->assertOk();

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::CANCELLED)
            ->and(($this->sentToOwner)())->toBeTrue();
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
