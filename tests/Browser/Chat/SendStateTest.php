<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Playwright\Playwright;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class);

function chatWarmUpRateLimiter(AwaitableWebpage $page): void
{
    config()->set('chat.rate_limit_per_minute', 10);

    Playwright::usingTimeout(60_000, function () use ($page): void {
        for ($i = 0; $i < 10; $i++) {
            $page->script(<<<'JS'
                (async () => {
                    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    await fetch('/chat/conversations', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ document: { type: 'doc', content: [{ type: 'paragraph', content: [{ type: 'text', text: 'warmup' }] }] } }),
                    });
                    return true;
                })();
            JS);
        }
    });
}

it('carries the optimistic bubble through sending then sent on a real send', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $sendingState = $page->script(<<<JS
        (() => {
            {$resolveInterface}

            window.Echo = null;
            data.localEditor().setText('hello state machine');
            data.sendMessage();

            return data.messages.find((m) => m.role === 'user')?.sendState ?? null;
        })();
    JS);

    expect($sendingState)->toBe('sending');

    $page->assertScript(<<<JS
        (() => {
            {$resolveInterface}
            const msg = data.messages.find((m) => m.role === 'user');
            return msg?.sendState ?? null;
        })()
    JS, 'sent');

    $domSentBubbles = $page->script(<<<'JS'
        (() => document.querySelectorAll('[data-user-bubble][data-send-state="sent"]').length)();
    JS);

    expect($domSentBubbles)->toBe(1);
});

it('renders no delivery receipt on a sending or sent bubble', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'receipt-free transcript');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            ['sending', 'sent', 'failed'].forEach((sendState) => {
                data.messages.push(data.ensureClientKey({
                    role: 'user',
                    content: 'receipt probe ' + sendState,
                    sendState,
                    editing: false,
                    editText: '',
                    created_at: new Date().toISOString(),
                }));
            });
            return true;
        })();
    JS);

    $receipts = $page->script(<<<'JS'
        (() => ({
            sending: document.querySelectorAll('[data-user-bubble][data-send-state="sending"] [role="status"]').length,
            sent: document.querySelectorAll('[data-user-bubble][data-send-state="sent"] [role="status"]').length,
            failedNotices: document.querySelectorAll('[data-user-bubble][data-send-state="failed"] [role="alert"]').length,
            failedResends: document.querySelectorAll('[data-user-bubble][data-send-state="failed"] [data-resend-button]').length,
        }))();
    JS);

    expect($receipts['sending'])->toBe(0)
        ->and($receipts['sent'])->toBe(0)
        ->and($receipts['failedNotices'])->toBe(1)
        ->and($receipts['failedResends'])->toBe(1);
});

/**
 * @return array{userCount: int, domUserBubbles: int, domFailedBubbles: int, clientKey: string|null}
 */
function chatTriggerRateLimitedFailure(AwaitableWebpage $page, string $resolveInterface): array
{
    $page->script(<<<'JS'
        (() => { window.Echo = null; return true; })();
    JS);

    chatWarmUpRateLimiter($page);

    $failedState = Playwright::usingTimeout(60_000, fn (): mixed => $page->script(<<<JS
        (async () => {
            {$resolveInterface}
            data.localEditor().setText('rate limited message');
            await data.sendMessage();
            return data.messages.find((m) => m.role === 'user')?.sendState ?? null;
        })();
    JS));

    expect($failedState)->toBe('failed');

    return $page->script(<<<JS
        (() => {
            {$resolveInterface}
            const failedMsg = data.messages.find((m) => m.role === 'user');
            return {
                userCount: data.messages.filter((m) => m.role === 'user').length,
                domUserBubbles: document.querySelectorAll('[data-user-bubble]').length,
                domFailedBubbles: document.querySelectorAll('[data-user-bubble][data-send-state="failed"]').length,
                clientKey: failedMsg?.clientKey ?? null,
            };
        })();
    JS);
}

