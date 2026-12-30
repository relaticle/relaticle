<?php

declare(strict_types=1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\Chat\Livewire\Chat\ChatInterface;
use Relaticle\Chat\Support\MarkdownRenderer;
use Relaticle\Chat\Support\RecordReferenceResolver;
use Tests\Helpers\ChatBrowser;
use Tests\Helpers\ChatDocument;

mutates(ChatInterface::class);

/**
 * Message grouping + day separators: consecutive same-role messages under a
 * 3-minute gap (and no pending actions on the earlier one) render tightly
 * grouped (`data-grouped` on the later bubble); a calendar-day change between
 * two adjacent messages renders exactly one `data-day-separator` marker.
 */
function transcriptShapeInsertMessage(string $conversationId, User $user, string $content, CarbonImmutable $at): void
{
    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'user',
        'content' => $content,
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => $at,
        'updated_at' => $at,
    ]);
}

it('groups messages under a 3-minute gap and renders exactly one day separator across a day change', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'transcript shape', $conversationId);

    $baseline = Date::parse('2026-08-19 10:00:00', 'UTC');

    // Chronological order: a message from yesterday, then three today, the
    // first pair one minute apart (must group), the third four minutes after
    // the second (must not group).
    transcriptShapeInsertMessage($conversationId, $user, 'Yesterday message', $baseline->copy()->subDay());
    transcriptShapeInsertMessage($conversationId, $user, 'First today message', $baseline->copy());
    transcriptShapeInsertMessage($conversationId, $user, 'Second today message', $baseline->copy()->addMinute());
    transcriptShapeInsertMessage($conversationId, $user, 'Third today message', $baseline->copy()->addMinutes(5));

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('Third today message');

    $page->assertCount('[data-user-bubble]', 4);

    $shape = $page->script(<<<'JS'
        (() => {
            const bubbles = Array.from(document.querySelectorAll('[data-user-bubble]'));
            return {
                daySeparatorCount: document.querySelectorAll('[data-day-separator]').length,
                groupedCount: document.querySelectorAll('[data-user-bubble][data-grouped]').length,
                bubbles: bubbles.map((el) => ({
                    text: el.textContent.trim(),
                    grouped: el.hasAttribute('data-grouped'),
                })),
            };
        })();
    JS);

    expect($shape['daySeparatorCount'])->toBe(1);
    expect($shape['groupedCount'])->toBe(1);

    $byText = collect($shape['bubbles'])->keyBy(fn (array $b): string => $b['text']);

    expect($byText->get('Yesterday message')['grouped'] ?? null)->toBeFalse();
    expect($byText->get('First today message')['grouped'] ?? null)->toBeFalse();
    expect($byText->get('Second today message')['grouped'] ?? null)->toBeTrue();
    expect($byText->get('Third today message')['grouped'] ?? null)->toBeFalse();
});

function transcriptShapeTopBubbleText(AwaitableWebpage $page): ?string
{
    return $page->script(<<<'JS'
        (() => {
            const bubbles = document.querySelectorAll('[data-user-bubble]');
            return bubbles.length > 0 ? bubbles[0].textContent.trim() : null;
        })();
    JS);
}

function transcriptShapeScrollToTop(AwaitableWebpage $page): void
{
    $page->script(<<<'JS'
        (() => {
            const container = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            if (container) container.scrollTop = 0;
        })();
    JS);
}

/**
 * Whether the bubble containing $text is within the transcript container's
 * currently visible viewport (not merely present somewhere in the DOM).
 */
function transcriptShapeBubbleInViewport(AwaitableWebpage $page, string $text): bool
{
    $textJson = json_encode($text);

    return (bool) $page->script(<<<JS
        (() => {
            const container = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            if (!container) return false;
            const bubbles = Array.from(container.querySelectorAll('[data-user-bubble]'));
            const target = bubbles.find((el) => el.textContent.includes({$textJson}));
            if (!target) return false;
            const containerRect = container.getBoundingClientRect();
            const targetRect = target.getBoundingClientRect();
            return targetRect.bottom > containerRect.top && targetRect.top < containerRect.bottom;
        })();
    JS);
}

