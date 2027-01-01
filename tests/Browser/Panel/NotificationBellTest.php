<?php

declare(strict_types=1);

use App\Actions\Task\NotifyTaskAssignees;
use App\Features\EmailIntegration;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Inbox\Controllers\InboxController;
use App\Web\Inbox\Controllers\InboxNotificationController;
use App\Web\Inbox\Controllers\InboxRequestController;
use Laravel\Pennant\Feature;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

mutates(InboxController::class, InboxNotificationController::class, InboxRequestController::class);

const INBOX_TRIGGER = '#sidebar [data-inbox-trigger]';
const INBOX_PANEL = '[data-slot=inbox]';
const EMAIL_READER = '[data-slot=email-reader]';

beforeEach(function (): void {
    $this->withVite();
    $this->focusedTab = '(() => { const tab = document.activeElement; return tab?.role === "tab" && tab.ariaSelected === "true" ? tab.innerText.trim().split(/\s/)[0] : null; })()';
    $this->focusedRow = '(() => document.activeElement?.closest("li[data-inbox-key]")?.innerText ?? "")()';
    $this->isOnTrigger = 'document.activeElement.matches("[data-inbox-trigger]")';
});

/**
 * @return array{User, Workspace, User}
 */
function notifiedOwner(string ...$taskTitles): array
{
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $teammate = User::factory()->create(['name' => 'Dana Reyes']);
    $workspace->users()->attach($teammate, ['role' => 'member']);

    foreach ($taskTitles as $title) {
        $task = Task::factory()->for($workspace)->create(['title' => $title]);

        resolve(NotifyTaskAssignees::class)->execute($task, [$owner->getKey()], $teammate);
    }

    return [$owner, $workspace, $teammate];
}

/**
 * @return array{User, Workspace, list<EmailAccessRequest>}
 */
function ownerWithAccessRequests(EmailPrivacyTier $tier, string ...$requesterNames): array
{
    Feature::for(null)->activate(EmailIntegration::class);

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->currentWorkspace;
    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
    ]));
    $requests = [];

    foreach ($requesterNames as $offset => $name) {
        $requester = User::factory()->create(['name' => $name, 'current_workspace_id' => $workspace->id]);
        $workspace->users()->attach($requester, ['role' => 'member']);
        $email = Email::factory()->private()->create([
            'workspace_id' => $workspace->id,
            'user_id' => $owner->id,
            'connected_account_id' => $account->getKey(),
            'subject' => "Confidential Thread {$offset}",
        ]);
        $requests[] = EmailAccessRequest::factory()->forTier($tier)->create([
            'requester_id' => $requester->id,
            'owner_id' => $owner->id,
            'email_id' => $email->getKey(),
            'created_at' => now()->subMinutes(10 - $offset),
        ]);
    }

    return [$owner, $workspace, $requests];
}

function openInbox(User $owner, Workspace $workspace, string $path = ''): AwaitableWebpage
{
    return visitAs($owner, "/app/{$workspace->slug}{$path}", 1440, 900)
        ->click(INBOX_TRIGGER)
        ->assertVisible(INBOX_PANEL);
}

function inboxTab(string $name): string
{
    return INBOX_PANEL.' [role=tab]:has-text("'.$name.'")';
}

function inboxRow(string $text, string $inner = ''): string
{
    return rtrim(INBOX_PANEL.' li[data-inbox-key]:has-text("'.$text.'") '.$inner);
}

it('opens the panel with the notification under Today and focuses the active tab', function (): void {
    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->assertSeeIn(INBOX_PANEL.' section[aria-label=Today]', 'Send the renewal quote')
        ->assertScript($this->focusedTab, 'Notifications')
        ->assertNoJavaScriptErrors();
});

it('archives a notification from its hover control and moves focus to the next row, then to the active tab', function (): void {
    [$user, $workspace] = notifiedOwner('Send the renewal quote', 'Book the kickoff call');

    $page = openInbox($user, $workspace)
        ->hover(inboxRow('Book the kickoff call'))
        ->click(inboxRow('Book the kickoff call', 'button[aria-label=Archive]'))
        ->assertMissing(inboxRow('Book the kickoff call'))
        ->assertVisible(inboxRow('Send the renewal quote'))
        ->assertScript("{$this->focusedRow}.includes('Send the renewal quote')");

    expect($user->notifications()->count())->toBe(2)
        ->and($user->notifications()->whereNull('archived_at')->count())->toBe(1);

    $page->hover(inboxRow('Send the renewal quote'))
        ->click(inboxRow('Send the renewal quote', 'button[aria-label=Archive]'))
        ->assertMissing(INBOX_PANEL.' li[data-inbox-key]')
        ->assertSeeIn(INBOX_PANEL, 'You are all caught up')
        ->assertScript($this->focusedTab, 'Notifications')
        ->assertNoJavaScriptErrors();
});

it('moves focus to the active tab after marking all notifications as read, and to Requests with ArrowRight', function (): void {
    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    $page = openInbox($user, $workspace)
        ->click(byRole('button', 'Mark all as read'))
        ->assertMissing(byRole('button', 'Mark all as read'))
        ->assertScript($this->focusedTab, 'Notifications');

    expect($user->notifications()->whereNull('read_at')->count())->toBe(0);

    $page->keys(inboxTab('Notifications'), 'ArrowRight')
        ->assertScript($this->focusedTab, 'Requests')
        ->assertAttribute(inboxTab('Notifications'), 'aria-selected', 'false')
        ->assertSeeIn(INBOX_PANEL, 'No requests waiting')
        ->assertNoJavaScriptErrors();
});

