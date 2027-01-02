<?php

declare(strict_types=1);

use App\Actions\Task\NotifyTaskAssignees;
use App\Features\EmailIntegration;
use App\Livewire\App\AppDatabaseNotifications;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Pennant\Feature;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\EmailIntegration\Enums\EmailAccessRequestStatus;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAccessRequest;

mutates(AppDatabaseNotifications::class);

const INBOX_TRIGGER = '.fi-sidebar-notifications-btn';
const INBOX_PANEL = '.fi-inbox-panel';

function notifiedOwner(string ...$taskTitles): array
{
    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->ownedWorkspaces()->first();
    $teammate = User::factory()->create(['name' => 'Dana Reyes']);
    $workspace->users()->attach($teammate, ['role' => 'member']);

    foreach ($taskTitles as $title) {
        $task = Task::factory()->for($workspace)->create(['title' => $title]);

        resolve(NotifyTaskAssignees::class)->execute($task, [$owner->getKey()], $teammate);
    }

    return [$owner, $workspace, $teammate];
}

function ownerWithAccessRequests(string ...$requesterNames): array
{
    Feature::for(null)->activate(EmailIntegration::class);

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->ownedWorkspaces()->first();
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
        $requests[] = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::SUBJECT)->create([
            'requester_id' => $requester->id,
            'owner_id' => $owner->id,
            'email_id' => $email->getKey(),
            'created_at' => now()->subMinutes(10 - $offset),
        ]);
    }

    return [$owner, $workspace, $requests];
}

function openInbox(User $owner, Workspace $workspace, ?string $path = null): AwaitableWebpage
{
    return visitAs($owner, $path ?? "/app/{$workspace->slug}")
        ->assertScript('!! (window.Alpine && window.Livewire)', true)
        ->wait(1)
        ->click(INBOX_TRIGGER)
        ->assertVisible(INBOX_PANEL);
}

it('keeps a notification in the open bell instead of dismissing it after a few seconds', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->assertSee('Send the renewal quote')
        ->wait(8)
        ->assertSee('Send the renewal quote')
        ->assertNoJavaScriptErrors();

    expect($user->notifications()->count())->toBe(1);
});

it('opens the panel with the notification under Today and focuses the active tab', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->assertSeeIn(INBOX_PANEL.' section', 'Today')
        ->assertSeeIn(INBOX_PANEL.' li[data-inbox-key]', 'Send the renewal quote')
        ->assertScript('document.activeElement?.id', 'inbox-tab-notifications')
        ->assertNoJavaScriptErrors();
});

it('archives a notification from its hover control and moves focus to the next row', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote', 'Book the kickoff call');

    $archived = INBOX_PANEL.' li[data-inbox-key]:has-text("Book the kickoff call")';

    openInbox($user, $workspace)
        ->assertVisible($archived)
        ->hover($archived)
        ->click($archived.' button[aria-label="Archive"]')
        ->wait(1)
        ->assertMissing($archived)
        ->assertSeeIn(INBOX_PANEL.' li[data-inbox-key]', 'Send the renewal quote')
        ->assertScript("document.activeElement?.closest('li[data-inbox-key]')?.textContent.includes('Send the renewal quote')", true)
        ->assertNoJavaScriptErrors();

    expect($user->notifications()->count())->toBe(2)
        ->and($user->notifications()->whereNull('archived_at')->count())->toBe(1);
});

it('keeps the buttons of a phone row on its time line, and every button finger-sized with nothing on top', function (int $width, int $height): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote', 'Book the kickoff call with the facilities team');
    $this->actingAs($user);

    $this->visit("/app/{$workspace->slug}", ['viewport' => ['width' => $width, 'height' => $height], 'hasTouch' => true])
        ->assertScript('!! (window.Alpine && window.Livewire)', true)
        ->wait(1)
        ->click('.fi-phone-inbox-btn')
        ->assertVisible(INBOX_PANEL)
        ->wait(0.5)
        ->assertScript(<<<'JS'
            (() => {
                const box = (e) => e.getBoundingClientRect();
                const faults = [];
                const text = document.createRange();
                for (const row of document.querySelectorAll('.fi-inbox-panel li[data-inbox-key]')) {
                    const time = box(row.querySelector('time'));
                    text.selectNodeContents(row.querySelector('time').parentElement);
                    const buttons = [...row.querySelectorAll('.fi-inbox-row-controls button')].filter((e) => e.checkVisibility());
                    if (buttons.length !== 2) faults.push(`${buttons.length} buttons`);
                    for (const button of buttons) {
                        const { left, top, width, height, bottom } = box(button);
                        if (width < 44 || height < 44) faults.push(`${width}x${height}`);
                        if (top > time.bottom || bottom < time.top) faults.push('not on the time line');
                        if (left < text.getBoundingClientRect().right) faults.push('over the time');
                        if (! button.contains(document.elementFromPoint(left + width / 2, top + height / 2))) faults.push('covered');
                    }
                }
                for (const button of document.querySelectorAll('.fi-inbox-header .fi-inbox-icon-btn')) {
                    const { left, top, width, height } = box(button);
                    if (width < 44 || height < 44 || ! button.contains(document.elementFromPoint(left + width / 2, top + height / 2))) faults.push(button.ariaLabel);
                }

                return faults.join(', ');
            })()
            JS, '')
        ->click(INBOX_PANEL.' li[data-inbox-key]:has-text("Book the kickoff call") button[aria-label="Archive"]')
        ->wait(1)
        ->assertDontSeeIn(INBOX_PANEL, 'Book the kickoff call')
        ->assertNoJavaScriptErrors();
})->with([[393, 852], [320, 568]]);

