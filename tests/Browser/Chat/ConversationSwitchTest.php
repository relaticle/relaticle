<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pest\Browser\Api\AwaitableWebpage;
use Tests\Helpers\ChatBrowser;
use Tests\Helpers\ChatDocument;

mutates(ChatPageController::class);

it('places the conversation title in the topbar and the toggle beside the workspace menu', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $workspace->update(['name' => 'Acme']);
    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'Pipeline review');
    $title = inRole('navigation', 'Topbar', byRole('heading', 'Pipeline review'));
    $collapse = byRole('button', 'Collapse sidebar');
    $expand = byRole('button', 'Expand sidebar');

    $page = visitAs($user, "/app/{$workspace->slug}/chats/{$conversationId}", 1440, 900)
        ->assertVisible($title)
        ->assertMissing('main h1')
        ->assertVisible($collapse)
        ->assertNoJavaScriptErrors();

    $center = fn (array $box): float => $box['y'] + $box['height'] / 2;
    $menuBox = boxOf($page, '#sidebar >> '.byRole('button', 'Acme'));
    $toggleBox = boxOf($page, "#sidebar >> {$collapse}");
    $titleBox = boxOf($page, $title);
    $sidebarBox = boxOf($page, '#sidebar');
    $topbarBox = boxOf($page, byRole('navigation', 'Topbar'));
    $chatBox = boxOf($page, '[data-chat-context="conversation"]');
    $composerBox = boxOf($page, '[data-chat-composer]');

    expect($toggleBox['x'] - $menuBox['x'] - $menuBox['width'])->toBeGreaterThanOrEqual(4)->toBeLessThanOrEqual(8)
        ->and($titleBox['x'])->toBeGreaterThanOrEqual($sidebarBox['x'] + $sidebarBox['width'])
        ->and($center($toggleBox))->toEqualWithDelta($center($menuBox), 0.5)
        ->and($center($titleBox))->toEqualWithDelta($center($menuBox), 0.5)
        ->and($topbarBox['height'])->toEqual(48)
        ->and($chatBox['y'])->toEqual($topbarBox['y'] + $topbarBox['height'])
        ->and($composerBox['y'] + $composerBox['height'])->toBeLessThanOrEqual(900);

    $page->click($collapse)
        ->assertScript("document.querySelector('#sidebar').offsetWidth", 48)
        ->assertVisible($expand)
        ->assertMissing($collapse)
        ->click($expand)
        ->assertVisible($collapse)
        ->assertMissing($expand)
        ->resize(390, 844)
        ->assertVisible($title)
        ->assertMissing($expand)
        ->assertMissing('[data-sidebar-toggle]')
        ->assertVisible('[data-slot=bottom-tabs] [data-tab=rela][aria-current=page]');

    $page->script(<<<JS
        (() => window.dispatchEvent(new CustomEvent('chat:renamed', {
            detail: { conversationId: '{$conversationId}', title: 'Updated pipeline review' },
        })))();
    JS);

    $page->assertVisible(inRole('navigation', 'Topbar', byRole('heading', 'Updated pipeline review')))
        ->assertNoJavaScriptErrors();
});

it('keeps chat history and offers a new chat once the first message names the chat on a phone', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'New chat');
    $history = inRole('navigation', 'Topbar', byRole('button', 'Chat history'));
    $newChat = inRole('navigation', 'Topbar', byRole('link', 'New chat'));

    $page = visitAs($user, "/app/{$workspace->slug}/chats", 390, 844)
        ->assertVisible($history)
        ->assertMissing($newChat);

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.conversationId = '{$conversationId}';
            window.dispatchEvent(new CustomEvent('chat:conversation-created', { detail: { id: '{$conversationId}', context: 'conversation' } }));
        })();
    JS);

    $page->assertVisible($newChat);
    $page->script("window.dispatchEvent(new CustomEvent('chat:renamed', { detail: { conversationId: '{$conversationId}', title: 'Pipeline review' } }))");

    $page->assertVisible(inRole('navigation', 'Topbar', byRole('heading', 'Pipeline review')))
        ->assertVisible($history)
        ->assertVisible($newChat)
        ->assertNoJavaScriptErrors();
});