it('moves focus to the next request after approving, then to the active tab after the last', function (): void {
    [$owner, $workspace, $requests] = ownerWithAccessRequests(EmailPrivacyTier::SUBJECT, 'Dana Whitfield', 'Priya Natarajan');
    $requests[1]->email->update(['subject' => str_repeat('A', 120).' renewal']);

    $overflowing = '(() => [document.querySelector("[data-slot=inbox] [role=tabpanel]"), ...document.querySelectorAll("[data-slot=inbox] [aria-expanded=true] span")].filter((box) => box.scrollWidth > box.clientWidth + 1 && box.clientWidth > 0 || box.scrollHeight > box.clientHeight + 1 && box.clientHeight > 0).length)()';

    openInbox($owner, $workspace)
        ->click(inboxTab('Requests'))
        ->assertCount(INBOX_PANEL.' [aria-expanded=false]', 2)
        ->assertMissing(byRole('button', 'Share subject'))
        ->keys(inboxRow('Priya Natarajan', '[aria-expanded=false]'), 'Enter')
        ->assertSeeIn(inboxRow('Priya Natarajan', '[aria-expanded=true]'), str_repeat('A', 120).' renewal')
        ->assertScript($overflowing, 0)
        ->click(inboxRow('Priya Natarajan', 'button:has-text("Share subject")'))
        ->assertScript('document.activeElement?.ariaExpanded', 'false')
        ->assertScript("{$this->focusedRow}.includes('Dana Whitfield')")
        ->keys(':focus', 'Space')
        ->click(inboxRow('Dana Whitfield', 'button:has-text("Share subject")'))
        ->assertScript($this->focusedTab, 'Requests')
        ->assertNoJavaScriptErrors();

    expect(EmailAccessRequest::query()->where('status', EmailAccessRequestStatus::APPROVED)->count())->toBe(2);
});

it('marks a notification read and opens its record when its row is clicked', function (): void {
    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    $page = openInbox($user, $workspace)
        ->click(inboxRow('Send the renewal quote', 'a[data-inbox-main]'))
        ->assertPathContains('/tasks')
        ->assertMissing(INBOX_PANEL)
        ->assertSee('Send the renewal quote')
        ->assertNoJavaScriptErrors();

    waitForDatabase($page, fn (): bool => $user->notifications()->whereNull('read_at')->doesntExist());

    expect($user->notifications()->whereNull('read_at')->count())->toBe(0);
});

it('keeps keyboard focus in the email when opening a review link', function (): void {
    [$owner, $workspace, $requests] = ownerWithAccessRequests(EmailPrivacyTier::SUBJECT, 'Dana Whitfield');
    $requests[0]->email->update(['subject' => str_repeat('Pricing and renewal terms for next year ', 5)]);

    visitAs($owner, "/app/{$workspace->slug}?reviewEmail={$requests[0]->id}", 320, 480)
        ->assertVisible(byRole('button', 'Share subject with Dana Whitfield'))
        ->assertScript('document.querySelector("[data-slot=email-reader] [data-email-scroll-region]").clientHeight > 0')
        ->assertScript('document.activeElement.closest("[data-slot=email-reader]") !== null')
        ->keys(EMAIL_READER.':focus', 'Escape')
        ->assertMissing(EMAIL_READER)
        ->assertQueryStringMissing('reviewEmail')
        ->assertScript('document.activeElement !== document.body')
        ->assertNoJavaScriptErrors();

    expect($requests[0]->refresh()->isOpen())->toBeTrue();
});

it('reviews full access from Requests and opens the approved email over the requester’s current page', function (): void {
    [$owner, $workspace, [$request]] = ownerWithAccessRequests(EmailPrivacyTier::FULL, 'Dana Whitfield');

    openInbox($owner, $workspace)
        ->click(inboxTab('Requests'))
        ->assertSeeIn(inboxRow('Dana Whitfield'), 'Dana Whitfield requested the email and attachments')
        ->assertMissing(byRole('button', 'Review email'))
        ->click(inboxRow('Dana Whitfield', '[aria-expanded=false]'))
        ->click(byRole('button', 'Review email'))
        ->assertSeeIn(EMAIL_READER, 'Confidential Thread 0')
        ->keys(EMAIL_READER, 'Escape')
        ->assertMissing(EMAIL_READER)
        ->assertScript($this->isOnTrigger)
        ->click(INBOX_TRIGGER)
        ->click(inboxRow('Dana Whitfield', '[aria-expanded=false]'))
        ->click(byRole('button', 'Review email'))
        ->click(byRole('button', 'Share email and attachments with Dana Whitfield'))
        ->assertMissing(EMAIL_READER)
        ->assertScript($this->isOnTrigger)
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);

    $requester = $request->requester;

    openInbox($requester, $workspace, '/people')
        ->assertSeeIn(INBOX_PANEL, 'Confidential Thread 0')
        ->click(INBOX_PANEL.' [data-inbox-main]:has-text("View email")')
        ->assertSeeIn(EMAIL_READER, 'Confidential Thread 0')
        ->assertPathIs("/app/{$workspace->slug}/people")
        ->click(EMAIL_READER.' button[aria-label=Close]')
        ->assertMissing(EMAIL_READER)
        ->assertScript($this->isOnTrigger)
        ->assertPathIs("/app/{$workspace->slug}/people")
        ->assertNoJavaScriptErrors();

    expect($requester->notifications()->sole()->read_at)->not->toBeNull();
});

it('closes the panel on Escape and returns focus to the trigger', function (): void {
    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->assertScript($this->focusedTab, 'Notifications')
        ->keys(':focus', 'Escape')
        ->assertMissing(INBOX_PANEL)
        ->assertScript($this->isOnTrigger)
        ->assertNoJavaScriptErrors();
});