it('auto-loads earlier messages on scroll-to-top, without a click, preserving scroll position', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'transcript shape', $conversationId);

    $baseline = Date::parse('2026-08-19 08:00:00', 'UTC');
    ChatBrowser::seedSequencedMessages($conversationId, $user, 120, $baseline);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('Seeded message 0120');

    // Only the most recent 50 render initially, and the top-sentinel observer
    // must NOT have fired yet: on a normal-height viewport, 50 short bubbles
    // fill it well past the fold, so scrollToBottom(true) on mount leaves the
    // sentinel far off-screen above the scroll position.
    $page->assertCount('[data-user-bubble]', 50);

    $topBeforeScroll = transcriptShapeTopBubbleText($page);
    expect($topBeforeScroll)->toBe('Seeded message 0071');

    // No click anywhere: this is the entire point under test. Scrolling the
    // real container to 0 is a genuine layout change a native
    // IntersectionObserver reacts to, not a synthetic event a click handler
    // would need.
    transcriptShapeScrollToTop($page);

    $page->assertCount('[data-user-bubble]', 100);

    // The message that was at the top before the prepend must still be
    // visible after the scroll-height-delta restoration runs, not merely
    // present somewhere further down in the DOM.
    expect(transcriptShapeBubbleInViewport($page, 'Seeded message 0071'))->toBeTrue();

    $topAfterLoad = transcriptShapeTopBubbleText($page);
    expect($topAfterLoad)->toBe('Seeded message 0021');

    // No runaway loop: settling for half a second must not silently keep
    // pulling further pages just because the observer stayed attached.
    usleep(500_000);
    $page->assertCount('[data-user-bubble]', 100);

    // Recovery: the guard must re-arm after a successful load, not just once.
    // A second genuine scroll-to-top pulls the final 20 messages, and
    // hasMoreMessages must flip false (button disappears) once true history
    // end is reached.
    transcriptShapeScrollToTop($page);

    // Deliberately a usleep poll, NOT assertCount: the auto-retrying
    // assertion hammers the CDP bridge in a tight loop, and (verified
    // empirically, 4/4 runs) the in-process server then never finishes
    // serving THIS second back-to-back load-earlier request, the count
    // stays 100 for the whole 30s retry budget. The quiet usleep windows
    // leave the shared event loop free to serve the XHR; the same poll is
    // why this test passed before the assertCount migration.
    $count = 0;
    for ($i = 0; $i < 50; $i++) {
        $count = $page->script(<<<'JS'
            (() => document.querySelectorAll('[data-user-bubble]').length)();
        JS);
        if ($count === 120) {
            break;
        }
        usleep(100_000);
    }
    expect($count)->toBe(120);

    $buttonStillPresent = $page->script(<<<'JS'
        (() => Array.from(document.querySelectorAll('button')).some((b) => b.textContent.includes('Load earlier messages')))();
    JS);
    expect($buttonStillPresent)->toBeFalse();
});

it('guards against a duplicate load when triggered again while one is already in flight', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'transcript shape', $conversationId);

    $baseline = Date::parse('2026-08-19 08:00:00', 'UTC');
    ChatBrowser::seedSequencedMessages($conversationId, $user, 120, $baseline);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('Seeded message 0120');

    $page->assertCount('[data-user-bubble]', 50);

    $resolveInterface = ChatBrowser::resolveInterface();

    // Both calls happen synchronously within one script() execution, i.e.
    // strictly before either promise can settle (that requires a real
    // network round trip): the second call therefore exercises the guard
    // deterministically, not as a race that timing happens to win.
    $flagRightAfterDoubleCall = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.loadEarlier();
            data.loadEarlier();
            return data.loadingEarlier;
        })();
    JS);
    expect($flagRightAfterDoubleCall)->toBeTrue();

    $page->assertCount('[data-user-bubble]', 100);

    $flagAfterSettle = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            return data.loadingEarlier;
        })();
    JS);
    expect($flagAfterSettle)->toBeFalse();

    // The discriminator: an unguarded second call would either duplicate the
    // fetched page (well over 100) or, if Livewire happened to sequence the
    // two calls server-side, silently consume a second real page (also over
    // 100). Only the guarded path lands exactly on 100.
    usleep(500_000);
    $finalCount = $page->script(<<<'JS'
        (() => document.querySelectorAll('[data-user-bubble]').length)();
    JS);
    expect($finalCount)->toBe(100);
});

it('clears the in-flight guard on a failed request, so history loading is not permanently disabled', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'transcript shape', $conversationId);

    $baseline = Date::parse('2026-08-19 08:00:00', 'UTC');
    ChatBrowser::seedSequencedMessages($conversationId, $user, 120, $baseline);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('Seeded message 0120');

    $page->assertCount('[data-user-bubble]', 50);

    $resolveInterface = ChatBrowser::resolveInterface();

    // Livewire's $wire is a Proxy whose get/set traps resolve method names
    // straight through to the live component on every access (confirmed by
    // reading vendor/livewire/livewire/dist/livewire.js: generateWireObject's
    // set() only ever writes into the reactive `state` bag, never `target`,
    // and get() falls through to getFallback() for anything not in that bag).
    // Assigning over `data.$wire.loadEarlierMessages` is a silent no-op,
    // it would still call the real method. Breaking window.fetch (which
    // Livewire's own request pipeline calls directly, see sendRequest() in
    // the same file) is what actually makes the underlying request reject,
    // so loadEarlier()'s .catch() is exercised against a real promise
    // rejection, not a stub that never engages.
    $afterFailure = $page->script(<<<JS
        (() => {
            {$resolveInterface}
            window.__originalFetch = window.fetch;
            window.fetch = () => Promise.reject(new Error('simulated network failure'));
            data.loadEarlier();
            return data.loadingEarlier;
        })();
    JS);
    expect($afterFailure)->toBeTrue();

    $settledAfterFailure = null;
    for ($i = 0; $i < 30; $i++) {
        $settledAfterFailure = $page->script(<<<JS
            (() => {
                {$resolveInterface}
                return data.loadingEarlier;
            })();
        JS);
        if ($settledAfterFailure === false) {
            break;
        }
        usleep(100_000);
    }
    expect($settledAfterFailure)->toBeFalse();

    // Still exactly 50: the failed attempt must not have prepended anything.
    $page->assertCount('[data-user-bubble]', 50);

    // Re-arm proof: restore the real transport, then a genuine scroll-to-top
    // still successfully loads the next real page. If the guard had wedged
    // true, this would time out at 50 forever.
    $page->script('(() => { window.fetch = window.__originalFetch; return true; })();');
    transcriptShapeScrollToTop($page);
    $page->assertCount('[data-user-bubble]', 100);
});

