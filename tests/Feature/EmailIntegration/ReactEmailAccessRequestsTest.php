<?php

declare(strict_types=1);

use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailParticipantRole;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Http\Controllers\EmailAccessRequestController;
use Relaticle\EmailIntegration\Http\Presenters\AccessRequestRows;
use Relaticle\EmailIntegration\Http\Requests\AccessRequestListRequest;
use Relaticle\EmailIntegration\Http\ViewModels\AccessRequestsViewModel;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;
use Relaticle\EmailIntegration\Models\EmailBlocklist;
use Relaticle\EmailIntegration\Notifications\EmailAccessRespondedNotification;
use Relaticle\EmailIntegration\Queries\AccessRequestsQuery;
use Relaticle\EmailIntegration\Services\AccessRequestOffers;

mutates(EmailAccessRequestController::class, AccessRequestsViewModel::class, AccessRequestRows::class, AccessRequestListRequest::class, AccessRequestsQuery::class, AccessRequestOffers::class);

beforeEach(function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    Notification::fake();

    $this->user = User::factory()->withWorkspace()->create(['name' => 'Dana Reed', 'timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    $this->mate = User::factory()->create(['name' => 'Ben Osei']);
    $this->workspace->users()->attach($this->mate, ['role' => 'member']);
    $this->mate->switchWorkspace($this->workspace);
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->url = "/app/{$this->workspace->slug}/workspace/email/access-requests";
    $this->sent = "{$this->url}?tableFilters[direction][value]=outgoing";
    $this->frame = "/app/{$this->workspace->slug}/frame";
});

function askedEmail(User $owner, Workspace $workspace, string $subject, EmailPrivacyTier $tier = EmailPrivacyTier::METADATA_ONLY): Email
{
    $mailbox = ConnectedAccount::query()->where('user_id', $owner->getKey())->where('workspace_id', $workspace->getKey())->first()
        ?? ConnectedAccount::withoutEvents(fn (): ConnectedAccount => ConnectedAccount::factory()->create(['user_id' => $owner->getKey(), 'workspace_id' => $workspace->getKey()]));
    $email = Email::factory()->create(['workspace_id' => $workspace->getKey(), 'user_id' => $owner->getKey(), 'connected_account_id' => $mailbox->getKey(), 'subject' => $subject, 'snippet' => 'secret text', 'privacy_tier' => $tier]);
    $email->participants()->create(['name' => 'Priya Raman', 'email_address' => 'priya@northwind.test', 'role' => EmailParticipantRole::FROM]);
    $email->body()->create(['body_text' => 'secret text', 'body_html' => '<p>secret text</p>']);

    return $email;
}

function askFor(Email $email, User $requester, array $values = []): EmailAccessRequest
{
    return EmailAccessRequest::factory()->create(['requester_id' => $requester->getKey(), 'owner_id' => $email->user_id, 'email_id' => $email->getKey(), 'tier_requested' => 'full', ...$values]);
}

/**
 * @param  list<string>  $expected
 */
function listsRequests(array $expected, string $column = 'subject'): Closure
{
    return fn (AssertableInertia $page): AssertableInertia => $page->component('EmailSettings/AccessRequests')->where('list.data', fn (Collection $rows): bool => $rows->pluck($column)->all() === $expected);
}

it('lists what others ask of the member, the newest first', function (): void {
    $stranger = User::factory()->withWorkspace()->create();
    $third = User::factory()->create(['name' => 'Ada Bell']);
    $this->workspace->users()->attach($third, ['role' => 'viewer']);
    askFor(askedEmail($this->user, $this->workspace, 'Renewal'), $this->mate, ['created_at' => now()->subHours(2)]);
    askFor(askedEmail($this->user, $this->workspace, 'Price list'), $third, ['tier_requested' => 'subject', 'created_at' => now()->subHour()]);
    askFor(askedEmail($this->user, $this->workspace, 'Ran out'), $this->mate, ['expires_at' => now()->subMinute()]);
    askFor(askedEmail($this->mate, $this->workspace, 'hidden: asked of a teammate'), $third);
    askFor(askedEmail($stranger, $stranger->currentWorkspace, 'hidden: asked elsewhere'), $this->mate);
    askFor(askedEmail($this->user, $stranger->currentWorkspace, 'hidden: asked of the member elsewhere'), $stranger);

    $response = $this->get($this->url)->assertInertia(listsRequests(['Price list', 'Renewal']))->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.data.0.person', 'Ada Bell')
        ->where('list.data.0.context', 'From Priya Raman · Nov 13, 2026 at 10:00 AM')
        ->where('list.data.0.access', 'Subject only')
        ->where('list.data.0.requested', ['text' => '1 hour ago', 'phone' => '1h ago'])
        ->where('list.data.0.can', ['open' => true, 'review' => false, 'share' => true, 'deny' => true, 'cancel' => false, 'askAgain' => false])
        ->where('list.data.1.can', ['open' => true, 'review' => true, 'share' => false, 'deny' => true, 'cancel' => false, 'askAgain' => false])
        ->where('allSentUrl', null));

    expect($response->getContent())->not->toContain('hidden:', 'secret text');
});