it('marks an optimistic bubble failed on rate limit, and a real click resend does not duplicate it', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $afterFailure = chatTriggerRateLimitedFailure($page, $resolveInterface);
    expect($afterFailure)->toMatchArray(['userCount' => 1, 'domUserBubbles' => 1, 'domFailedBubbles' => 1]);
    expect($afterFailure['clientKey'])->not->toBeNull();

    $throttleBanner = $page->script(<<<'JS'
        (() => {
            const banner = [...document.querySelectorAll('span[aria-hidden="true"]')]
                .find((el) => el.textContent.includes('Sending again in'));
            return banner ? banner.textContent.replace(/\s+/g, ' ').trim() : null;
        })();
    JS);
    expect($throttleBanner)->toContain('Sending too fast. Sending again in')
        ->not->toContain(' plan')
        ->not->toContain('null');

    $page->click('[data-resend-button]');

    $page->assertScript(<<<JS
        (() => {
            {$resolveInterface}
            const msg = data.messages.find((m) => m.role === 'user');
            return msg?.sendState ?? null;
        })()
    JS, 'failed');

    $stillFailed = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            const msg = data.messages.find((m) => m.role === 'user');
            return {
                sendState: msg?.sendState ?? null,
                clientKey: msg?.clientKey ?? null,
                userCount: data.messages.filter((m) => m.role === 'user').length,
                domUserBubbles: document.querySelectorAll('[data-user-bubble]').length,
            };
        })();
    JS);

    expect($stillFailed['sendState'])->toBe('failed');
    expect($stillFailed['clientKey'])->toBe($afterFailure['clientKey']);
    expect($stillFailed['userCount'])->toBe(1);
    expect($stillFailed['domUserBubbles'])->toBe(1);
});

it('recovers a failed bubble to sent once the rate limit window clears, reusing the same clientKey', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $afterFailure = chatTriggerRateLimitedFailure($page, $resolveInterface);

    expect($afterFailure['clientKey'])->not->toBeNull();

    $this->travel(61)->seconds();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            const failedMsg = data.messages.find((m) => m.role === 'user');
            data.resendMessage(failedMsg);
            return true;
        })();
    JS);

    $page->assertScript(<<<JS
        (() => {
            {$resolveInterface}
            const msg = data.messages.find((m) => m.role === 'user');
            return msg?.sendState ?? null;
        })()
    JS, 'sent');

    $afterResend = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            const resentMsg = data.messages.find((m) => m.role === 'user');
            return {
                userCount: data.messages.filter((m) => m.role === 'user').length,
                domUserBubbles: document.querySelectorAll('[data-user-bubble]').length,
                clientKey: resentMsg?.clientKey ?? null,
            };
        })();
    JS);

    expect($afterResend['userCount'])->toBe(1);
    expect($afterResend['domUserBubbles'])->toBe(1);
    expect($afterResend['clientKey'])->toBe($afterFailure['clientKey']);
});

it('keeps the transcript non-empty when a regenerate resend hits the rate limit (issue #499)', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'test');

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            window.Echo = null;
            data.conversationId = {$conversationIdJson};

            data.messages = [
                data.ensureClientKey({ role: 'user', content: 'first attempt', sendState: 'sent', editing: false, editText: '', page_context: null }),
                data.ensureClientKey({ role: 'assistant', content: 'first reply', pending_actions: [], paywall: null, sessionExpired: false, rendered: true, prerendered: true }),
            ];
            return true;
        })();
    JS);

    chatWarmUpRateLimiter($page);

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.regenerateMessage(1);
            return true;
        })();
    JS);

    $page->assertScript(<<<JS
        (() => {
            {$resolveInterface}
            const msg = data.messages.find((m) => m.role === 'user');
            return msg?.sendState ?? null;
        })()
    JS, 'failed');

    $result = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            return {
                totalCount: data.messages.length,
                userCount: data.messages.filter((m) => m.role === 'user').length,
                failedCount: data.messages.filter((m) => m.sendState === 'failed').length,
                conversationIdUnchanged: data.conversationId === {$conversationIdJson},
            };
        })();
    JS);

    expect($result['totalCount'])->toBe(1);
    expect($result['userCount'])->toBe(1);
    expect($result['failedCount'])->toBe(1);
    expect($result['conversationIdUnchanged'])->toBeTrue();
});

it('leaves the transcript untouched when regenerate is triggered while an earlier send is still rate-limited (issue #499)', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'test');

    $targetMessageId = (string) Str::uuid7();
    DB::table('agent_conversation_messages')->insert([
        'id' => $targetMessageId,
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'test',
        'role' => 'user',
        'content' => 'first attempt',
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '[]',
        'meta' => '[]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);
    $targetMessageIdJson = json_encode($targetMessageId);

    $result = $page->script(<<<JS
        (async () => {
            {$resolveInterface}

            window.Echo = null;
            data.conversationId = {$conversationIdJson};

            data.messages = [
                data.ensureClientKey({ id: {$targetMessageIdJson}, role: 'user', content: 'first attempt', sendState: 'sent', editing: false, editText: '', page_context: null }),
                data.ensureClientKey({ role: 'assistant', content: 'first reply', pending_actions: [], paywall: null, sessionExpired: false, rendered: true, prerendered: true }),
                data.ensureClientKey({ role: 'user', content: 'second attempt', sendState: 'failed', editing: false, editText: '', page_context: null }),
            ];

            const failedMsg = data.messages[data.messages.length - 1];
            data.rateLimit = { secondsLeft: 30, timerId: null, userMsg: failedMsg };

            await data.regenerateMessage(1);

            return {
                totalCount: data.messages.length,
                roles: data.messages.map((m) => m.role),
                contents: data.messages.map((m) => m.content),
                rateLimitStillActive: data.rateLimit !== null,
                rateLimitSecondsLeft: data.rateLimit?.secondsLeft ?? null,
            };
        })();
    JS);

    expect($result['totalCount'])->toBe(3);
    expect($result['roles'])->toBe(['user', 'assistant', 'user']);
    expect($result['contents'])->toBe(['first attempt', 'first reply', 'second attempt']);
    expect($result['rateLimitStillActive'])->toBeTrue();
    expect($result['rateLimitSecondsLeft'])->toBe(30);

    $supersededAt = DB::table('agent_conversation_messages')
        ->where('id', $targetMessageId)
        ->value('superseded_at');

    expect($supersededAt)->toBeNull();
});

