<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;
use Relaticle\Chat\Http\Controllers\TranscribeController;
use Tests\Helpers\ChatBrowser;

mutates(TranscribeController::class);

const HOME_EDITOR = '[data-chat-context="dashboard"] [contenteditable="true"]';

beforeEach(function (): void {
    config([
        'chat.voice_enabled' => true,
        'ai.default_for_transcription' => 'openai',
        'ai.providers.openai.key' => 'test-key',
    ]);

    $this->user = User::factory()->withWorkspace()->create();
    $this->home = "/app/{$this->user->currentWorkspace->slug}";
    $this->mic = byRole('button', 'Start voice input');
    $this->stopMic = byRole('button', 'Stop recording');
    $this->send = byRole('button', 'Send message');
});

function fakeMicrophone(AwaitableWebpage|Webpage $page, string $recording = 'x'): void
{
    $recorded = base64_encode($recording);

    $page->script(<<<JS
        (() => {
            const bytes = Uint8Array.from(atob('{$recorded}'), (letter) => letter.charCodeAt(0));

            navigator.mediaDevices.getUserMedia = async () => ({ getTracks: () => [{ stop() {} }] });

            window.MediaRecorder = class {
                static isTypeSupported(type) { return type === 'audio/mp4'; }
                constructor(stream, { mimeType }) { this.mimeType = mimeType; }
                start() {}
                stop() {
                    this.ondataavailable({ data: new Blob([bytes], { type: this.mimeType }) });
                    this.onstop();
                }
            };
        })()
    JS);
}

function holdTranscription(AwaitableWebpage|Webpage $page): void
{
    $page->script(<<<'JS'
        (() => {
            const realFetch = window.fetch;

            window.transcriptions = 0;
            window.fetch = (url, ...rest) => {
                if (! String(url).includes('/chat/transcribe')) {
                    return realFetch(url, ...rest);
                }

                window.transcriptions++;

                return new Promise((resolve) => {
                    window.answerWith = (text) => resolve(new Response(JSON.stringify({ text }), { status: 200, headers: { 'Content-Type': 'application/json' } }));
                });
            };
        })()
    JS);
}

it('tells the user when the provider cannot read a recording', function (): void {
    Http::fake(['api.openai.com/*' => Http::response([
        'error' => ['message' => 'Audio file might be corrupted or unsupported', 'type' => 'invalid_request_error'],
    ], 400)]);

    $conversationId = ChatBrowser::seedConversation($this->user, $this->user->currentWorkspace->getKey(), 'voice test');
    $page = ChatBrowser::logIn($this->user, $this->user->currentWorkspace->slug, $conversationId);

    fakeMicrophone($page, (string) file_get_contents(base_path('tests/fixtures/audio/recording.m4a')));

    $page->click($this->mic)
        ->assertVisible($this->stopMic)
        ->wait(0.6)
        ->click($this->stopMic)
        ->assertSee("That recording couldn't be read. Try again.")
        ->assertDontSee('Could not transcribe that recording. Try again.')
        ->assertNoJavaScriptErrors();
});

it('skips the upload and says so when the mic is tapped by accident', function (): void {
    $conversationId = ChatBrowser::seedConversation($this->user, $this->user->currentWorkspace->getKey(), 'voice test');
    $page = ChatBrowser::logIn($this->user, $this->user->currentWorkspace->slug, $conversationId);

    fakeMicrophone($page);
    holdTranscription($page);

    $page->script(<<<'JS'
        (() => {
            const tap = (name) => document.querySelector(`[data-chat-context="conversation"] button[aria-label="${name}"]`).click();

            tap('Start voice input');
            setTimeout(() => tap('Stop recording'), 100);
        })()
    JS);

    $page->assertSee('No speech was detected.')
        ->assertScript('window.transcriptions', 0)
        ->assertNoJavaScriptErrors();
});

