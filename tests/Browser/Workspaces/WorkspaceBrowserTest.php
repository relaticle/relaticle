<?php

declare(strict_types=1);

use App\Http\Controllers\SwitchInvitationAccountController;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Web\Onboarding\Controllers\WorkspaceController;
use App\Web\Workspaces\Controllers\InvitationLinkController;
use App\Web\Workspaces\Controllers\PendingInvitationController;
use Pest\Browser\Api\AwaitableWebpage;

mutates(WorkspaceController::class, PendingInvitationController::class, InvitationLinkController::class, SwitchInvitationAccountController::class);

beforeEach(function (): void {
    $this->withVite();
});

function openInvitation(User $user, string $email): AwaitableWebpage
{
    $token = '';
    WorkspaceInvitation::factory()->withToken($token)->create([
        'workspace_id' => Workspace::factory()->create(['name' => 'Harbor Freight Partners', 'slug' => 'harbor-freight'])->getKey(),
        'email' => $email,
        'role' => 'member',
    ]);

    return visitAs($user, "/invitations/{$token}", 1440, 900);
}

function clickTwice(AwaitableWebpage $page, string $button): AwaitableWebpage
{
    $page->assertVisible(byRole('button', $button))
        ->script(<<<'JS'
            (() => {
                const count = (event) => sessionStorage.setItem(event.type, Number(sessionStorage.getItem(event.type)) + 1);
                window.addEventListener('click', count, true);
                window.addEventListener('submit', (event) => event.defaultPrevented || count(event));
            })()
            JS);

    $page->page()->locator(byRole('button', $button))->dblclick();

    return $page;
}

it('can create a new workspace through the browser', function (): void {
    $user = User::factory()->withWorkspace()->create();

    visitAs($user, '/app/new')
        ->assertSee('Create your workspace')
        ->assertMissing(byRole('textbox', 'Your name'))
        ->type('name', 'Second Workspace')
        ->type('slug', 'second-workspace')
        ->press('Continue')
        ->assertSee('Start with the people you already email')
        ->assertPathIs('/app/second-workspace/setup')
        ->assertDontSee('How did you hear about us?')
        ->click(byRole('button', "I'll add people and companies myself"))
        ->click(byRole('button', "Yes, I'm sure"))
        ->assertSee('Help us customize your workspace')
        ->click('Other')
        ->press('Continue')
        ->assertSee('Invite your team')
        ->press('Get started')
        ->assertPathIs('/app/second-workspace')
        ->assertSee('Workspace created')
        ->assertNoJavaScriptErrors();

    expect(Workspace::query()->where('name', 'Second Workspace')->whereBelongsTo($user, 'owner')->count())->toBe(1);
});

it('fits every role column of the compare roles table on a phone', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $table = inRole('dialog', 'Compare roles', byRole('region', 'Compare roles'));

    $page = visitAs($user, "/app/{$user->currentWorkspace->slug}/workspace/members", 390, 700)
        ->press('Invite workspace members')
        ->press('Compare roles')
        ->assertVisible($table);

    foreach ([390, 320] as $width) {
        $page->resize($width, 700)
            ->assertScript('innerWidth', $width)
            ->assertScript("(() => { const table = document.querySelector('[role=region][aria-label=\"Compare roles\"]'); const box = table.getBoundingClientRect(); return [table.scrollWidth - table.clientWidth, box.left >= 0 && box.right <= innerWidth]; })()", [0, true]);
    }

    $page->assertNoJavaScriptErrors();
});