it('leaves the transcript untouched when retryTurn is triggered while an earlier send is still rate-limited (issue #499 sibling)', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'test');

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);

    $result = $page->script(<<<JS
        (async () => {
            {$resolveInterface}

            window.Echo = null;
            data.conversationId = {$conversationIdJson};

            data.messages = [
                data.ensureClientKey({ role: 'user', content: 'first attempt', sendState: 'sent', editing: false, editText: '', page_context: null }),
                data.ensureClientKey({ role: 'assistant', content: '', streamError: 'The assistant took too long to respond.', retryable: true, pending_actions: [], paywall: null, sessionExpired: false, rendered: true, prerendered: true }),
                data.ensureClientKey({ role: 'user', content: 'second attempt', sendState: 'failed', editing: false, editText: '', page_context: null }),
            ];

            const streamErrorMsg = data.messages[1];
            const failedMsg = data.messages[2];
            data.rateLimit = { secondsLeft: 30, timerId: null, userMsg: failedMsg };

            await data.retryTurn(streamErrorMsg);

            return {
                totalCount: data.messages.length,
                roles: data.messages.map((m) => m.role),
                contents: data.messages.map((m) => m.content),
                rateLimitStillActive: data.rateLimit !== null,
            };
        })();
    JS);

    expect($result['totalCount'])->toBe(3);
    expect($result['roles'])->toBe(['user', 'assistant', 'user']);
    expect($result['contents'])->toBe(['first attempt', '', 'second attempt']);
    expect($result['rateLimitStillActive'])->toBeTrue();

    expect(DB::table('agent_conversation_messages')
        ->where('conversation_id', $conversationId)
        ->count())->toBe(0);
});

it('does not permanently supersede the edited turn when saveEdit is triggered while an earlier send is still rate-limited (issue #499 sibling: saveEdit)', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'test');

    $editedMessageId = (string) Str::uuid7();
    DB::table('agent_conversation_messages')->insert([
        'id' => $editedMessageId,
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'test',
        'role' => 'user',
        'content' => 'first attempt',
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '[]',
        'meta' => '[]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);
    $editedMessageIdJson = json_encode($editedMessageId);

    $result = Playwright::usingTimeout(60_000, fn (): mixed => $page->script(<<<JS
        (async () => {
            {$resolveInterface}

            window.Echo = null;
            data.conversationId = {$conversationIdJson};

            data.messages = [
                data.ensureClientKey({ id: {$editedMessageIdJson}, role: 'user', content: 'first attempt', editing: true, editText: 'edited while rate limited', sendState: 'sent', page_context: null }),
                data.ensureClientKey({ role: 'assistant', content: 'first reply', pending_actions: [], paywall: null, sessionExpired: false, rendered: true, prerendered: true }),
                data.ensureClientKey({ role: 'user', content: 'second attempt', sendState: 'failed', editing: false, editText: '', page_context: null }),
            ];

            const failedMsg = data.messages[data.messages.length - 1];
            data.rateLimit = { secondsLeft: 30, timerId: null, userMsg: failedMsg };

            const targetMsg = data.messages[0];

            await data.saveEdit(targetMsg, 0);

            return {
                totalCount: data.messages.length,
                roles: data.messages.map((m) => m.role),
                contents: data.messages.map((m) => m.content),
                stillEditing: targetMsg.editing,
                rateLimitStillActive: data.rateLimit !== null,
            };
        })();
    JS));

    expect($result['totalCount'])->toBe(3);
    expect($result['roles'])->toBe(['user', 'assistant', 'user']);
    expect($result['contents'])->toBe(['first attempt', 'first reply', 'second attempt']);
    expect($result['stillEditing'])->toBeTrue();
    expect($result['rateLimitStillActive'])->toBeTrue();

    $supersededAt = DB::table('agent_conversation_messages')
        ->where('id', $editedMessageId)
        ->value('superseded_at');

    expect($supersededAt)->toBeNull();
});