it('does not scroll sideways on a phone', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'Pipeline review');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId);

    foreach ([390, 320] as $width) {
        $page->resize($width, 700)->wait(0.3);

        expect($page->script('document.documentElement.scrollWidth - window.innerWidth'))->toBeLessThanOrEqual(0);
    }
});

function switchTestInsertMessage(string $conversationId, User $user, string $role, string $content, ?CarbonImmutable $at = null): void
{
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => $role,
        'content' => $content,
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => $at ?? now(),
        'updated_at' => $at ?? now(),
    ]);
}

function switchTestArmSwitchProbe(AwaitableWebpage $page): void
{
    $page->script(<<<'JS'
        (() => {
            window.__switchPaint = null;
            window.__switchNavigated = null;
            window.addEventListener('chat:cache-painted', (e) => {
                if (window.__switchPaint) return;
                const el = document.querySelector('[data-chat-context="conversation"] [role="log"]');
                window.__switchPaint = {
                    at: performance.now(),
                    conversationId: e.detail?.conversationId ?? null,
                    text: el ? el.textContent : null,
                };
            }, { once: true });
            document.addEventListener('inertia:navigate', () => {
                if (window.__switchNavigated) return;
                window.__switchNavigated = performance.now();
            }, { once: true });
            return true;
        })();
    JS);
}

/**
 * @return array{paint: array{at: float, conversationId: ?string, text: ?string}|null, navigatedAt: float|null}
 */
function switchTestReadSwitchProbe(AwaitableWebpage $page): array
{
    $page->assertScript('(() => !!(window.__switchPaint && window.__switchNavigated))()');

    /** @var array{paint: array{at: float, conversationId: ?string, text: ?string}|null, navigatedAt: float|null} $state */
    $state = $page->script(<<<'JS'
        (() => ({ paint: window.__switchPaint ?? null, navigatedAt: window.__switchNavigated ?? null }))();
    JS);

    return $state;
}

it('paints a previously visited conversation instantly, strictly before the real navigation swap', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat a', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat b', $conversationB);
    switchTestInsertMessage($conversationA, $user, 'user', 'Alpha seed message');
    switchTestInsertMessage($conversationB, $user, 'user', 'Bravo seed message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('Alpha seed message');

    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationB}\"]")
        ->assertPathIs("/app/{$workspace->slug}/chats/{$conversationB}")
        ->assertSourceHas('Bravo seed message');

    switchTestArmSwitchProbe($page);
    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationA}\"]");
    $probe = switchTestReadSwitchProbe($page);

    expect($probe['paint'])->not->toBeNull();
    expect($probe['paint']['conversationId'])->toBe($conversationA);
    expect($probe['paint']['text'])->toContain('Alpha seed message');
    expect($probe['navigatedAt'])->not->toBeNull();
    expect($probe['paint']['at'])->toBeLessThan($probe['navigatedAt']);

    $page->assertPathIs("/app/{$workspace->slug}/chats/{$conversationA}")
        ->assertSourceHas('Alpha seed message');
});

it('reconciles a cached (stale) paint against server truth once the real switch completes', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat a', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat b', $conversationB);
    switchTestInsertMessage($conversationA, $user, 'user', 'Alpha original message');
    switchTestInsertMessage($conversationB, $user, 'user', 'Bravo original message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('Alpha original message');

    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationB}\"]")
        ->assertPathIs("/app/{$workspace->slug}/chats/{$conversationB}")
        ->assertSourceHas('Bravo original message');

    switchTestInsertMessage($conversationA, $user, 'assistant', 'Alpha message inserted while B was open', now()->addSecond());

    switchTestArmSwitchProbe($page);
    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationA}\"]");
    $probe = switchTestReadSwitchProbe($page);

    expect($probe['paint'])->not->toBeNull();
    expect($probe['paint']['text'])->toContain('Alpha original message');
    expect($probe['paint']['text'])->not->toContain('Alpha message inserted while B was open');

    $page->assertPathIs("/app/{$workspace->slug}/chats/{$conversationA}")
        ->assertSourceHas('Alpha message inserted while B was open');
});

