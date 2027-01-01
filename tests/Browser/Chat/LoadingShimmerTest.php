<?php

declare(strict_types=1);

use App\Models\User;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Enums\EmailReach;
use Relaticle\Chat\Enums\WebAccess;
use Tests\Helpers\ChatBrowser;

mutates(CrmAssistant::class);

const SHIMMER_LABELS = "[...document.querySelectorAll('[data-chat-loading-indicator]')].map((shimmer) => shimmer.textContent.trim())";

beforeEach(function (): void {
    $user = User::factory()->withWorkspace()->create();
    $conversationId = ChatBrowser::seedConversation($user, $user->currentWorkspace->getKey(), 'shimmer');

    $this->openChat = fn (): AwaitableWebpage => $this->page = ChatBrowser::logIn($user, $user->currentWorkspace->slug, $conversationId);
    $this->run = function (string $body): mixed {
        $resolveInterface = ChatBrowser::resolveInterface();

        return $this->page->script("(() => { {$resolveInterface} {$body} })()");
    };
});

it('shows a single shimmer that names the running tool, and removes it once content arrives', function (): void {
    $page = ($this->openChat)();

    ($this->run)("data.handleStreamStart({ invocation_id: 'turn' });");
    $page->assertScript(SHIMMER_LABELS, ['Thinking…']);

    ($this->run)("data.handleToolCall({ invocation_id: 'turn', tool_name: 'ListCompaniesTool' });");
    $page->assertScript(SHIMMER_LABELS, ['Searching companies…']);

    ($this->run)("data.handleTextDelta({ invocation_id: 'turn', delta: 'You have four companies.' });");
    $page->assertSee('You have four companies.')
        ->assertScript(SHIMMER_LABELS, [])
        ->assertNoJavaScriptErrors();
});

it('renders the shimmer for a resumed turn whose last row is the proposal reply', function (): void {
    $page = ($this->openChat)();

    drawReplies($page, [['content' => 'Review the proposal below.']]);

    ($this->run)("window.dispatchEvent(new CustomEvent('chat:resuming', { detail: { context: data.context } }));");

    $page->assertSee('Review the proposal below.')
        ->assertScript(SHIMMER_LABELS, ['Thinking…'])
        ->assertNoJavaScriptErrors();
});

it('renders a human label for every tool the assistant can call', function (): void {
    $toolNames = array_values(array_unique(array_map(
        class_basename(...),
        [
            ...resolve(CrmAssistant::class)->withEmailReach(EmailReach::Ready)->withWebAccess(WebAccess::Ask)->tools(),
            ...resolve(CrmAssistant::class)->withWebAccess(WebAccess::Allowed)->tools(),
        ],
    )));

    $page = ($this->openChat)();

    ($this->run)('window.chat = data; window.chat.handleStreamStart({});');

    $labels = [];

    foreach (array_chunk($toolNames, 20) as $names) {
        $json = json_encode($names, JSON_THROW_ON_ERROR);

        $labels = [...$labels, ...$page->script(<<<JS
            (async () => {
                const labels = [];

                for (const name of {$json}) {
                    window.chat.handleToolCall({ tool_name: name });
                    await window.chat.\$nextTick();
                    labels.push(document.querySelector('[data-chat-loading-label]').textContent);
                }

                return labels;
            })()
        JS)];
    }

    $byName = array_combine($toolNames, $labels);

    foreach ($byName as $toolName => $label) {
        expect($label)->toEndWith('…', "{$toolName} has no label.")
            ->not->toContain('_')
            ->not->toStartWith('Running ', "{$toolName} has no label.")
            ->and(mb_strtolower((string) $label))->not->toContain(mb_strtolower($toolName));
    }

    expect($byName)->toMatchArray([
        'ListCompaniesTool' => 'Searching companies…',
        'SetCustomAttributeOptionsTool' => 'Preparing attribute option changes…',
        'SearchDocsTool' => 'Searching the documentation…',
        'RequestWebAccessTool' => 'Asking to search the web…',
        'WebSearch' => 'Searching the web…',
        'WebFetch' => 'Reading a web page…',
    ]);

    $page->assertNoJavaScriptErrors();
});

it('reads an unmapped tool name back as words instead of an identifier', function (): void {
    $page = ($this->openChat)();

    ($this->run)("data.handleStreamStart({}); data.handleToolCall({ tool_name: 'ForecastPipelineHealthTool' });");

    $page->assertScript(SHIMMER_LABELS, ['Running forecast pipeline health…'])
        ->assertNoJavaScriptErrors();
});
