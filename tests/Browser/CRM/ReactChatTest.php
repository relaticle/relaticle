<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\User;
use App\Web\Chats\Controllers\ChatPageController;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Responses\Data\ToolCall;
use Relaticle\Chat\Agents\ConversationTitler;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Support\TurnPresence;
use Tests\Helpers\ChatBrowser;

mutates(ChatPageController::class);
pest()->group('webkit');

const REACT_CHAT_EDITOR = '[data-chat-context="conversation"] [contenteditable="true"]';
const REACT_CHAT_PANEL_EDITOR = '[data-chat-side-panel] [contenteditable="true"]';

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set(['relaticle.features.react_pages' => [$this->workspace->getKey()], 'broadcasting.default' => 'log', 'filament.broadcasting.echo' => null]);
    $this->chats = "/app/{$this->workspace->slug}/chats";
    $this->chat = function (string $title, int $messages, string $prefix): string {
        $id = ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), $title);
        ChatBrowser::seedSequencedMessages($id, $this->user, $messages, now()->subDay(), $prefix);

        return $id;
    };
});

it('moves between chats without a new document, and finds an old message', function (): void {
    $renewal = ($this->chat)('Renewal plan', 1, 'renewal');
    $review = ($this->chat)('Pipeline review', 60, 'review');

    $page = visitAs($this->user, "{$this->chats}/{$renewal}", 1440, 900)->assertNoJavaScriptErrors()->assertSee('Seeded message 0001');
    $page->script('window.isSameDocument = true');

    $page->keys(REACT_CHAT_EDITOR, 'Control+o')
        ->type(byRole('combobox', 'Search conversations'), 'review')
        ->assertSeeIn(byRole('dialog', 'Switch conversation'), 'Pipeline review')
        ->assertDontSeeIn(byRole('dialog', 'Switch conversation'), 'Renewal plan')
        ->keys(byRole('combobox', 'Search conversations'), 'Enter')
        ->assertPathIs("{$this->chats}/{$review}")
        ->assertSee('Seeded message 0060')
        ->assertDontSee('Seeded message 0002')
        ->assertScript('document.title.startsWith("Pipeline review")', true)
        ->assertScript('window.isSameDocument', true)
        ->keys(REACT_CHAT_EDITOR, 'Control+f')
        ->type(byRole('combobox', 'Search this conversation'), 'message 0002')
        ->assertSeeIn(byRole('listbox', 'Matching messages'), 'Seeded message 0002')
        ->keys(byRole('combobox', 'Search this conversation'), 'Enter')
        ->assertMissing(byRole('dialog', 'Search this conversation'))
        ->assertSee('Seeded message 0002')
        ->keys(REACT_CHAT_EDITOR, 'Control+o')
        ->keys(byRole('combobox', 'Search conversations'), 'Escape')
        ->assertMissing(byRole('dialog', 'Switch conversation'))
        ->back()
        ->assertPathIs("{$this->chats}/{$renewal}")
        ->assertSee('Seeded message 0001')
        ->assertScript('window.isSameDocument', true);
});

it('names a new chat in its address and in the sidebar, and closes the side panel on Escape', function (): void {
    CrmAssistant::fake(['Three deals close this month.']);
    ConversationTitler::fake([['has_topic' => true, 'title' => 'Deals closing soon']]);

    $page = visitAs($this->user, "{$this->chats}?prompt=Which%20deals%20close%3F", 1440, 900)->assertNoJavaScriptErrors();
    $page->script('window.isSameDocument = true');

    $page->click(byRole('button', 'Send message'))
        ->assertSee('Deals closing soon')
        ->assertScript("location.pathname.startsWith('{$this->chats}/')", true)
        ->assertScript('location.search', '')
        ->assertScript('window.isSameDocument', true)
        ->assertScript("document.querySelector('a[href\$=\"' + location.pathname + '\"]')?.getAttribute('aria-current')", 'page')
        ->keys(REACT_CHAT_EDITOR, 'Control+j')
        ->click(REACT_CHAT_PANEL_EDITOR)
        ->keys(REACT_CHAT_PANEL_EDITOR, 'Escape')
        ->assertMissing(REACT_CHAT_PANEL_EDITOR);
});