it('never paints a transcript cached under a different user', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationA = (string) Str::uuid7();
    $conversationB = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat a', $conversationA);
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat b', $conversationB);
    switchTestInsertMessage($conversationA, $user, 'user', 'Alpha real message');
    switchTestInsertMessage($conversationB, $user, 'user', 'Bravo real message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationA)
        ->assertSourceHas('Alpha real message');

    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationB}\"]")
        ->assertPathIs("/app/{$workspace->slug}/chats/{$conversationB}")
        ->assertSourceHas('Bravo real message');

    $conversationAJson = json_encode($conversationA);
    $tampered = $page->script(<<<JS
        (() => {
            const current = window.__chatConversationCache;
            if (!current) return false;
            const entries = new Map(current.entries);
            entries.set({$conversationAJson}, [{
                role: 'assistant',
                content: 'LEAKED CONTENT FROM ANOTHER USER',
                clientKey: 'spoofed-1',
                rendered: true,
                prerendered: true,
                pending_actions: [],
                feedback: null,
            }]);
            window.__chatConversationCache = { owner: 'someone-else-entirely', entries };
            return true;
        })();
    JS);
    expect($tampered)->toBeTrue();

    $page->script(<<<'JS'
        (() => {
            window.__switchLeakSeen = false;
            const target = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            if (!target) return false;
            const observer = new MutationObserver(() => {
                if (target.textContent && target.textContent.includes('LEAKED CONTENT FROM ANOTHER USER')) {
                    window.__switchLeakSeen = true;
                }
            });
            observer.observe(target, { childList: true, subtree: true, characterData: true });
            return true;
        })();
    JS);

    $page->click("nav[aria-label=\"Sidebar navigation\"] a[href*=\"{$conversationA}\"]")
        ->assertPathIs("/app/{$workspace->slug}/chats/{$conversationA}")
        ->assertSourceHas('Alpha real message');

    $leakSeen = $page->script(<<<'JS'
        (() => window.__switchLeakSeen === true)();
    JS);
    expect($leakSeen)->toBeFalse();

    $ownerAfter = $page->script(<<<'JS'
        (() => window.__chatConversationCache?.owner ?? null)();
    JS);
    expect($ownerAfter)->not->toBe('someone-else-entirely');
});

it('caps the conversation cache at 5 entries, evicting the least recently used', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationSeed = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'chat seed', $conversationSeed);
    switchTestInsertMessage($conversationSeed, $user, 'user', 'Seed message');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationSeed)
        ->assertSourceHas('Seed message');

    $resolveInterface = ChatBrowser::resolveInterface();

    $afterSixthStash = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            const ids = ['lru-1', 'lru-2', 'lru-3', 'lru-4', 'lru-5', 'lru-6'];
            for (const id of ids) {
                data.conversationId = id;
                data.messages = [{ role: 'user', content: 'msg for ' + id, clientKey: id }];
                data.stashConversationCache();
            }
            const cache = window.__chatConversationCache;
            return { size: cache.entries.size, keys: Array.from(cache.entries.keys()) };
        })();
    JS);

    expect($afterSixthStash['size'])->toBe(5);
    expect($afterSixthStash['keys'])->toBe(['lru-2', 'lru-3', 'lru-4', 'lru-5', 'lru-6']);

    $afterRecencyBump = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.conversationId = 'scratch-outgoing';
            data.messages = [{ role: 'user', content: 'scratch', clientKey: 'scratch-outgoing' }];
            const switched = data.switchConversation('lru-2');
            const cache = window.__chatConversationCache;
            return { switched, keys: Array.from(cache.entries.keys()) };
        })();
    JS);

    expect($afterRecencyBump['switched'])->toBeTrue();
    expect($afterRecencyBump['keys'])->toHaveCount(5);
    expect($afterRecencyBump['keys'])->toContain('lru-2');
    expect($afterRecencyBump['keys'])->not->toContain('lru-3');
});