it('falls back to the active tab when the last notification is archived', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    $row = INBOX_PANEL.' li[data-inbox-key]';

    openInbox($user, $workspace)
        ->hover($row)
        ->click($row.' button[aria-label="Archive"]')
        ->wait(1)
        ->assertMissing($row)
        ->assertSeeIn(INBOX_PANEL, 'You are all caught up')
        ->assertScript('document.activeElement?.id', 'inbox-tab-notifications')
        ->assertNoJavaScriptErrors();
});

it('moves focus to the active tab after marking all notifications as read', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->click(INBOX_PANEL.' button[aria-label="Mark all as read"]')
        ->wait(1)
        ->assertMissing(INBOX_PANEL.' button[aria-label="Mark all as read"]')
        ->assertScript('document.activeElement?.getAttribute("role") === "tab" && document.activeElement?.getAttribute("aria-selected") === "true"', true)
        ->assertNoJavaScriptErrors();

    expect($user->notifications()->whereNull('read_at')->count())->toBe(0);
});

it('moves focus and selection to the Requests tab with ArrowRight', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->keys('#inbox-tab-notifications', 'ArrowRight')
        ->wait(0.3)
        ->assertScript('document.activeElement?.id', 'inbox-tab-requests')
        ->assertScript('document.activeElement?.getAttribute("aria-selected")', 'true')
        ->assertScript('document.getElementById("inbox-tab-notifications")?.getAttribute("aria-selected")', 'false')
        ->assertNoJavaScriptErrors();
});

it('moves focus to the next request after approving, then to the active tab after the last', function (): void {
    $this->withVite();

    [$owner, $workspace, $requests] = ownerWithAccessRequests('Dana Whitfield', 'Priya Natarajan');
    $requests[1]->email->update(['subject' => str_repeat('A', 120).' renewal']);
    $first = INBOX_PANEL.' li[data-inbox-key]:has-text("Priya Natarajan")';

    $page = openInbox($owner, $workspace)
        ->click(INBOX_PANEL.' [role=tab]:nth-child(2)')
        ->wait(0.3)
        ->assertScript('document.querySelectorAll("'.INBOX_PANEL.' [aria-expanded=false]").length', 2)
        ->assertMissing($first.' [data-inbox-approve]')
        ->keys($first.' [aria-expanded=false]', 'Enter')
        ->assertVisible($first.' [aria-expanded=true]')
        ->assertScript('document.querySelector("#inbox-tabpanel-requests").scrollWidth <= document.querySelector("#inbox-tabpanel-requests").clientWidth', true)
        ->assertScript('document.querySelector("[aria-expanded=true] [data-request-subject]").scrollWidth <= document.querySelector("[aria-expanded=true] [data-request-subject]").clientWidth', true)
        ->assertScript('document.querySelector("[aria-expanded=true] [data-request-subject]").scrollHeight <= document.querySelector("[aria-expanded=true] [data-request-subject]").clientHeight', true);

    $page->click($first.' [data-inbox-approve]')
        ->wait(1)
        ->assertScript('document.activeElement?.getAttribute("aria-expanded")', 'false')
        ->assertScript('document.activeElement?.closest("li")?.textContent.includes("Dana Whitfield")', true)
        ->keys(INBOX_PANEL.' [aria-expanded=false]:focus', 'Space')
        ->click(INBOX_PANEL.' li[data-inbox-key]:has-text("Dana Whitfield") [data-inbox-approve]')
        ->wait(1)
        ->assertScript('document.activeElement?.getAttribute("role") === "tab" && document.activeElement?.getAttribute("aria-selected") === "true"', true)
        ->assertNoJavaScriptErrors();

    expect(EmailAccessRequest::query()->where('status', EmailAccessRequestStatus::APPROVED)->count())->toBe(2);
});

it('marks a notification read and opens its record when its row is clicked', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->click(INBOX_PANEL.' li[data-inbox-key] a[data-inbox-main]')
        ->wait(2)
        ->assertPathContains('/tasks')
        ->assertNoJavaScriptErrors();

    expect($user->notifications()->whereNull('read_at')->count())->toBe(0);
});