it('auto-loads on mount when a short first page leaves the sentinel visible without any scroll', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'transcript shape', $conversationId);

    $baseline = Date::parse('2026-08-19 08:00:00', 'UTC');
    // One more than PAGE_SIZE (50): the initial fetch returns the newest 50
    // and reports hasMoreMessages = true, leaving exactly one message behind.
    ChatBrowser::seedSequencedMessages($conversationId, $user, 51, $baseline);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->resize(1400, 9000)
        ->navigate("/app/{$workspace->slug}/chats/{$conversationId}")
        ->assertSourceHas('Seeded message 0051');

    // No scroll action anywhere in this test: on a viewport this tall, 50
    // short single-line bubbles do not fill the container, so the sentinel is
    // visible the instant the observer attaches and must fire without the
    // user ever moving the scrollbar.
    $page->assertCount('[data-user-bubble]', 51);
    expect(transcriptShapeTopBubbleText($page))->toBe('Seeded message 0001');
});

/** Polls the transcript for the expected number of painted record chips. */
/**
 * A `/r/{type}/{id}` citation inside an assistant reply paints as a chip on
 * BOTH render pipelines, and the two agree.
 *
 * `rendered && !prerendered` is the client pipeline: a reply that just finished
 * streaming, put through `window.renderMarkdown` (marked + DOMPurify + the
 * post-sanitize chip sweep). `rendered && prerendered` is the server pipeline:
 * the same reply rehydrated on reload, already HTML from `MarkdownRenderer`.
 * Both bubbles are mounted in one transcript here and their chip markup is
 * compared against the server's own output character for character, so the two
 * implementations cannot drift apart unnoticed.
 */
