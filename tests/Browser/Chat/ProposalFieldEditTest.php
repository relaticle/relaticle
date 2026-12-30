<?php

declare(strict_types=1);

use App\Actions\Note\CreateNote;
use App\Models\User;
use Illuminate\Support\Str;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\People\CreatePersonTool;
use Tests\Helpers\ChatBrowser;
use Tests\Helpers\ProposalCardFixture;

it('keeps a rich-text field being edited, and its save button, inside the docked card', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'note proposal', $conversationId);

    PendingAction::query()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'action_class' => CreateNote::class,
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'note',
        'action_data' => ['title' => 'Call HQ about invoice', 'custom_attributes' => ['body' => '<p>Call HQ about the overdue invoice.</p>']],
        'display_data' => [
            'title' => 'Create Note',
            'summary' => 'Create note "Call HQ about invoice"',
            'fields' => [
                ['label' => 'Title', 'value' => 'Call HQ about invoice'],
                ['label' => 'Body', 'code' => 'body', 'new' => 'Call HQ about the overdue invoice.', 'type' => 'text'],
            ],
        ],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->resize(1440, 900)
        ->assertSee('Call HQ about invoice')
        ->click('[aria-label="Edit Body"]')
        ->assertVisible('.fi-fo-rich-editor .ProseMirror');

    $layout = $page->script(<<<'JS'
        (() => {
            const buttons = Array.from(document.querySelectorAll('button'));
            const save = buttons.find((el) => el.textContent.trim() === 'Save').getBoundingClientRect();
            const footer = buttons.find((el) => el.textContent.trim() === 'Discard').parentElement.getBoundingClientRect();
            const editor = document.querySelector('.fi-fo-rich-editor').getBoundingClientRect();

            return {
                editorAboveFooter: editor.bottom <= footer.top,
                saveAboveFooter: save.bottom <= footer.top,
            };
        })();
    JS);

    expect($layout['editorAboveFooter'])->toBeTrue()
        ->and($layout['saveAboveFooter'])->toBeTrue();

    $page->assertNoJavaScriptErrors();
});

it('keeps every value of a plan line where it is while the mouse shows its edit button', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $this->actingAs($user);
    [$conversationId, $turnId] = ProposalCardFixture::startPlan($user);

    ProposalCardFixture::planProposal(CreateCompanyTool::class, $conversationId, $turnId, [['name' => 'Harbor & Pine', 'custom_attributes' => ['domains' => ['harborandpine.test']]]]);
    ProposalCardFixture::planProposal(CreatePersonTool::class, $conversationId, $turnId, [
        ['name' => 'Hannah Brooks', 'custom_attributes' => ['job_title' => 'Head of Customer Operations', 'emails' => ['hannah.brooks@harborandpine.test'], 'phone_number' => ['+37410123456']]],
    ]);

    $page = ChatBrowser::logIn($user, $user->currentWorkspace->slug, $conversationId)
        ->resize(1440, 900)
        ->assertSee('Head of Customer Operations');

    $layout = "JSON.stringify([...document.querySelectorAll('[data-proposal-field-row]')].map((pair) => { const { x, y, width, height } = pair.getBoundingClientRect(); return [x, y, width, height].map(Math.round); }))";
    $atRest = $page->script($layout);

    foreach (['Job Title', 'Emails', 'Phone Number'] as $field) {
        $pair = "[data-proposal-field-row]:has([aria-label=\"Edit {$field}\"])";

        $page->hover($pair)->wait(0.3);

        expect($page->script($layout))->toBe($atRest)
            ->and($page->script("getComputedStyle(document.querySelector('{$pair} button')).opacity"))->toBe('1');
    }

    $page->click('[aria-label="Edit Job Title"]')
        ->assertVisible('.chat-field-editor')
        ->assertNoJavaScriptErrors();
});
