<?php

declare(strict_types=1);

use App\Models\User;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\EmailIntegration\Http\Controllers\EmailPrivacyController;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;

mutates(EmailPrivacyController::class);

const HIDDEN_ROW = 'tr[data-address="legal@acme.example"]';

const ENFORCEMENT_LIST = '[data-slot=select-content]';

function openVisibility(int $width, int $height): AwaitableWebpage
{
    test()->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;

    WorkspaceEmailBlocklist::factory()->protected()->email('legal@acme.example')->create([
        'workspace_id' => $workspace->id,
        'created_by' => $user->id,
    ]);

    return visitAs($user, "/app/{$workspace->slug}/workspace/email/privacy", $width, $height)
        ->assertVisible(HIDDEN_ROW);
}

function enforcementPicker(): string
{
    return byRole('combobox', 'Enforcement level: legal@acme.example');
}

it('stacks each visibility entry into a card with a full-width search on a phone', function (): void {
    $card = "(() => {
        const row = document.querySelector('".HIDDEN_ROW."');
        const cells = [...row.querySelectorAll('td')].filter((cell) => cell.checkVisibility() && !cell.querySelector('button[aria-label^=Delete]')).map((cell) => ({ name: cell.firstElementChild.innerText.trim(), ...cell.getBoundingClientRect().toJSON() }));

        return [cells.map(({ name }) => name), cells.every(({ left, top }, index) => left === cells[0].left && (index === 0 || top > cells[index - 1].top))];
    })()";
    $search = "(() => { const { left, right } = document.querySelector('main [data-slot=input-group]').getBoundingClientRect(); return [Math.round(left), Math.round(innerWidth - right)]; })()";

    $page = openVisibility(393, 852)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertScript("document.querySelector('main thead').getBoundingClientRect().height <= 1", true)
        ->assertScript($card, [['Enforcement level', 'Last update', 'Added by'], true]);
    [$left, $right] = $page->script($search);

    expect($left)->toBe($right)->toBeLessThanOrEqual(16);
    $page->assertNoJavaScriptErrors();
});

it('opens the enforcement picker as a sheet along the bottom edge of a phone', function (): void {
    openVisibility(393, 852)
        ->click(enforcementPicker())
        ->assertVisible(ENFORCEMENT_LIST)
        ->wait(0.5)
        ->assertScript("(() => { const { left, right, bottom } = document.querySelector('".ENFORCEMENT_LIST."').getBoundingClientRect(); return [left, right === innerWidth, Math.round(bottom) === innerHeight]; })()", [0, true, true])
        ->assertNoJavaScriptErrors();
});

it('opens the enforcement picker above a trigger at the bottom of the window and keeps it there on scroll', function (): void {
    $page = openVisibility(1280, 720);
    $page->script("(() => { const main = document.querySelector('main'); main.firstElementChild.style.paddingBlock = '600px'; document.querySelector('".HIDDEN_ROW." [role=combobox]').scrollIntoView({ block: 'end', behavior: 'instant' }); })()");

    $place = "(() => {
        const list = document.querySelector('".ENFORCEMENT_LIST."').getBoundingClientRect();
        const trigger = document.querySelector('".HIDDEN_ROW." [role=combobox]').getBoundingClientRect();

        return { top: Math.round(trigger.top), isInside: list.top >= 0 && list.bottom <= innerHeight, above: Math.round(trigger.top - list.bottom), below: Math.round(list.top - trigger.bottom) };
    })()";

    $page->click(enforcementPicker())->assertVisible(ENFORCEMENT_LIST)->wait(0.3);
    $opened = $page->script($place);

    $page->script("document.querySelector('main').scrollBy({ top: 200, behavior: 'instant' })");
    $page->wait(0.3);
    $scrolled = $page->script($place);

    expect($opened)->toMatchArray(['isInside' => true, 'above' => 4])
        ->and($scrolled['top'])->toBe($opened['top'] - 200)
        ->and($scrolled['isInside'])->toBeTrue()
        ->and([$scrolled['above'], $scrolled['below']])->toContain(4);
    $page->assertNoJavaScriptErrors();
});

it('keeps the enforcement picker inside its card on the narrowest phone', function (): void {
    openVisibility(320, 568)
        ->assertScript("(() => { const trigger = document.querySelector('".HIDDEN_ROW." [role=combobox]'); return [trigger.getBoundingClientRect().right <= trigger.closest('td').getBoundingClientRect().right + 1, trigger.scrollWidth <= trigger.clientWidth]; })()", [true, true])
        ->assertScript('document.documentElement.scrollWidth <= innerWidth', true)
        ->assertNoJavaScriptErrors();
});