it('paints a cited record as the same chip on the streamed and the reloaded pipeline', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $markdown = 'Closed [Acme Corporation](/r/company/01ABCDEF) this morning.';
    $serverHtml = (new MarkdownRenderer)->render($markdown);

    expect(preg_match('#<a class="chat-chip".+?</a>#s', $serverHtml, $chipMatch))->toBe(1);
    $expectedChip = $chipMatch[0];

    $markdownJson = json_encode($markdown, JSON_THROW_ON_ERROR);
    $serverHtmlJson = json_encode($serverHtml, JSON_THROW_ON_ERROR);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            const base = { role: 'assistant', rendered: true, editing: false, editText: '' };

            data.messages.push({ ...base, content: {$markdownJson}, prerendered: false });
            data.messages.push({ ...base, content: {$serverHtmlJson}, prerendered: true });

            return true;
        })();
    JS);

    $page->assertCount('.chat-chip[data-record-type]', 2);

    $chips = json_decode((string) $page->script(<<<'JS'
        (() => {
            const chips = Array.from(document.querySelectorAll('.chat-chip[data-record-type]'));

            return JSON.stringify({
                markup: chips.map((c) => c.outerHTML),
                labels: chips.map((c) => c.textContent.trim()),
                hrefs: chips.map((c) => c.getAttribute('href')),
                types: chips.map((c) => c.getAttribute('data-record-type')),
                navigating: chips.some((c) => c.hasAttribute('wire:navigate')),
            });
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    expect($chips['markup'])->toBe([$expectedChip, $expectedChip])
        ->and($chips['labels'])->toBe(['Acme Corporation', 'Acme Corporation'])
        ->and($chips['hrefs'])->toBe(['/r/company/01ABCDEF', '/r/company/01ABCDEF'])
        ->and($chips['types'])->toBe(['company', 'company'])
        // `/r/` is a server redirect, so the chip must be a plain navigation.
        ->and($chips['navigating'])->toBeFalse();
});

it('renders line breaks, strikethrough, bare links, checklists and list numbers the same on the streamed and the reloaded pipeline', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $markdown = "Ship to:\nAnn Lee\n12 Main Street\n\n- [x] Confirm budget\n- [ ] Draft quote\n\n~~Old quote~~ replaced, see https://example.com/pricing\n\n1204.\n\n9. Call Hannah\n10. Send the quote";
    $markdownJson = json_encode($markdown, JSON_THROW_ON_ERROR);
    $serverHtmlJson = json_encode((new MarkdownRenderer)->render($markdown), JSON_THROW_ON_ERROR);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            const base = { role: 'assistant', rendered: true, editing: false, editText: '' };

            data.messages.push({ ...base, content: {$markdownJson}, prerendered: false });
            data.messages.push({ ...base, content: {$serverHtmlJson}, prerendered: true });

            return true;
        })();
    JS);

    $page->assertCount('[data-assistant-bubble] .chat-md-task', 4);

    $bubbles = json_decode((string) $page->script(<<<'JS'
        (() => {
            const bubbles = Array.from(document.querySelectorAll('[data-assistant-bubble]')).slice(-2);

            const textOf = (bubble) => {
                const copy = bubble.cloneNode(true);
                copy.querySelectorAll('br').forEach((node) => node.replaceWith(' '));

                return copy.textContent.replace(/\s+/g, ' ').trim();
            };

            return JSON.stringify(bubbles.map((bubble) => ({
                text: textOf(bubble),
                breaks: bubble.querySelectorAll('br').length,
                struck: Array.from(bubble.querySelectorAll('del')).map((node) => node.textContent),
                links: Array.from(bubble.querySelectorAll('a')).map((node) => node.getAttribute('href')),
                tasks: Array.from(bubble.querySelectorAll('.chat-md-task')).map((node) => node.getAttribute('aria-checked')),
                taskItems: Array.from(bubble.querySelectorAll('li')).map((node) => node.innerHTML.trim()),
                inputs: bubble.querySelectorAll('input').length,
                firstNumbers: Array.from(bubble.querySelectorAll('ol')).map((node) => node.start),
            })));
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    expect($bubbles[0])->toBe($bubbles[1])
        ->and($bubbles[0]['breaks'])->toBe(2)
        ->and($bubbles[0]['struck'])->toBe(['Old quote'])
        ->and($bubbles[0]['links'])->toBe(['https://example.com/pricing'])
        ->and($bubbles[0]['tasks'])->toBe(['true', 'false'])
        ->and($bubbles[0]['inputs'])->toBe(0)
        ->and($bubbles[0]['firstNumbers'])->toBe([9])
        ->and($bubbles[0]['text'])->toContain('1204.')
        ->and($bubbles[0]['text'])->not->toContain('[x]');
});

it('styles inline code and tables in a reply with the chat prose classes', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $markdownJson = json_encode("Run `php artisan migrate` first.\n\n| Stage | Count |\n| - | - |\n| Lead | 4 |\n\n```\nphp artisan migrate --force\n```", JSON_THROW_ON_ERROR);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            data.messages.push({ role: 'assistant', rendered: true, editing: false, editText: '', content: {$markdownJson}, prerendered: false });

            return true;
        })();
    JS);

    $page->assertCount('[data-assistant-bubble] td', 2);

    $styles = json_decode((string) $page->script(<<<'JS'
        (() => {
            const bubble = Array.from(document.querySelectorAll('[data-assistant-bubble]')).pop();
            const code = bubble.querySelector('p code');
            const blockCode = bubble.querySelector('pre code');
            const prose = code.closest('.prose');
            const textBox = (element) => {
                const range = document.createRange();
                range.selectNodeContents(element);

                return range.getBoundingClientRect();
            };
            const firstCell = bubble.querySelector('td');
            const secondCell = bubble.querySelector('td:nth-child(2)');
            const styles = {
                codeBefore: getComputedStyle(code, '::before').content,
                codeBackground: getComputedStyle(code).backgroundColor,
                firstChildMarginTop: getComputedStyle(prose.firstElementChild).marginTop,
                firstCellOnTextEdge: Math.round(textBox(firstCell).left) === Math.round(code.closest('p').getBoundingClientRect().left),
                secondCellClearsFirst: textBox(secondCell).left > firstCell.getBoundingClientRect().right,
                blockCodeBackground: getComputedStyle(blockCode).backgroundColor,
            };

            document.documentElement.classList.add('dark');
            styles.darkBlockBackground = getComputedStyle(blockCode.closest('pre')).backgroundColor;
            styles.darkPageBackground = getComputedStyle(document.body).backgroundColor;

            return JSON.stringify(styles);
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    expect($styles['codeBefore'])->toBe('none')
        ->and($styles['codeBackground'])->not->toBe('rgba(0, 0, 0, 0)')
        ->and($styles['firstChildMarginTop'])->toBe('0px')
        ->and($styles['firstCellOnTextEdge'])->toBeTrue()
        ->and($styles['secondCellClearsFirst'])->toBeTrue()
        ->and($styles['blockCodeBackground'])->toBe('rgba(0, 0, 0, 0)')
        ->and($styles['darkBlockBackground'])->not->toBe($styles['darkPageBackground']);
});

/**
 * `msg.content` is markdown for a reply rendered in this session and server
 * HTML for one rehydrated on reload, so copying it verbatim pasted raw tags
 * for every message the reader had not personally watched arrive. Both shapes
 * now serialize to the SAME plain text, with the root-relative `/r/` citation
 * absolutized so the link is pasteable anywhere.
 */
it('copies both message shapes as the same plain text with absolute record urls', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $markdown = 'Closed [Acme Corporation](/r/company/01ABCDEF) this morning.';
    $markdownJson = json_encode($markdown, JSON_THROW_ON_ERROR);
    $serverHtmlJson = json_encode((new MarkdownRenderer)->render($markdown), JSON_THROW_ON_ERROR);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $result = json_decode((string) $page->script(<<<JS
        (async () => {
            {$resolveInterface}

            const copied = [];
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: { writeText: (text) => { copied.push(text); return Promise.resolve(); } },
            });

            const base = { role: 'assistant', rendered: true, editing: false, editText: '' };
            const streamed = { ...base, content: {$markdownJson}, prerendered: false };
            const reloaded = { ...base, content: {$serverHtmlJson}, prerendered: true };

            data.messages.push(streamed, reloaded);

            await data.copyMessage(streamed);
            await data.copyMessage(reloaded);

            return JSON.stringify({ origin: window.location.origin, copied });
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    $origin = $result['origin'];
    $expected = "Closed [Acme Corporation]({$origin}/r/company/01ABCDEF) this morning.";

    expect($result['copied'])->toBe([$expected, $expected]);
});

it('gives each code block its own copy button and opens outside links in a new tab, from both pipelines', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $markdown = "Open the [plugin page](https://plugins.example.test/relaticle) or [your tasks](/app/{$workspace->slug}/tasks).\n\n```\nhttps://mcp.example.test\n```\n\n```\nMove my current clients into the workspace, with every open opportunity.\n```";
    $markdownJson = json_encode($markdown, JSON_THROW_ON_ERROR);
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'code blocks', $conversationId);
    transcriptShapeInsertMessage($conversationId, $user, $markdown, now()->toImmutable());
    DB::table('agent_conversation_messages')->where('conversation_id', $conversationId)->update(['role' => 'assistant']);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('plugin page');

    $resolveInterface = ChatBrowser::resolveInterface();

    $result = json_decode((string) $page->script(<<<JS
        (async () => {
            {$resolveInterface}

            const copied = [];
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: { writeText: (text) => { copied.push(text); return Promise.resolve(); } },
            });

            data.messages.push({ role: 'assistant', rendered: true, editing: false, editText: '', content: {$markdownJson}, prerendered: false });

            await data.\$nextTick();
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));

            const bubbles = Array.from(document.querySelectorAll('[data-assistant-bubble]')).slice(-2);
            const buttons = bubbles.flatMap((bubble) => Array.from(bubble.querySelectorAll('pre [data-code-copy]')));
            const idleLabels = buttons.map((button) => button.getAttribute('aria-label'));

            for (const button of buttons) {
                button.click();
                await new Promise((resolve) => setTimeout(resolve, 50));
            }

            return JSON.stringify({
                copied,
                idleLabels,
                copiedLabels: buttons.map((button) => button.getAttribute('aria-label')),
                iconWidths: buttons.map((button) => Math.round(button.querySelector('svg')?.getBoundingClientRect().width ?? 0)),
                overflowing: bubbles.flatMap((bubble) => Array.from(bubble.querySelectorAll('pre'))).filter((pre) => pre.scrollWidth > pre.clientWidth).length,
                links: bubbles.flatMap((bubble) => Array.from(bubble.querySelectorAll('a')).map((link) => [link.textContent, link.target, link.rel])),
            });
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    $url = 'https://mcp.example.test';
    $prompt = 'Move my current clients into the workspace, with every open opportunity.';
    $links = [['plugin page', '_blank', 'noopener noreferrer'], ['your tasks', '', '']];

    expect($result['copied'])->toBe([$url, $prompt, $url, $prompt])
        ->and($result['idleLabels'])->toBe(array_fill(0, 4, 'Copy code'))
        ->and($result['copiedLabels'])->toBe(array_fill(0, 4, 'Copied'))
        ->and($result['iconWidths'])->toBe([14, 14, 14, 14])
        ->and($result['overflowing'])->toBe(0)
        ->and($result['links'])->toBe([...$links, ...$links]);
});

/**
 * The structure guard for the copy serializer. Copy runs off the SAME html the
 * transcript paints (see messageCopyText), so a reply has to come back out as
 * text that still carries its headings, list markers, code fence, quote and
 * table - and has to come back out IDENTICAL from both pipelines, or a reply
 * would copy one way while the reader watched it stream and another way after
 * a reload.
 */
it('copies every markdown structure back as text, identically from both pipelines', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $markdown = <<<'MD'
        ### Next steps

        1. Review the **Q3** numbers
           - `revenue` first
        2. Send the deck

        > Blocked until legal signs off.

        | Stage | Count |
        | --- | --- |
        | Won | 3 |

        ```php
        echo 'hi';
        ```

        - [x] Confirm budget
        - [ ] Draft quote

        Ship to:
        Ann Lee, ~~old~~ new address
        MD;

    $markdownJson = json_encode($markdown, JSON_THROW_ON_ERROR);
    $serverHtmlJson = json_encode((new MarkdownRenderer)->render($markdown), JSON_THROW_ON_ERROR);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $copied = json_decode((string) $page->script(<<<JS
        (() => {
            {$resolveInterface}

            const base = { role: 'assistant', rendered: true, editing: false, editText: '' };

            return JSON.stringify([
                data.messageCopyText({ ...base, content: {$markdownJson}, prerendered: false }),
                data.messageCopyText({ ...base, content: {$serverHtmlJson}, prerendered: true }),
            ]);
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    $expected = implode("\n", [
        '### Next steps',
        '',
        '1. Review the **Q3** numbers',
        '   - `revenue` first',
        '2. Send the deck',
        '',
        '> Blocked until legal signs off.',
        '',
        '| Stage | Count |',
        '| --- | --- |',
        '| Won | 3 |',
        '',
        '```php',
        "echo 'hi';",
        '```',
        '',
        '- [x] Confirm budget',
        '- [ ] Draft quote',
        '',
        'Ship to:',
        'Ann Lee, ~~old~~ new address',
    ]);

    expect($copied)->toBe([$expected, $expected]);
});

/** The chip anchor inside a rendered reply, or null when nothing was chipped. */
function transcriptShapeExtractChip(string $html): ?string
{
    return preg_match('#<a class="chat-chip".+?</a>#s', $html, $matches) === 1
        ? $matches[0]
        : null;
}

/**
 * The drift guard for the CLIENT half of the contract. The PHP suite can only
 * reach `RecordChipRenderer::ICONS`; nothing but this case can see
 * `RECORD_CHIP_ICONS` in chat.js, so without it a sixth citable type could be
 * added server-side and the suite would stay green while streamed replies
 * showed a plain link and reloads showed a chip.
 *
 * Every type in `RecordReferenceResolver::CHIP_TYPES` must round-trip to
 * markup identical to the server's, and the negatives must chip on NEITHER
 * side: `custom_attribute` is a real reference type with no per-record route, and
 * `__proto__`/`constructor` both satisfy the client's `[a-z_]+` type grammar
 * and resolve through `Object.prototype` on a plain object literal.
 *
 * The label carries a soft line break so the same case also pins the two
 * spellings of a break (`<br />` plus a newline server-side, `<br>` from
 * marked) to one flattened label on both sides.
 */
it('emits chip markup identical to the server for every citable type, and chips nothing else', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $renderer = new MarkdownRenderer;
    $neverChipped = ['custom_attribute', '__proto__', 'constructor'];
    $cases = [];
    $expected = [];

    foreach ([...RecordReferenceResolver::CHIP_TYPES, ...$neverChipped] as $type) {
        $markdown = "See [Acme\nCorporation](/r/{$type}/01ABCDEF) now.";

        // A list of pairs, never an object keyed by type: `{"__proto__": ...}`
        // as a JS object literal sets the prototype instead of an own property,
        // which would quietly neuter the case that matters most here.
        $cases[] = [$type, $markdown];
        $expected[] = [$type, transcriptShapeExtractChip($renderer->render($markdown))];
    }

    $casesJson = json_encode($cases, JSON_THROW_ON_ERROR);

    $page = ChatBrowser::logIn($user, $workspace->slug)
        ->assertSourceHas('placeholder="Ask anything..."');

    $actual = json_decode((string) $page->script(<<<JS
        (() => {
            const cases = {$casesJson};

            return JSON.stringify(cases.map(([type, markdown]) => {
                const chip = window.renderMarkdown(markdown).match(/<a class="chat-chip"[\\s\\S]+?<\\/a>/);

                return [type, chip ? chip[0] : null];
            }));
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    expect($actual)->toBe($expected);

    // Guards the guard: agreeing on "no chip everywhere" would satisfy the
    // comparison above, so pin which side of the line each type falls on.
    $serverChipByType = array_column($expected, 1, 0);

    foreach (RecordReferenceResolver::CHIP_TYPES as $type) {
        expect($serverChipByType[$type])->toContain('class="chat-chip"')
            ->toContain('<span class="chat-chip-label">Acme Corporation</span>');
    }

    foreach ($neverChipped as $type) {
        expect($serverChipByType[$type])->toBeNull();
    }
});

/**
 * Both sticky pills (the date marker at the top of the transcript and the
 * jump-to-latest button at the bottom) live inside a zero-height sticky row so
 * toggling them never shifts scroll content. A flex child of a zero-height row
 * stretches to that height unless the row aligns it, which collapsed both
 * capsules to roughly half their intended height and pushed the label out
 * through the border. Assert the rendered height, not the classes.
 */
it('renders the sticky transcript pills at their natural height inside the zero-height sticky row', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'sticky pills', $conversationId);

    // Two calendar days so the transcript carries a day separator for the
    // sticky date pill to mirror; ids stay lexicographically ordered across
    // both batches ('dayA-…' sorts before 'dayB-…').
    $baseline = Date::parse('2026-08-19 08:00:00', 'UTC');
    ChatBrowser::seedSequencedMessages($conversationId, $user, 20, $baseline->copy()->subDay(), 'dayA');
    ChatBrowser::seedSequencedMessages($conversationId, $user, 20, $baseline, 'dayB');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('Seeded message 0020');

    $resolveInterface = ChatBrowser::resolveInterface();

    // The real path that raises the jump button: the user has scrolled up, so
    // the transcript is no longer pinned to the bottom. Scrolling past the day
    // separator is what puts a label in the date pill.
    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            const container = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            const separator = container.querySelector('[data-day-separator]');
            container.scrollTop = separator.offsetTop + separator.offsetHeight + 40;
            container.dispatchEvent(new Event('scroll'));
            data.updateStickyDateLabel();

            return true;
        })();
    JS);

    $heights = $page->script(<<<'JS'
        (async () => {
            // The jump button fades in, so let the enter transition land before
            // measuring; mid-transition it is not laid out yet.
            await new Promise((r) => setTimeout(r, 300));

            const container = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            const jump = Array.from(container.querySelectorAll('button'))
                .find((el) => el.getAttribute('title') === 'Scroll to latest messages');
            const date = Array.from(container.querySelectorAll('.sticky > span'))
                .find((el) => el.textContent.trim().length > 0);

            return {
                jump: jump ? jump.getBoundingClientRect().height : null,
                date: date ? date.getBoundingClientRect().height : null,
            };
        })();
    JS);

    // 32px (h-8 jump circle) and 28px (h-7 date pill) are the built heights;
    // anything at or under ~20 means the zero-height row squashed them again.
    expect($heights['jump'])->toBeGreaterThanOrEqual(26.0);
    expect($heights['date'])->toBeGreaterThanOrEqual(26.0);
});

/**
 * The scroll-to-bottom button is tied to where the user is, not to whether the
 * assistant happened to say something: it is hidden while they sit at the
 * bottom (nowhere to go) and on screen the whole time they are scrolled up,
 * with no new message needed to summon it.
 */
it('shows the scroll-to-bottom button whenever the transcript is scrolled up, with no new messages', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'scroll affordance', $conversationId);

    ChatBrowser::seedSequencedMessages(
        $conversationId,
        $user,
        40,
        Date::parse('2026-08-19 08:00:00', 'UTC'),
    );

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('Seeded message 0040');

    // The button fades both ways and the click scrolls smoothly, so measure
    // after both the animation and the leave transition have had time to
    // finish; reading it mid-flight sees a still-laid-out element.
    $probe = <<<'JS'
        (async () => {
            await new Promise((r) => setTimeout(r, 900));

            const container = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            const button = Array.from(container.querySelectorAll('button'))
                .find((el) => el.getAttribute('title') === 'Scroll to latest messages');

            return {
                present: !! button,
                visible: !! button && button.getBoundingClientRect().height > 0,
                distanceFromBottom: container.scrollHeight - container.scrollTop - container.clientHeight,
            };
        })();
    JS;

    // Landing on the conversation puts the user at the newest message.
    $atBottom = $page->script($probe);

    expect($atBottom['present'])->toBeTrue()
        ->and($atBottom['visible'])->toBeFalse();

    // Scroll up and stop. Nothing else happens: no stream, no new message.
    $page->script(<<<'JS'
        (() => {
            const container = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            container.scrollTop = 0;
            container.dispatchEvent(new Event('scroll'));

            return true;
        })();
    JS);

    $scrolledUp = $page->script($probe);

    expect($scrolledUp['visible'])->toBeTrue();

    // Clicking it returns the user to the newest message and stands down.
    $page->script(<<<'JS'
        (() => {
            const container = document.querySelector('[data-chat-context="conversation"] [role="log"]');
            Array.from(container.querySelectorAll('button'))
                .find((el) => el.getAttribute('title') === 'Scroll to latest messages')
                .click();

            return true;
        })();
    JS);

    $backAtBottom = $page->script($probe);

    expect($backAtBottom['visible'])->toBeFalse()
        ->and($backAtBottom['distanceFromBottom'])->toBeLessThan(2);
});

