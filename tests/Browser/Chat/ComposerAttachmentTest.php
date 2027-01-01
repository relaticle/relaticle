<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Pest\Browser\Api\AwaitableWebpage;
use Relaticle\Chat\Actions\ImportAttachment;
use Relaticle\Chat\Http\Controllers\ChatController;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Tests\Helpers\ChatBrowser;

mutates(ChatController::class, ImportAttachment::class);

afterEach(function (): void {
    foreach (Import::query()->pluck('id') as $storeId) {
        ImportStore::delete((string) $storeId);
    }
});

beforeEach(function (): void {
    Storage::fake('local');

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->conversationId = ChatBrowser::seedConversation($this->user, $this->workspace->getKey(), 'attach');

    AiCreditBalance::query()->updateOrCreate(['workspace_id' => $this->workspace->getKey()], [
        'workspace_id' => $this->workspace->getKey(),
        'credits_remaining' => 100,
        'credits_used' => 0,
        'period_starts_at' => now()->startOfMonth(),
        'period_ends_at' => now()->endOfMonth(),
    ]);
});

function attachFortyPeople(AwaitableWebpage $page): AwaitableWebpage
{
    $csv = json_encode(implode("\n", [
        'Name,Email,Company',
        ...array_map(fn (int $row): string => "Person {$row},person{$row}@example.test,Company {$row}", range(1, 40)),
    ])."\n", JSON_THROW_ON_ERROR);

    $page->script(<<<JS
        (() => {
            const input = document.querySelector('[data-chat-context="conversation"] [data-chat-attachment-input]');
            const files = new DataTransfer();

            files.items.add(new File([{$csv}], 'contacts.csv', { type: 'text/csv' }));
            input.files = files.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        })();
    JS);

    return $page->assertSeeIn('[data-chat-context="conversation"] [data-chat-attachment-chip]', '40 rows');
}

it('attaches a large csv, stores the handoff and lands on the mapping step', function (): void {
    $page = attachFortyPeople(ChatBrowser::logIn($this->user, $this->workspace->slug, $this->conversationId));

    $remove = boxOf($page, byRole('button', 'Remove attachment'));

    expect(round(min($remove['width'], $remove['height'])))->toBeGreaterThanOrEqual(32);

    $page->click(byRole('button', 'Send message'))
        ->assertSee("That's 40 rows.")
        ->assertVisible('[data-chat-context="conversation"] [data-user-attachment]')
        ->assertMissing('[data-chat-attachment-chip]');

    expect(DB::table('agent_conversation_messages')->where('conversation_id', $this->conversationId)->count())->toBe(2);

    $page->click(byRole('link', 'Import as people'))
        ->assertSee('File column')
        ->assertPathContains('/people/import');

    expect(Import::query()->where('workspace_id', $this->workspace->getKey())->sole()->total_rows)->toBe(40);

    $page->assertSee('Name')
        ->assertSee('Email')
        ->assertNoJavaScriptErrors();
});

it('shows a file sent on its own as a card with no empty text bubble', function (): void {
    $bubble = <<<'JS'
        (() => {
            const bubble = document.querySelector('[data-chat-context="conversation"] [data-user-bubble]');

            return {
                cards: bubble.querySelectorAll('[data-user-attachment]').length,
                texts: bubble.querySelectorAll('[data-user-text]').length,
                label: bubble.innerText.trim(),
            };
        })()
    JS;
    $fileAlone = ['cards' => 1, 'texts' => 0, 'label' => "contacts.csv\n40 rows"];

    $page = attachFortyPeople(ChatBrowser::logIn($this->user, $this->workspace->slug, $this->conversationId))
        ->click(byRole('button', 'Send message'))
        ->assertSee("That's 40 rows.");

    expect($page->script($bubble))->toBe($fileAlone);

    $page->refresh()->assertVisible('[data-chat-context="conversation"] [data-user-attachment]');

    expect($page->script($bubble))->toBe($fileAlone);
});
