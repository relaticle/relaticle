<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Presenters\AccessRequestRows;
use Relaticle\EmailIntegration\Inbox\EmailAccessRequestSource;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailShare;
use Relaticle\EmailIntegration\Notifications\EmailAccessRespondedNotification;
use Relaticle\EmailIntegration\Queries\AccessRequestsQuery;
use Relaticle\EmailIntegration\Services\EmailSearchService;

mutates(EmailAccessRequestController::class, AccessRequestRows::class, AccessRequestsQuery::class, EmailSearchService::class, EmailAccessRequest::class, EmailAccessRequestSource::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    $this->url = route('app.workspace.email.access-requests', $this->workspace);
    $this->sent = "{$this->url}?tableFilters[direction][value]=outgoing";

    $this->account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
    ]));

    $this->email = Email::factory()->private()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->user->id,
        'connected_account_id' => $this->account->getKey(),
    ]);

    $this->teammate = function (string $name = 'Pat Owner'): User {
        $teammate = User::factory()->create(['current_workspace_id' => $this->workspace->id, 'name' => $name]);
        $this->workspace->users()->attach($teammate, ['role' => 'member']);

        return $teammate;
    };
});

function emailOfTeammate(User $owner, array $values = []): Email
{
    $mailbox = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => test()->workspace->id, 'user_id' => $owner->id]));

    return Email::factory()->create(['workspace_id' => test()->workspace->id, 'user_id' => $owner->id, 'connected_account_id' => $mailbox->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY, ...$values]);
}

function requestRows(string $url): Collection
{
    return collect(test()->get($url)->assertOk()->inertiaProps('list.data'));
}

function decideAccess(EmailAccessRequest $request, string $decision): TestResponse
{
    return test()->putJson(route('app.frame.emails.requests.update', ['workspace' => test()->workspace, 'email' => $request->email_id, 'accessRequest' => $request->getKey()]), ['decision' => $decision])->assertOk();
}

function withdrawAccess(EmailAccessRequest $request): TestResponse
{
    return test()->deleteJson(route('app.frame.emails.requests.destroy', ['workspace' => test()->workspace, 'email' => $request->email_id, 'accessRequest' => $request->getKey()]))->assertOk();
}

function pendingInInbox(): int
{
    return test()->getJson(route('app.frame.inbox.show', test()->workspace))->assertOk()->json('pending');
}

describe('the list', function (): void {
    it('keeps a pending request with no deadline in the list, ready for review', function (): void {
        $request = EmailAccessRequest::factory()->create(['owner_id' => $this->user->id, 'requester_id' => ($this->teammate)()->id, 'email_id' => $this->email->getKey(), 'expires_at' => null]);

        expect(requestRows($this->url)->sole())
            ->id->toBe($request->id)
            ->can->review->toBeTrue();
    });

    it('links to one sent request even when the same email has a newer request', function (): void {
        $owner = ($this->teammate)();
        $email = emailOfTeammate($owner);
        $this->actingAs($asker = ($this->teammate)('Ben Osei'));
        $state = ['email_id' => $email->id, 'owner_id' => $owner->id, 'requester_id' => $asker->id];
        $expired = EmailAccessRequest::factory()->create([...$state, 'status' => EmailAccessRequestStatus::EXPIRED]);
        $pending = EmailAccessRequest::factory()->pending()->create($state);

        expect(requestRows(EmailAccessRequest::sentUrl($this->workspace, $expired->id))->pluck('id')->all())->toBe([$expired->id])
            ->and(requestRows(EmailAccessRequest::sentUrl($this->workspace))->pluck('id')->sort()->values()->all())->toBe(collect([$expired->id, $pending->id])->sort()->values()->all());
    });

    it('shows no request of the member made in another workspace on the link to one sent request', function (): void {
        $elsewhere = EmailAccessRequest::factory()->denied()->create(['requester_id' => $this->user->id]);

        expect(requestRows(EmailAccessRequest::sentUrl($this->workspace, $elsewhere->id)))->toBeEmpty()
            ->and(requestRows($this->sent))->toBeEmpty();
    });
});