it('says nothing more about an email than its owner shares', function (): void {
    $shown = askFor(askedEmail($this->mate, $this->workspace, 'Shared notes', EmailPrivacyTier::FULL), $this->user, ['status' => EmailAccessRequestStatus::APPROVED, 'created_at' => now()->subDays(1)]);
    askFor(askedEmail($this->mate, $this->workspace, 'hidden subject'), $this->user, ['created_at' => now()->subDays(2)]);
    askFor(askedEmail($this->mate, $this->workspace, 'hidden private subject', EmailPrivacyTier::PRIVATE), $this->user, ['status' => EmailAccessRequestStatus::DENIED, 'created_at' => now()->subDays(3)]);

    $response = $this->get($this->sent)
        ->assertInertia(listsRequests(['Shared notes', '(subject hidden)', 'The associated email is no longer available.']))
        ->assertInertia(listsRequests(['From Priya Raman · Nov 13, 2026 at 10:00 AM', 'From Priya Raman · Nov 13, 2026 at 10:00 AM', null], 'context'))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('list.data.0.emailId', $shown->email_id)
            ->where('list.data', fn (Collection $rows): bool => $rows->pluck('can.open')->all() === [true, false, false] && $rows->pluck('can.cancel')->all() === [false, true, false])
            ->where('list.data.1.question', fn (string $question): bool => str_contains($question, '(subject hidden)')));

    expect($response->getContent())->not->toContain('hidden subject', 'hidden private subject', 'secret text');
});

it('finds a request by its person, and by a subject the member may read', function (string $search, array $found): void {
    askFor(askedEmail($this->mate, $this->workspace, 'Shared notes', EmailPrivacyTier::SUBJECT), $this->user);
    askFor(askedEmail($this->mate, $this->workspace, 'Closed offer'), $this->user, ['created_at' => now()->subHour()]);
    askFor(askedEmail($this->mate, $this->workspace, 'Private offer', EmailPrivacyTier::PRIVATE), $this->user, ['created_at' => now()->subHours(2)]);

    $this->get("{$this->sent}&search=".urlencode($search))->assertInertia(listsRequests($found));
})->with([
    'subject' => ['NOTES', ['Shared notes']],
    'hidden subject' => ['offer', []],
    'person' => ['osei', ['Shared notes', '(subject hidden)', 'The associated email is no longer available.']],
    'person and subject' => ['ben notes', ['Shared notes']],
    'wildcard' => ['%', []],
    'zero' => ['0', []],
    'the member' => ['dana', []],
]);

it('filters by status, sorts by date and keeps the size of a page', function (): void {
    foreach (['pending' => 3, 'denied' => 2, 'approved' => 1] as $status => $hours) {
        askFor(askedEmail($this->user, $this->workspace, $status), $this->mate, ['status' => $status, 'created_at' => now()->subHours($hours)]);
    }

    $this->get("{$this->url}?sort=created_at:asc")->assertInertia(listsRequests(['pending', 'denied', 'approved']));
    $this->get("{$this->url}?tableFilters[status][value]=denied")->assertInertia(listsRequests(['denied']));
    $this->get("{$this->url}?tableFilters[status][value]=cancelled")->assertInertia(listsRequests([]));
    $this->get("{$this->url}?perPage=100", ['Purpose' => 'prefetch'])->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('asked.perPage', 100));
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('asked.perPage', 25));
    $this->get("{$this->url}?perPage=50")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('asked.perPage', 50));
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('asked.perPage', 50));
    $this->get("{$this->url}?tableFilters[direction][value][]=x&tableFilters[status]=1&sort[]=a&search[]=b&page=99999999999999999999&perPage=3")->assertOk();
});

it('shows the one sent request a notification leads to', function (): void {
    $asked = askFor(askedEmail($this->mate, $this->workspace, 'Shared notes', EmailPrivacyTier::SUBJECT), $this->user, ['status' => EmailAccessRequestStatus::DENIED]);
    askFor(askedEmail($this->mate, $this->workspace, 'Another', EmailPrivacyTier::SUBJECT), $this->user);
    $incoming = askFor(askedEmail($this->user, $this->workspace, 'Renewal'), $this->mate);
    $foreign = askFor(askedEmail($this->mate, $this->workspace, 'hidden: of someone else', EmailPrivacyTier::FULL), User::factory()->create());

    $this->get("{$this->url}?request={$asked->getKey()}&tableFilters[status][value]=approved")
        ->assertInertia(listsRequests(['Shared notes']))
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('allSentUrl', fn (string $url): bool => Str::endsWith(urldecode($url), $this->sent)));

    foreach ([$incoming->getKey(), $foreign->getKey(), 'nothing'] as $id) {
        $this->get("{$this->url}?request={$id}")->assertInertia(listsRequests([]))->assertDontSee('hidden:');
    }
});