it('keeps every message the same height while a reply streams and after it ends', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'layout stability');

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $result = json_decode((string) $page->script(<<<JS
        (async () => {
            {$resolveInterface}

            const measure = () => ({
                users: [...document.querySelectorAll('[data-user-bubble]')].map((el) => el.getBoundingClientRect().height),
                assistants: [...document.querySelectorAll('[data-assistant-bubble]')].map((el) => el.getBoundingClientRect().height),
                actionsVisible: [...document.querySelectorAll('[data-copy-button]')].map((el) => getComputedStyle(el).visibility === 'visible'),
            });

            const assistant = (content, rendered) => ({ role: 'assistant', content, rendered, prerendered: false, pending_actions: [], display_blocks: [] });

            data.messages = [
                { role: 'user', content: 'How many companies do I have?', editing: false, editText: '' },
                assistant('You have four companies.', true),
                { role: 'user', content: 'Name them.', editing: false, editText: '' },
                assistant('Airbnb, Apple, Figma and Notion.', false),
            ];
            data.isStreaming = true;
            await Alpine.nextTick();
            const streaming = measure();

            data.messages[3].rendered = true;
            data.isStreaming = false;
            await Alpine.nextTick();
            const settled = measure();

            return JSON.stringify({ streaming, settled });
        })();
    JS), true, 512, JSON_THROW_ON_ERROR);

    expect($result['streaming']['users'])->toBe($result['settled']['users'])
        ->and($result['streaming']['assistants'])->toBe($result['settled']['assistants'])
        ->and($result['streaming']['actionsVisible'])->toBe([false, true, false, false])
        ->and($result['settled']['actionsVisible'])->toBe([true, true, true, true]);
});