it('keeps the mic beside send once the dashboard composer has something to send', function (): void {
    $page = visitAs($this->user, $this->home)
        ->assertVisible($this->mic)
        ->assertMissing($this->send);

    fakeMicrophone($page);
    holdTranscription($page);

    $fillBesideText = $page->script(<<<'JS'
        (async () => {
            const box = document.querySelector('[data-chat-context="dashboard"]');

            box.querySelector('[contenteditable="true"]').editor.commands.setContent('<p>How is the pipeline?</p>');
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));

            return getComputedStyle(box.querySelector('button[aria-label="Start voice input"]')).backgroundColor;
        })()
    JS);

    expect($fillBesideText)->toBe('rgba(0, 0, 0, 0)');

    $page->assertVisible($this->mic)
        ->assertVisible($this->send)
        ->assertEnabled($this->send)
        ->click($this->mic)
        ->assertVisible($this->stopMic)
        ->assertVisible($this->send)
        ->assertDisabled($this->send)
        ->wait(0.6)
        ->click($this->stopMic)
        ->assertScript('window.transcriptions', 1)
        ->assertAttribute($this->mic, 'aria-busy', 'true')
        ->assertVisible($this->send)
        ->assertDisabled($this->send);

    $page->script("window.answerWith('And by stage?')");

    $page->assertSeeIn(HOME_EDITOR, 'How is the pipeline?')
        ->assertSeeIn(HOME_EDITOR, 'And by stage?')
        ->assertEnabled($this->send);

    $page->script("document.querySelector('[data-chat-context=\"dashboard\"] [contenteditable=\"true\"]').editor.commands.clearContent(true)");

    $page->assertVisible($this->mic)
        ->assertMissing($this->send);

    $page->script("window.dispatchEvent(new CustomEvent('chat:attachment-changed', { detail: { context: 'dashboard', attachment: { id: 'a', name: 'leads.csv', kind: 'csv', row_count: 3 } } }))");

    $page->assertVisible($this->mic)
        ->assertVisible($this->send)
        ->assertEnabled($this->send)
        ->assertNoJavaScriptErrors();
});

it('keeps Enter from sending while a dictation is in progress', function (): void {
    $page = visitAs($this->user, $this->home)
        ->click(HOME_EDITOR)
        ->type(HOME_EDITOR, 'How is the pipeline?');

    fakeMicrophone($page);
    holdTranscription($page);

    $pressEnter = function () use ($page): void {
        $page->keys(HOME_EDITOR, 'Enter')
            ->assertScript("sessionStorage.getItem('chat:bootstrap')", null)
            ->assertPathIs($this->home)
            ->assertScript("document.querySelector('[data-chat-context=\"dashboard\"] [contenteditable=\"true\"]').editor.getText()", 'How is the pipeline?');
    };

    $page->click($this->mic)->assertVisible($this->stopMic);
    $pressEnter();

    $page->wait(0.6)->click($this->stopMic)->assertScript('window.transcriptions', 1);
    $pressEnter();

    $page->script("window.answerWith('')");

    $page->assertSee('No speech was detected.')
        ->keys(HOME_EDITOR, 'Enter')
        ->assertPathBeginsWith("{$this->home}/chats");
});

it('hides both the mic and send while a reply streams', function (): void {
    $conversationId = ChatBrowser::seedConversation($this->user, $this->user->currentWorkspace->getKey(), 'streaming composer');
    $page = ChatBrowser::logIn($this->user, $this->user->currentWorkspace->slug, $conversationId)
        ->assertVisible($this->mic);

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script("(() => { {$resolveInterface} data.isStreaming = true; })()");

    $page->assertVisible(byRole('button', 'Stop generation'))
        ->assertMissing($this->mic)
        ->assertMissing($this->send)
        ->assertNoJavaScriptErrors();
});

it('keeps the send button on an empty composer when voice input is off', function (): void {
    config(['chat.voice_enabled' => false]);

    visitAs($this->user, $this->home)
        ->assertVisible($this->send)
        ->assertDisabled($this->send)
        ->assertMissing($this->mic);
});
