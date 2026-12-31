<?php

declare(strict_types=1);

use App\Models\User;
use Relaticle\EmailIntegration\Http\Controllers\EmailVisibilityController;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

mutates(EmailVisibilityController::class);

it('stacks each visibility entry into a card with a full-width search on a phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    WorkspaceEmailBlocklist::factory()->protected()->domain('acme.example')->create([
        'workspace_id' => $workspace->id,
        'created_by' => $user->id,
    ]);

    visitAs($user, "/app/{$workspace->slug}/workspace/email/privacy", 393, 852)
        ->waitForText('acme.example')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertScript("getComputedStyle(document.querySelector('.ei-stacked-table > thead')).display", 'none')
        ->assertScript("getComputedStyle(document.querySelector('.ei-stacked-table td[data-label]'), '::before').content !== 'none'", true)
        ->assertScript("(() => { const field = document.querySelector('.ei-visibility-search .fi-ta-search-field').getBoundingClientRect(); return Math.round(field.width) === document.querySelector('.ei-visibility-search').clientWidth; })()", true)
        ->assertNoJavaScriptErrors();
});

it('opens the enforcement picker as a sheet along the bottom edge of a phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    WorkspaceEmailBlocklist::factory()->protected()->email('legal@acme.example')->create([
        'workspace_id' => $workspace->id,
        'created_by' => $user->id,
    ]);

    visitAs($user, "/app/{$workspace->slug}/workspace/email/privacy", 393, 852)
        ->waitForText('legal@acme.example')
        ->click('.ei-enforcement-picker-trigger')
        ->wait(0.5)
        ->assertScript("(() => { const r = document.querySelector('[data-sheet]').getBoundingClientRect(); return r.left === 0 && r.right === innerWidth && Math.round(r.bottom) === innerHeight; })()", true)
        ->assertNoJavaScriptErrors();
});

it('opens the enforcement picker above a trigger at the bottom of the window and keeps it there on scroll', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    WorkspaceEmailBlocklist::factory()->protected()->email('legal@acme.example')->create([
        'workspace_id' => $workspace->id,
        'created_by' => $user->id,
    ]);

    $page = visitAs($user, "/app/{$workspace->slug}/workspace/email/privacy", 1280, 720)
        ->waitForText('legal@acme.example');

    $page->script("document.querySelector('.fi-main').style.paddingTop = '600px'; document.querySelector('.fi-main').style.paddingBottom = '600px'; document.querySelector('.ei-enforcement-picker-trigger').scrollIntoView({ block: 'end' })");
    $page->click('.ei-enforcement-picker-trigger')->wait(0.3);

    $placement = "(() => { const menu = document.querySelector('[data-sheet]').getBoundingClientRect(); const trigger = document.querySelector('.ei-enforcement-picker-trigger').getBoundingClientRect(); return [menu.bottom <= innerHeight, Math.round(trigger.top - menu.bottom)]; })()";

    $anchored = "(() => { const menu = document.querySelector('[data-sheet]').getBoundingClientRect(); const trigger = document.querySelector('.ei-enforcement-picker-trigger').getBoundingClientRect(); return [menu.bottom <= innerHeight, Math.round(Math.min(Math.abs(trigger.top - menu.bottom), Math.abs(menu.top - trigger.bottom)))]; })()";

    $page->assertScript($placement, [true, 4]);

    $page->script('window.scrollBy(0, 200)');
    $page->wait(0.3)->assertScript($anchored, [true, 4])->assertNoJavaScriptErrors();
});

it('keeps the enforcement picker inside its card on the narrowest phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    WorkspaceEmailBlocklist::factory()->protected()->email('legal@acme.example')->create([
        'workspace_id' => $workspace->id,
        'created_by' => $user->id,
    ]);

    visitAs($user, "/app/{$workspace->slug}/workspace/email/privacy", 320, 568)
        ->waitForText('legal@acme.example')
        ->assertScript("(() => { const trigger = document.querySelector('.ei-enforcement-picker-trigger'); const card = trigger.closest('td').getBoundingClientRect(); return trigger.getBoundingClientRect().right <= card.right + 1; })()", true)
        ->assertScript("(() => { const label = document.querySelector('.ei-enforcement-picker-trigger > span'); return label.scrollWidth <= label.clientWidth; })()", true)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertNoJavaScriptErrors();
});