/**
 * Editing a message opens an input the user can type into immediately, sized to
 * what it holds: the caret lands in the box without a second click, and the
 * frame grows with the text instead of sitting at one fixed width.
 */
it('shows the message actions without hover on a touch screen and keeps them hidden on a desktop', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = ChatBrowser::seedConversation($user, $workspace->getKey(), 'touch actions');
    $askedAt = Date::parse('2026-08-19 10:00:00', 'UTC');

    transcriptShapeInsertMessage($conversationId, $user, 'How many companies do I have?', $askedAt);
    transcriptShapeInsertMessage($conversationId, $user, 'You have twelve companies.', $askedAt->addMinute());
    DB::table('agent_conversation_messages')->where('content', 'You have twelve companies.')->update(['role' => 'assistant']);

    $path = "/app/{$workspace->slug}/chats/{$conversationId}";
    $rowOpacities = "Array.from(document.querySelectorAll('[data-copy-button]')).map((button) => getComputedStyle(button.parentElement).opacity)";

    $this->actingAs($user);

    $touch = $this->visit($path, ['viewport' => ['width' => 390, 'height' => 844], 'hasTouch' => true, 'isMobile' => true])
        ->assertSourceHas('You have twelve companies.');

    expect($touch->script($rowOpacities))->toBe(['1', '1']);

    $desktop = visitAs($user, $path)->assertSourceHas('You have twelve companies.');

    expect($desktop->script($rowOpacities))->toBe(['0', '0']);
});