it('keeps the menu of a member above the rows and the tab bar on a phone', function (): void {
    $user = User::factory()->withWorkspace()->create(['name' => 'Aaa Owner']);
    $workspace = $user->currentWorkspace;
    User::factory()->count(4)->sequence(fn ($sequence): array => ['name' => "Member {$sequence->index}"])->create()
        ->each(fn (User $member) => $workspace->users()->attach($member, ['role' => 'member']));

    visitAs($user, "/app/{$workspace->slug}/workspace/members", 390, 664)
        ->click(byRole('button', 'Actions Member 0'))
        ->assertVisible(byRole('menuitem', 'Change role'))
        ->wait(0.5)
        ->assertScript(<<<'JS'
            (() => {
                const sheet = document.querySelector('[data-react-sheet][data-open]');
                const box = sheet.getBoundingClientRect();
                const points = Array.from({ length: Math.floor(box.height / 18) - 1 }, (_, index) => box.top + 9 + index * 18);

                return points.length > 0
                    && Math.round(box.width) === innerWidth
                    && Math.round(box.bottom) === innerHeight
                    && points.every((y) => sheet.contains(document.elementFromPoint(innerWidth / 2, y)));
            })()
            JS, true)
        ->assertNoJavaScriptErrors();
});

it('asks a pending invitee to join or decline in a modal only those two buttons close', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $invite = fn (string $name, int $minutesAgo): WorkspaceInvitation => WorkspaceInvitation::factory()->create([
        'workspace_id' => Workspace::factory()->create(['name' => $name])->getKey(),
        'email' => $user->email,
        'created_at' => now()->subMinutes($minutesAgo),
    ]);
    $invite('Blue Ridge Advisory', 1);
    $second = $invite('Harbor Freight Partners', 0);

    $page = visitAs($user, "/app/{$user->currentWorkspace->slug}/companies", 1440, 900)
        ->assertVisible(byRole('alertdialog', 'Join Blue Ridge Advisory'))
        ->assertScript('[...document.querySelectorAll("[role=alertdialog] button")].map((button) => button.textContent)', ['Join Blue Ridge Advisory', 'Decline'])
        ->keys(':focus', 'Escape');
    $page->page()->locator('html')->click(['position' => ['x' => 5, 'y' => 5], 'force' => true]);

    $page->wait(0.3)
        ->assertVisible(byRole('alertdialog', 'Join Blue Ridge Advisory'))
        ->press('Decline')
        ->assertVisible(byRole('alertdialog', 'Join Harbor Freight Partners'))
        ->click(byRole('button', 'Join Harbor Freight Partners'))
        ->assertPathIs("/app/{$second->workspace->slug}")
        ->assertMissing('[role=alertdialog]')
        ->assertNoJavaScriptErrors();

    expect($user->belongsToWorkspace($second->workspace))->toBeTrue()
        ->and(WorkspaceInvitation::query()->count())->toBe(0);
});

it('joins once and says so when the emailed Join button is clicked twice', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create(['email' => 'invitee@example.test']);

    clickTwice(openInvitation($user, 'invitee@example.test'), 'Join Harbor Freight Partners')
        ->assertSee('You have joined Harbor Freight Partners.')
        ->assertPathIs('/app/harbor-freight')
        ->assertScript('[sessionStorage.click, sessionStorage.submit]', ['2', '1'])
        ->assertNoJavaScriptErrors();
});

it('reloads an invitation page the browser restores from its back-forward cache', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create(['email' => 'invitee@example.test']);
    $join = byRole('button', 'Join Harbor Freight Partners');

    $page = openInvitation($user, 'invitee@example.test');
    $page->script("(() => { window.isRestored = true; window.addEventListener('submit', (event) => event.preventDefault()); })()");
    $page->click($join)
        ->assertDisabled($join);

    $page->script("window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }))");

    $page->assertScript('window.isRestored === undefined')
        ->assertEnabled($join)
        ->assertNoJavaScriptErrors();
});

it('lets the switch-account button on a wrong-account invitation submit once', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create(['email' => 'someone-else@example.test']);

    clickTwice(openInvitation($user, 'invited@example.test'), 'Sign out and switch account')
        ->assertPathIs('/app/login')
        ->assertScript('[sessionStorage.click, sessionStorage.submit]', ['2', '1'])
        ->assertNoJavaScriptErrors();

    $this->assertGuest();
});