it('keeps keyboard focus in the email when opening a review link', function (): void {
    $this->withVite();
    [$owner, $workspace, $requests] = ownerWithAccessRequests('Dana Whitfield');
    $requests[0]->email->update(['subject' => str_repeat('Pricing and renewal terms for next year ', 5)]);

    visitAs($owner, "/app/{$workspace->slug}?reviewEmail={$requests[0]->id}", 320, 480)
        ->assertVisible('.fi-email-reader-panel button[aria-label="Share subject with Dana Whitfield"]')
        ->assertScript('document.querySelector(".fi-email-reader-panel [data-email-scroll-region]").clientHeight > 0', true)
        ->assertScript('document.activeElement.closest(".fi-email-reader-panel") !== null', true)
        ->keys('.fi-email-reader-panel :focus', 'Escape')
        ->assertMissing('.fi-email-reader-panel')
        ->assertScript('document.activeElement !== document.body', true)
        ->assertNoJavaScriptErrors();

    expect($requests[0]->refresh()->isOpen())->toBeTrue();
});

it('reviews full access from Requests and opens the approved email over the requester’s current page', function (): void {
    $this->withVite();
    Feature::for(null)->activate(EmailIntegration::class);

    $owner = User::factory()->withWorkspace()->create();
    $workspace = $owner->ownedWorkspaces()->first();
    $requester = User::factory()->create(['name' => 'Dana Whitfield', 'current_workspace_id' => $workspace->id]);
    $workspace->users()->attach($requester, ['role' => 'member']);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
    ]));
    $email = Email::factory()->private()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $owner->id,
        'connected_account_id' => $account->getKey(),
        'subject' => 'Confidential Thread',
    ]);
    $request = EmailAccessRequest::factory()->forTier(EmailPrivacyTier::FULL)->create([
        'requester_id' => $requester->id,
        'owner_id' => $owner->id,
        'email_id' => $email->getKey(),
    ]);

    openInbox($owner, $workspace)
        ->click(INBOX_PANEL.' [role=tab]:nth-child(2)')
        ->wait(0.3)
        ->assertSeeIn(INBOX_PANEL.' li[data-inbox-key]', 'Dana Whitfield requested the email and attachments')
        ->assertMissing(INBOX_PANEL.' [data-inbox-review]')
        ->click(INBOX_PANEL.' [aria-expanded=false]')
        ->click(INBOX_PANEL.' [data-inbox-review]')
        ->assertSeeIn('.fi-email-reader-panel', 'Confidential Thread')
        ->keys('.fi-email-reader-panel :focus', 'Escape')
        ->assertMissing('.fi-email-reader-panel')
        ->assertScript('document.activeElement.matches("'.INBOX_TRIGGER.'")', true)
        ->click(INBOX_TRIGGER)
        ->click(INBOX_PANEL.' [aria-expanded=false]')
        ->click(INBOX_PANEL.' [data-inbox-review]')
        ->assertSeeIn('.fi-email-reader-panel', 'Confidential Thread')
        ->click('.fi-email-reader-panel button[aria-label="Share email and attachments with Dana Whitfield"]')
        ->assertMissing('.fi-email-reader-panel')
        ->assertScript('document.activeElement.matches("'.INBOX_TRIGGER.'")', true)
        ->assertNoJavaScriptErrors();

    expect($request->refresh()->status)->toBe(EmailAccessRequestStatus::APPROVED);

    $path = "/app/{$workspace->slug}/people";
    openInbox($requester, $workspace, $path)
        ->assertSeeIn(INBOX_PANEL, 'Confidential Thread')
        ->click(INBOX_PANEL.' [data-inbox-main]:has-text("View email")')
        ->assertSeeIn('.fi-email-reader-panel', 'Confidential Thread')
        ->assertPathIs($path)
        ->click('.fi-email-reader-panel button[x-on\\:click="closeReader()"]')
        ->assertMissing('.fi-email-reader-panel')
        ->assertScript('document.activeElement.matches("'.INBOX_TRIGGER.'")', true)
        ->assertPathIs($path)
        ->assertNoJavaScriptErrors();

    expect($requester->notifications()->sole()->read_at)->not->toBeNull();
});

it('closes the panel on Escape and returns focus to the trigger', function (): void {
    $this->withVite();

    [$user, $workspace] = notifiedOwner('Send the renewal quote');

    openInbox($user, $workspace)
        ->wait(0.5)
        ->keys(INBOX_PANEL, 'Escape')
        ->wait(1)
        ->assertMissing(INBOX_PANEL)
        ->assertScript('document.activeElement?.classList.contains("fi-sidebar-notifications-btn")', true)
        ->assertNoJavaScriptErrors();
});