it('focuses the message editor on open and grows its width with the text', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'edit affordance', $conversationId);

    $baseline = Date::parse('2026-08-19 09:00:00', 'UTC');
    transcriptShapeInsertMessage($conversationId, $user, 'short', $baseline);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('short');

    // The real affordance, not startEdit() directly: the click destroys the
    // hover action row it came from, and that teardown is what used to blow
    // the focus back out to the body.
    $page->script(<<<'JS'
        (() => {
            document.querySelector('[data-edit-button]').click();

            return true;
        })();
    JS);

    $opened = $page->script(<<<'JS'
        (() => {
            const editor = document.querySelector('textarea[aria-label="Edit message"]');

            return {
                focused: document.activeElement === editor,
                caretAtEnd: editor.selectionStart === editor.value.length,
                width: editor.parentElement.getBoundingClientRect().width,
            };
        })();
    JS);

    expect($opened['focused'])->toBeTrue();
    expect($opened['caretAtEnd'])->toBeTrue();

    $page->script(<<<'JS'
        (() => {
            const editor = document.querySelector('textarea[aria-label="Edit message"]');
            editor.value = 'a considerably longer message than the one this bubble started out holding';
            editor.dispatchEvent(new Event('input', { bubbles: true }));

            return true;
        })();
    JS);

    $grown = $page->script(<<<'JS'
        (() => {
            const editor = document.querySelector('textarea[aria-label="Edit message"]');

            return editor.parentElement.getBoundingClientRect().width;
        })();
    JS);

    expect($grown)->toBeGreaterThan($opened['width']);
});

it('keeps a turn sent after paging back when the stream-end reconcile and title sync run', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'transcript shape', $conversationId);

    ChatBrowser::seedSequencedMessages($conversationId, $user, 120, Date::parse('2026-08-19 08:00:00', 'UTC'));

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('Seeded message 0120');

    $page->assertCount('[data-user-bubble]', 50);

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}
            data.loadEarlier();
            return true;
        })();
    JS);

    $page->assertCount('[data-user-bubble]', 100);

    $survived = $page->script(<<<JS
        (async () => {
            {$resolveInterface}
            data.mintAssistantStub({ content: 'SENT_AFTER_PAGING' });
            await data.\$wire.latestAssistantMessage('{$conversationId}');
            await data.\$wire.conversationTitle('{$conversationId}');
            await new Promise((resolve) => setTimeout(resolve, 300));

            const liveHosts = Array.from(document.querySelectorAll('[x-data^="chatInterface"]'));
            const liveHost = liveHosts.find((el) => el.offsetParent !== null) ?? liveHosts[0];

            return Alpine.\$data(liveHost).messages.some((message) => message.content === 'SENT_AFTER_PAGING');
        })();
    JS);

    expect($survived)->toBeTrue();
});
