<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Relaticle\Chat\Agents\CrmAssistant;
use Relaticle\Chat\Models\AgentConversation;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Support\TurnPresence;
use Relaticle\Cloud\Docs\Http\Controllers\DocsAnswerController;
use Tests\Helpers\ChatDocument;

pest()->group('webkit');

mutates(DocsAnswerController::class);

function signedInDocsReader(): User
{
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $user->currentWorkspace->forceFill(['hosted_free_grandfathered_at' => now()])->save();

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $user->currentWorkspace->getKey()], [
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);

    return $user;
}

it('answers a docs search with rela and links the cited page and the conversation', function (): void {
    Queue::fake();
    $this->withVite();
    config()->set('documentation.public_url', '');
    $user = signedInDocsReader();
    $panel = 'Alpine.$data(document.querySelector("[data-docs-answer]")).answer.status';

    $page = visitAs($user, '/help', 393, 851);

    $page->click('button[aria-label="Search the docs"]')
        ->fill('[role="combobox"]', 'How many rows can one import have?')
        ->assertSee($user->currentWorkspace->name)
        ->click('[data-docs-answer-ask]')
        ->assertScript($panel, 'running');

    $conversation = AgentConversation::query()->sole();

    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversation->getKey(),
        'participant_type' => $user->getMorphClass(),
        'participant_id' => (string) $user->getKey(),
        'agent' => CrmAssistant::class,
        'role' => 'assistant',
        'content' => "One import takes up to 10,000 rows. See [Prepare your CSV file](/help/import/prepare-your-csv).\n\n[x](javascript:alert(1)) [y](https://evil.example)\n\n<form><input name=\"password\"></form>",
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => '[]',
        'usage' => '[]',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    TurnPresence::clear($conversation->getKey(), TurnPresence::current($conversation->getKey())['turn_id']);

    $page->assertScript($panel, 'done')
        ->assertSeeIn('[data-docs-answer-body]', 'One import takes up to 10,000 rows.')
        ->assertMissing('[data-docs-answer-body] form')
        ->assertMissing('[data-docs-answer-body] input')
        ->assertPresent('[data-docs-answer-body] a[href$="/help/import/prepare-your-csv"]:not([target])')
        ->assertScript('(() => { const link = [...document.querySelectorAll("[data-docs-answer-body] a")].find((a) => a.textContent === "x"); return link !== undefined && !link.hasAttribute("href"); })()', true)
        ->assertPresent('[data-docs-answer-body] a[href="https://evil.example/"][target="_blank"][rel="noopener noreferrer"]')
        ->assertNoJavaScriptErrors();

    expect(parse_url((string) $page->attribute('[data-docs-answer-continue]', 'href'), PHP_URL_PATH))
        ->toEndWith("/chats/{$conversation->getKey()}");
});

it('offers chatgpt and claude to a visitor without a session instead of an answer', function (): void {
    $this->withVite();
    config()->set('documentation.public_url', '');

    $page = $this->visit('/help')->resize(390, 844);

    $page->click('button[aria-label="Search the docs"]')
        ->fill('[role="combobox"]', 'import rows')
        ->assertMissing('[data-docs-answer]')
        ->assertVisible('[data-docs-assistant="chatgpt"]')
        ->assertVisible('[data-docs-assistant="claude"]')
        ->assertNoJavaScriptErrors();

    expect($page->attribute('[data-docs-assistant="chatgpt"]', 'href'))->toStartWith('https://chatgpt.com/?q=')->toEndWith('import%20rows')
        ->and($page->attribute('[data-docs-assistant="claude"]', 'href'))->toStartWith('https://claude.ai/new?q=')->toEndWith('import%20rows');
});

it('keeps the rela row above the results and offers one next step when nothing matched', function (): void {
    Queue::fake();
    $this->withVite();
    config()->set('documentation.public_url', '');
    $panel = 'Alpine.$data(document.querySelector("[data-docs-answer]")).answer.status';

    $page = visitAs(signedInDocsReader(), '/help', 393, 851);

    $page->click('button[aria-label="Search the docs"]')
        ->fill('[role="combobox"]', 'import csv')
        ->assertPresent('[role="option"]')
        ->assertScript('document.querySelector("[data-docs-answer]").compareDocumentPosition(document.querySelector("#docs-search-results")) === Node.DOCUMENT_POSITION_FOLLOWING', true)
        ->assertMissing('[data-docs-assistants]')
        ->fill('[role="combobox"]', 'qx')
        ->assertVisible('[data-search-empty]')
        ->assertVisible('[data-search-discord]')
        ->assertMissing('[data-docs-answer-ask]')
        ->assertMissing('[data-search-hints]')
        ->fill('[role="combobox"]', 'plorvik snazzlewump')
        ->assertVisible('[data-search-empty]')
        ->assertVisible('[data-docs-answer-ask]')
        ->assertMissing('[data-search-discord]')
        ->click('[data-docs-answer-ask]')
        ->assertScript($panel, 'running')
        ->assertVisible('[data-search-empty]')
        ->assertMissing('[data-search-discord]')
        ->assertNoJavaScriptErrors();
});
