<?php

declare(strict_types=1);

use App\Livewire\App\AccessTokens\CreateAccessToken;
use App\Livewire\App\AccessTokens\ManageAccessTokens;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;

mutates(CreateAccessToken::class, ManageAccessTokens::class);

it('lists enrichment with other MCP permissions only in eligible workspaces', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $other = Workspace::factory()->create();
    $other->users()->attach($user, ['role' => 'member']);
    Gate::define('offer-enrichment', fn (User $actor, string $workspaceId): bool => $workspaceId === $workspace->id);
    $client = resolve(ClientRepository::class)->createAuthorizationCodeGrantClient('Sales assistant', ['https://example.com/callback'], confidential: false);

    $url = '/oauth/authorize?'.http_build_query([
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://example.com/callback',
        'response_type' => 'code',
        'scope' => 'mcp:use',
        'code_challenge' => str_repeat('a', 43),
        'code_challenge_method' => 'S256',
    ]);

    $permission = '#permissionList li[data-abilities-any="enrichment:use"]';
    visitAs($user->refresh(), $url)
        ->assertVisible($permission)
        ->click("input[type=radio][value='{$other->id}']")
        ->assertDontSee(__('access-tokens.permissions.enrichment_description'))
        ->click("input[type=radio][value='{$workspace->id}']")
        ->assertVisible($permission)
        ->assertNoJavaScriptErrors();
});

it('explains enrichment without selecting the token permission', function (): void {
    $user = User::factory()->withWorkspace()->create();
    Gate::define('offer-enrichment', fn (User $actor, string $workspaceId): bool => true);

    $description = __('access-tokens.permissions.enrichment_description');
    $checkbox = 'input[value="enrichment:use"]';

    visitAs($user, "/app/{$user->currentWorkspace->slug}/settings/access-tokens")
        ->assertVisible($checkbox)
        ->assertDontSee($description)
        ->click('label:has(input[value="enrichment:use"]) [tabindex="0"]')
        ->assertSee($description)
        ->assertNotChecked($checkbox)
        ->assertNoJavaScriptErrors();
});

it('copies a newly created access token to the clipboard', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = visitAs($user, "/app/{$workspace->slug}")
        ->assertSee('New task')
        ->navigate("/app/{$workspace->slug}/settings/access-tokens")
        ->assertPathIs("/app/{$workspace->slug}/settings/access-tokens")
        ->waitForText('Create Access Token')
        ->assertScript('document.getElementById("form.name")?._x_model !== undefined')
        ->type('[id="form.name"]', 'MCP integration')
        ->click('button[wire\\:click="createToken"]')
        ->waitForText('Please copy your new access token.');

    $copied = $page->script(<<<'JS'
        (async () => {
            let copied = null;
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: { writeText: (text) => { copied = text; return Promise.resolve(); } },
            });

            const token = document.querySelector('input[readonly]').value;
            document.querySelector('button[x-on\\:click*="plainTextToken"]').click();
            await new Promise((resolve) => setTimeout(resolve, 0));

            return token.length > 0 && copied === token;
        })()
        JS);

    expect($copied)->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

it('scrolls a table wider than its card so the row actions stay reachable', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $user->tokens()->create([
        'name' => 'Deploy script',
        'token' => Str::random(40),
        'abilities' => ['create', 'read'],
        'workspace_id' => $workspace->id,
    ]);

    $page = visitAs($user, "/app/{$workspace->slug}/settings/access-tokens")
        ->resize(1280, 900)
        ->assertSee('Deploy script');

    $rowActionReachable = $page->script(<<<'JS'
        (() => {
            const card = [...document.querySelectorAll('.fi-ta-ctn')].find((table) => table.textContent.includes('Deploy script'))
            const scroller = card.querySelector('.fi-ta-content-ctn')

            scroller.scrollLeft = scroller.scrollWidth

            const action = card.querySelector('tbody tr td:last-child button')

            action.scrollIntoView({ block: 'center' })

            const box = action.getBoundingClientRect()
            const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2)

            return box.right <= card.getBoundingClientRect().right && action.contains(hit)
        })()
        JS);

    expect($rowActionReachable)->toBeTrue();
});

it('keeps a table sheet above the sections that follow it on a phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = visitAs($user, "/app/{$workspace->slug}/settings/access-tokens", 390, 664)
        ->assertVisible('.fi-ta-col-manager-dropdown button >> nth=0')
        ->click('.fi-ta-col-manager-dropdown button >> nth=0')
        ->assertVisible('.fi-ta-col-manager-dropdown .fi-dropdown-panel >> nth=0')
        ->wait(0.5);

    $page->script("document.querySelectorAll('.fi-ta-header-ctn')[1].scrollIntoView({ block: 'center' })");

    $coveredBySheet = <<<'JS'
        (() => {
            const sheet = document.querySelector('.fi-ta-col-manager-dropdown .fi-dropdown-panel');
            const box = sheet.getBoundingClientRect();
            const points = [];

            for (let y = box.top + 6; y < Math.min(box.bottom, innerHeight) - 2; y += 18) {
                points.push(y);
            }

            return {
                points: points.length > 0,
                fullWidth: Math.round(box.width) === innerWidth,
                covered: points.every((y) => sheet.contains(document.elementFromPoint(innerWidth / 2, y))),
            };
        })();
    JS;

    expect($page->script($coveredBySheet))->toBe(['points' => true, 'fullWidth' => true, 'covered' => true]);
});