it('has the assistant ready before it is opened', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies", 1440, 900)->wait(4);
    $page->script('void (window.fetch = () => Promise.reject(new TypeError("Failed to fetch")))');

    $page->keys(byRole('button', 'New company'), 'Control+j')
        ->assertScript("document.activeElement.matches('".REACT_CHAT_PANEL_EDITOR."')", true)
        ->assertNoJavaScriptErrors();
});

it('writes nothing until the member approves the proposal, then says what it made', function (): void {
    Queue::fake();
    $answer = function (): void {
        app()->call([Queue::pushed(ProcessChatMessage::class)->last(), 'handle']);
        $this->actingAs($this->user);
    };
    CrmAssistant::fake([
        new ToolCall('call_1', 'CreateCompanyTool', ['records' => [['name' => 'Halden Solar']]]),
        'Please check it below.',
        'Halden Solar is in your CRM.',
    ]);
    $chat = ($this->chat)('New customer', 1, 'customer');

    $page = visitAs($this->user, "{$this->chats}/{$chat}", 1440, 900)->assertSee('Seeded message 0001');
    $page->type(REACT_CHAT_EDITOR, 'Add Halden Solar')
        ->click(byRole('button', 'Send message'))
        ->assertVisible(byRole('button', 'Stop generation'))
        ->assertScript("performance.getEntriesByType('resource').some(({ name }) => name.endsWith('/chat/{$chat}'))", true);
    $answer();
    $page->assertSeeIn('[data-proposal-dock]', 'Halden Solar');

    expect(Company::query()->withoutGlobalScopes()->where('name', 'Halden Solar')->exists())->toBeFalse();

    $page->click('[data-proposal-dock] .chat-button-primary')
        ->assertMissing('[data-proposal-dock]');
    $answer();
    $page->assertSee('Halden Solar is in your CRM.')
        ->assertVisible(REACT_CHAT_EDITOR)
        ->assertNoJavaScriptErrors();

    expect(Company::query()->withoutGlobalScopes()->where('name', 'Halden Solar')->sole()->workspace_id)->toBe($this->workspace->getKey());
});

it('draws a reply as its words arrive, and Stop ends it here and on the server', function (): void {
    Queue::fake();
    $chat = ($this->chat)('Open deals', 1, 'deals');

    $page = visitAs($this->user, "{$this->chats}/{$chat}", 1440, 900)->assertSee('Seeded message 0001');
    $page->script(<<<'JS'
        window.heard = {};
        const channel = { listen: (event, told) => ((window.heard[event] = told), channel) };

        window.Echo = { private: () => channel, leave: () => {} };
        window.arrives = (event, data) => void window.heard[event]({ invocation_id: 'reply', ...data });
        null
    JS);

    $page->type(REACT_CHAT_EDITOR, 'Which deals are open?')
        ->click(byRole('button', 'Send message'))
        ->assertScript("'.text_delta' in window.heard", true);

    $page->script("window.arrives('.stream_start'); window.arrives('.text_delta', { delta: 'Three' })");
    $page->assertSee('Three');
    $page->script("window.arrives('.text_delta', { delta: ' deals are **open**' })");
    $page->assertSee('Three deals are open')
        ->click(byRole('button', 'Stop generation'))
        ->assertMissing(byRole('button', 'Stop generation'))
        ->assertSee('Three deals are open')
        ->assertNoJavaScriptErrors();

    expect(TurnPresence::pullStop(TurnPresence::current($chat)['turn_id']))->toBeTrue();
});

it('opens the saved chats on a phone without the keyboard', function (): void {
    ($this->chat)('Renewal plan', 1, 'renewal');

    visitAs($this->user, $this->chats, 393, 852)
        ->click(byRole('button', 'Chat history'))
        ->assertSeeIn('[data-chat-all-chats-panel]', 'Renewal plan')
        ->assertScript("document.activeElement.matches('[data-chat-all-chats-panel]')", true)
        ->assertNoJavaScriptErrors();
});