it('does not soft-lock the composer when subscribeToConversation throws on a non-first message', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'test');

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            data.conversationId = {$conversationIdJson};

            window.Echo = { private: () => { throw new Error('channel boom'); } };

            data.localEditor().setText('this must not soft-lock the composer');
            data.sendMessage();
            return true;
        })();
    JS);

    $page->assertScript(<<<JS
        (() => {
            {$resolveInterface}
            const msg = data.messages.find((m) => m.role === 'user');
            return msg?.sendState ?? null;
        })()
    JS, 'failed');

    $result = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            return {
                isStreaming: data.isStreaming,
                userCount: data.messages.filter((m) => m.role === 'user').length,
                domResendButtons: document.querySelectorAll('[data-user-bubble][data-send-state="failed"] [data-resend-button]').length,
            };
        })();
    JS);

    expect($result['isStreaming'])->toBeFalse();
    expect($result['userCount'])->toBe(1);
    expect($result['domResendButtons'])->toBe(1);
});

it('disables Regenerate/Edit and hides Retry while rate-limited, so the affordances are not dead clicks', function (): void {
    Queue::fake();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'test');

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            window.Echo = null;
            data.conversationId = {$conversationIdJson};

            data.messages = [
                data.ensureClientKey({ role: 'user', content: 'editable message', sendState: 'sent', editing: false, editText: '', page_context: null }),
                data.ensureClientKey({ role: 'assistant', content: 'a reply', pending_actions: [], paywall: null, sessionExpired: false, rendered: true, prerendered: true }),
                data.ensureClientKey({ role: 'user', content: 'second attempt', sendState: 'failed', editing: false, editText: '', page_context: null }),
                data.ensureClientKey({ role: 'assistant', content: '', streamError: 'The assistant took too long to respond.', retryable: true, pending_actions: [], paywall: null, sessionExpired: false, rendered: true, prerendered: true }),
            ];
            return true;
        })();
    JS);

    $page->assertVisible('[data-retry-button]');

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.rateLimit = { secondsLeft: 30, timerId: null, userMsg: data.messages[2] };
            return true;
        })();
    JS);

    $result = $page->script(<<<'JS'
        (() => {
            const editButton = document.querySelector('[data-edit-button]');
            const regenerateButton = document.querySelector('[data-regenerate-button]');
            const retryButton = document.querySelector('[data-retry-button]');

            return {
                editDisabled: editButton?.disabled ?? null,
                editTitle: editButton?.getAttribute('title') ?? null,
                regenerateDisabled: regenerateButton?.disabled ?? null,
                regenerateTitle: regenerateButton?.getAttribute('title') ?? null,
                retryShown: retryButton?.checkVisibility() ?? false,
            };
        })();
    JS);

    expect($result['editDisabled'])->toBeTrue();
    expect($result['editTitle'])->toContain('sending too fast');
    expect($result['regenerateDisabled'])->toBeTrue();
    expect($result['regenerateTitle'])->toContain('sending too fast');
    expect($result['retryShown'])->toBeFalse();
});

it('draws Retry, Retry on Auto and Load earlier at least 32px tall', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'test');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();
    $conversationIdJson = json_encode($conversationId);

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            window.Echo = null;
            data.conversationId = {$conversationIdJson};
            data.hasMoreMessages = true;
            data.messages = [
                data.ensureClientKey({ role: 'user', content: 'second attempt', sendState: 'failed', editing: false, editText: '', page_context: null }),
                data.ensureClientKey({ role: 'assistant', content: '', streamError: 'The assistant took too long to respond.', retryable: true, retryOnAuto: true, pending_actions: [], paywall: null, sessionExpired: false, rendered: true, prerendered: true }),
            ];
            return true;
        })();
    JS);

    $page->assertVisible('[data-retry-button]')->assertVisible('[data-retry-on-auto-button]');

    expect($page->script(<<<'JS'
        (() => {
            const height = (element) => element ? Math.round(element.getBoundingClientRect().height) : 0;
            const loadEarlier = [...document.querySelectorAll('button')].find((button) => button.textContent.includes('Load earlier messages'));

            return [height(document.querySelector('[data-retry-button]')), height(document.querySelector('[data-retry-on-auto-button]')), height(loadEarlier)];
        })()
        JS))->each->toBeGreaterThanOrEqual(32);
});