describe('deciding', function (): void {
    it('tells the requester when a request is denied', function (): void {
        Notification::fake();
        $requester = ($this->teammate)();
        $request = EmailAccessRequest::factory()->pending()->create(['owner_id' => $this->user->id, 'requester_id' => $requester->id, 'email_id' => $this->email->getKey()]);

        decideAccess($request, 'denied')->assertJson(['status' => 'success', 'title' => 'Access request denied.']);

        expect($request->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
        Notification::assertSentTo($requester, EmailAccessRespondedNotification::class);
    });

    it('warns instead of confirming when a decision lost the race', function (string $decision): void {
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create(['owner_id' => $this->user->id, 'requester_id' => ($this->teammate)()->id, 'email_id' => $this->email->getKey()]);

        denyRequestMidDecision($request);
        $request->fresh();

        decideAccess($request, $decision)->assertJson(['status' => 'warning', 'title' => 'This request is no longer pending.']);

        expect($request->fresh())->status->toBe(EmailAccessRequestStatus::DENIED)->decided_by->toBeNull();
        $this->assertDatabaseMissing('email_shares', ['email_id' => $this->email->id]);
    })->with(['approved', 'denied']);

    it('warns instead of confirming when the cancellation lost the race', function (): void {
        $owner = ($this->teammate)();
        $request = EmailAccessRequest::factory()->create(['owner_id' => $owner->id, 'requester_id' => $this->user->id, 'email_id' => emailOfTeammate($owner)->getKey()]);

        denyRequestMidDecision($request);
        $request->fresh();

        withdrawAccess($request)->assertJson(['status' => 'warning', 'title' => 'This request is no longer pending.']);

        expect($request->fresh())->status->toBe(EmailAccessRequestStatus::DENIED)->decided_by->toBeNull();
    });

    it('takes back no approved request, and names no private subject when it asks to take one back', function (): void {
        $owner = ($this->teammate)();
        $private = emailOfTeammate($owner, ['privacy_tier' => EmailPrivacyTier::PRIVATE, 'subject' => 'Hidden private subject']);
        $pending = EmailAccessRequest::factory()->pending()->create(['owner_id' => $owner->id, 'requester_id' => $this->user->id, 'email_id' => $private->getKey()]);
        $approved = EmailAccessRequest::factory()->approved()->create(['owner_id' => $owner->id, 'requester_id' => $this->user->id, 'email_id' => emailOfTeammate($owner)->getKey()]);

        $rows = requestRows($this->sent)->keyBy('id');
        expect($rows[$pending->id]['can']['cancel'])->toBeTrue()
            ->and($rows[$pending->id]['question'])->toContain($owner->name)->not->toContain('Hidden private subject')
            ->and($rows[$approved->id]['can']['cancel'])->toBeFalse();

        withdrawAccess($approved)->assertJsonPath('status', 'warning');

        expect($approved->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);
    });
});

describe('counting what waits for the owner', function (): void {
    it('counts the pending requests others sent the member', function (): void {
        foreach (['Ada', 'Ben'] as $name) {
            EmailAccessRequest::factory()->pending()->create(['owner_id' => $this->user->id, 'requester_id' => ($this->teammate)($name)->id, 'email_id' => $this->email->getKey()]);
        }

        expect(pendingInInbox())->toBe(2);
    });

    it('counts no request that is decided, sent by the member, raised elsewhere or overdue', function (): void {
        $requester = ($this->teammate)();
        $state = ['owner_id' => $this->user->id, 'requester_id' => $requester->id, 'email_id' => $this->email->getKey()];
        EmailAccessRequest::factory()->approved()->create($state);
        EmailAccessRequest::factory()->denied()->create($state);
        EmailAccessRequest::factory()->overdue()->create($state);
        EmailAccessRequest::factory()->pending()->create(['owner_id' => $requester->id, 'requester_id' => $this->user->id, 'email_id' => emailOfTeammate($requester)->getKey()]);

        $otherWorkspace = User::factory()->withWorkspace()->create()->currentWorkspace;
        $otherWorkspace->users()->attach($this->user, ['role' => 'member']);
        $otherMailbox = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => $otherWorkspace->id, 'user_id' => $this->user->id]));
        EmailAccessRequest::factory()->pending()->create([
            'owner_id' => $this->user->id,
            'requester_id' => User::factory()->create(['current_workspace_id' => $otherWorkspace->id])->id,
            'email_id' => Email::factory()->private()->create(['workspace_id' => $otherWorkspace->id, 'user_id' => $this->user->id, 'connected_account_id' => $otherMailbox->getKey()])->getKey(),
        ]);

        expect(pendingInInbox())->toBe(0);
    });
});