it('offers to ask again only for a request that ran out and that nothing else answers', function (): void {
    askFor(askedEmail($this->mate, $this->workspace, 'a'), $this->user, ['status' => EmailAccessRequestStatus::EXPIRED, 'created_at' => now()->subDays(40)]);
    $twice = askedEmail($this->mate, $this->workspace, 'b');
    askFor($twice, $this->user, ['status' => EmailAccessRequestStatus::EXPIRED, 'created_at' => now()->subDays(41)]);
    askFor($twice, $this->user, ['created_at' => now()->subDays(1)]);
    askFor(askedEmail($this->mate, $this->workspace, 'c', EmailPrivacyTier::FULL), $this->user, ['status' => EmailAccessRequestStatus::EXPIRED, 'created_at' => now()->subDays(42)]);
    askFor(askedEmail($this->mate, $this->workspace, 'd', EmailPrivacyTier::PRIVATE), $this->user, ['status' => EmailAccessRequestStatus::EXPIRED, 'created_at' => now()->subDays(43)]);

    $this->get($this->sent)->assertInertia(listsRequests([false, true, false, false, false], 'can.askAgain'));
});

it('only lets a member deny while the mailbox blocks the sender', function (): void {
    $asked = askFor(askedEmail($this->user, $this->workspace, 'Renewal'), $this->mate, ['tier_requested' => 'subject']);
    EmailBlocklist::factory()->email('priya@northwind.test')->create(['connected_account_id' => $asked->email->connected_account_id, 'workspace_id' => $this->workspace->getKey(), 'user_id' => $this->user->getKey()]);

    $this->get($this->url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('list.data.0.subject', 'The associated email is no longer available.')
        ->where('list.data.0.warning', fn (?string $warning): bool => filled($warning))
        ->where('list.data.0.can', ['open' => false, 'review' => false, 'share' => false, 'deny' => true, 'cancel' => false, 'askAgain' => false]));

    $path = "{$this->frame}/emails/{$asked->email_id}/requests/{$asked->getKey()}";
    $this->putJson($path, ['decision' => 'approved'])->assertOk()->assertJson(['status' => 'warning']);
    expect($asked->fresh()->status)->toBe(EmailAccessRequestStatus::PENDING)->and($asked->email->shares()->count())->toBe(0);

    $this->putJson($path, ['decision' => 'denied'])->assertOk()->assertJson(['title' => 'Access request denied.']);
    expect($asked->fresh()->status)->toBe(EmailAccessRequestStatus::DENIED);
});

it('shares what was asked for, once', function (): void {
    $asked = askFor(askedEmail($this->user, $this->workspace, 'Renewal'), $this->mate, ['tier_requested' => 'subject']);
    $path = "{$this->frame}/emails/{$asked->email_id}/requests/{$asked->getKey()}";

    $this->putJson($path, ['decision' => 'cancelled'])->assertJsonValidationErrorFor('decision');
    $this->putJson($path, ['decision' => 'approved'])->assertOk()->assertJson(['status' => 'success', 'title' => 'Access request approved.']);
    $this->putJson($path, ['decision' => 'denied'])->assertOk()->assertJson(['status' => 'warning']);

    expect($asked->fresh()->status)->toBe(EmailAccessRequestStatus::APPROVED)
        ->and($asked->email->shares()->sole()->only(['shared_with', 'tier']))->toBe(['shared_with' => $this->mate->getKey(), 'tier' => 'subject']);
    Notification::assertSentToTimes($this->mate, EmailAccessRespondedNotification::class, 1);
});

it('takes back a request of the member', function (): void {
    $asked = askFor(askedEmail($this->mate, $this->workspace, 'Closed'), $this->user);
    $path = "{$this->frame}/emails/{$asked->email_id}/requests/{$asked->getKey()}";

    $this->deleteJson($path)->assertOk()->assertJson(['status' => 'success', 'title' => 'Access request cancelled.']);
    $this->deleteJson($path)->assertOk()->assertJson(['status' => 'warning']);

    expect($asked->fresh()->status)->toBe(EmailAccessRequestStatus::CANCELLED);
});

it('decides nothing for someone else', function (): void {
    $stranger = User::factory()->withWorkspace()->create();
    $third = User::factory()->create();
    $sent = askFor(askedEmail($this->mate, $this->workspace, 'Closed'), $this->user);
    $others = askFor(askedEmail($this->mate, $this->workspace, 'Closed too'), $third);
    $elsewhere = askFor(askedEmail($stranger, $stranger->currentWorkspace, 'Elsewhere'), $this->mate);
    $path = fn (EmailAccessRequest $asked): string => "{$this->frame}/emails/{$asked->email_id}/requests/{$asked->getKey()}";

    $this->putJson($path($sent), ['decision' => 'approved'])->assertForbidden();
    $this->putJson($path($others), ['decision' => 'approved'])->assertForbidden();
    $this->deleteJson($path($others))->assertOk()->assertJson(['status' => 'warning']);
    $this->putJson($path($elsewhere), ['decision' => 'approved'])->assertNotFound();
    $this->deleteJson($path($elsewhere))->assertNotFound();

    expect(collect([$sent, $others, $elsewhere])->map(fn (EmailAccessRequest $asked): EmailAccessRequestStatus => $asked->fresh()->status)->unique()->all())->toBe([EmailAccessRequestStatus::PENDING]);
});
