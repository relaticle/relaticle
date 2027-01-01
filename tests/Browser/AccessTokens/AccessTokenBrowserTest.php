<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Account\Controllers\AccessTokenController;

mutates(AccessTokenController::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->path = "/app/{$this->user->currentWorkspace->slug}/settings/access-tokens";
});

it('copies a newly created access token to the clipboard', function (): void {
    $page = visitAs($this->user, $this->path, 1440, 900)
        ->fill(byRole('textbox', 'Token Name'), 'MCP integration')
        ->click(byRole('button', 'Create'))
        ->assertSee('Please copy your new access token.');

    $page->script(<<<'JS'
        void Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: { writeText: (text) => { window.copiedToken = text; return Promise.resolve(); } },
        })
        JS);

    $page->click(byRole('button', 'Copy to clipboard'))
        ->assertVisible(byRole('button', 'Copied!'))
        ->assertScript('document.querySelector("[role=dialog] input[readonly]").value.length', 48)
        ->assertScript('window.copiedToken === document.querySelector("[role=dialog] input[readonly]").value')
        ->assertNoJavaScriptErrors();
});

it('scrolls a table wider than its card so the row actions stay reachable', function (): void {
    $this->user->createToken('Deploy script for the staging environment', ['create', 'read', 'update', 'delete'], now()->addYear(), $this->user->current_workspace_id);

    $reached = '(() => {
        const table = document.querySelector("table[aria-label=\"Manage Access Tokens\"]")
        const scroller = table.parentElement
        const action = table.querySelector("tbody [aria-label^=Delete]")
        const isReachable = () => {
            const box = action.getBoundingClientRect()

            return box.right <= scroller.getBoundingClientRect().right && action.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2))
        }

        action.scrollIntoView({ block: "center", inline: "nearest" })
        const atRest = isReachable()
        scroller.scrollLeft = scroller.scrollWidth

        return [scroller.scrollWidth > scroller.clientWidth, atRest, isReachable()]
    })()';

    visitAs($this->user, $this->path, 1024, 768)
        ->assertSee('Deploy script')
        ->assertScript($reached, [true, true, true])
        ->assertNoJavaScriptErrors();
});