describe('subject privacy', function (): void {
    it('shows the subject of a sent request once the member may read it', function (EmailPrivacyTier $tier, ?EmailPrivacyTier $shared, bool $opens): void {
        $owner = ($this->teammate)();
        $email = emailOfTeammate($owner, ['privacy_tier' => $tier, 'subject' => 'Visible Subject Line']);
        $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create(['owner_id' => $owner->id, 'requester_id' => $this->user->id, 'email_id' => $email->getKey(), 'status' => $shared instanceof EmailPrivacyTier ? EmailAccessRequestStatus::APPROVED : EmailAccessRequestStatus::PENDING]);

        if ($shared instanceof EmailPrivacyTier) {
            EmailShare::factory()->tier($shared)->create(['email_id' => $email->getKey(), 'workspace_id' => $this->workspace->id, 'shared_by' => $owner->id, 'shared_with' => $this->user->id]);
        }

        expect(requestRows($this->sent)->sole())
            ->id->toBe($request->id)
            ->subject->toBe('Visible Subject Line')
            ->can->open->toBe($opens);
    })->with([
        'approved and shared in full' => [EmailPrivacyTier::METADATA_ONLY, EmailPrivacyTier::FULL, true],
        'subjects shared with the workspace' => [EmailPrivacyTier::SUBJECT, null, false],
    ]);

    it('does not match the subject of a shared email the workspace hides from teammates', function (): void {
        $owner = ($this->teammate)();
        $email = emailOfTeammate($owner, ['is_internal' => true, 'subject' => 'Board restructuring draft']);
        $request = EmailAccessRequest::factory()->approved()->create(['owner_id' => $owner->id, 'requester_id' => $this->user->id, 'email_id' => $email->getKey()]);
        EmailShare::factory()->tier(EmailPrivacyTier::FULL)->create(['email_id' => $email->getKey(), 'workspace_id' => $this->workspace->id, 'shared_by' => $owner->id, 'shared_with' => $this->user->id]);

        $response = $this->get("{$this->sent}&search=".urlencode('Board restructuring'));

        expect($response->inertiaProps('list.data'))->toBeEmpty()
            ->and(requestRows("{$this->sent}&search=".urlencode('Pat Owner'))->pluck('id')->all())->toBe([$request->id])
            ->and($this->get($this->sent)->getContent())->not->toContain('Board restructuring');
    });

    it('matches the subject when the owner searches the requests sent to them', function (): void {
        $email = Email::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id, 'connected_account_id' => $this->account->getKey(), 'privacy_tier' => EmailPrivacyTier::METADATA_ONLY, 'subject' => 'Owner search subject']);
        $request = EmailAccessRequest::factory()->pending()->create(['owner_id' => $this->user->id, 'requester_id' => ($this->teammate)()->id, 'email_id' => $email->getKey()]);

        $this->get("{$this->url}?search=".urlencode('Owner search subject'))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.data', fn (Collection $rows): bool => $rows->pluck('id')->all() === [$request->id])
            ->where('list.data.0.subject', 'Owner search subject'));
    });
});
