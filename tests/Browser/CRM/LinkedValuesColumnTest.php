<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use Relaticle\CustomAttributes\Filament\Integration\Components\Tables\Columns\EmailColumn;
use Relaticle\CustomAttributes\Services\TenantContextService;

mutates(EmailColumn::class);

const EMAILS_CELL = '[class~="fi-ta-cell-custom-attributes.emails"]';

const EMAIL_MENU_ITEMS = "[...document.querySelectorAll('[role=menu][aria-label=\"All email addresses\"] [role=menuitem] a')]";

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();

    $this->actingAs($this->user);
    TenantContextService::setTenantId($this->workspace->getKey());

    People::factory()->recycle([$this->user, $this->workspace])->create([
        'name' => 'Nora Hale',
        'custom_attributes' => ['emails' => ['nora@acme.com', 'nora@acme.io', 'nora@acme.dev']],
    ]);
});

it('shows the first email in the row and builds the rest of the menu only when it opens', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->waitForText('nora@acme.com')
        ->assertScript("[...document.querySelectorAll('".EMAILS_CELL." span[aria-hidden=true]')].map((span) => span.textContent.trim()).find((text) => text.startsWith('+'))", '+2')
        ->assertScript(EMAIL_MENU_ITEMS.'.length', 0);

    $page->script("[...document.querySelectorAll('".EMAILS_CELL." span[aria-hidden=true]')].find((span) => span.textContent.trim().startsWith('+')).click()");

    $page->assertScript(filterBarWaitFor(EMAIL_MENU_ITEMS.'.length === 3'), true)
        ->assertScript(EMAIL_MENU_ITEMS.".map((link) => link.textContent.trim() + ' ' + link.getAttribute('href')).join('|')", 'nora@acme.com mailto:nora@acme.com|nora@acme.io mailto:nora@acme.io|nora@acme.dev mailto:nora@acme.dev')
        ->assertScript("document.querySelector('[role=menu][aria-label=\"All email addresses\"]').getBoundingClientRect().height > 0", true)
        ->assertScript("document.querySelectorAll('[role=menu][aria-label=\"All email addresses\"] [role=menuitem] button')[1].getAttribute('aria-label')", 'Copy nora@acme.io to clipboard');

    $copied = $page->script(<<<'JS'
        (async () => {
            let copied = null;
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: { writeText: (text) => { copied = text; return Promise.resolve(); } },
            });

            document.querySelectorAll('[role=menu][aria-label="All email addresses"] [role=menuitem] button')[1].click();
            await new Promise((resolve) => setTimeout(resolve, 0));

            return copied;
        })()
        JS);

    expect($copied)->toBe('nora@acme.io');

    $page->assertNoJavaScriptErrors();
});
