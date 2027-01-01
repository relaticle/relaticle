<?php

declare(strict_types=1);

use App\Actions\Note\CreateNote;
use App\Models\User;
use Illuminate\Support\Str;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Http\Controllers\ProposalDockController;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Tools\Company\CreateCompanyTool;
use Relaticle\Chat\Tools\People\CreatePersonTool;
use Tests\Helpers\ChatBrowser;
use Tests\Helpers\ProposalCardFixture;

mutates(ProposalDockController::class);

const PROPOSAL_IS_AT_REST = "document.querySelector('[data-proposal-dock]').getAnimations({ subtree: true }).length === 0";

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
        ->click(byRole('button', 'Edit Body'))
        ->assertSeeIn('[data-proposal-dock] form [contenteditable="true"]', 'Call HQ about the overdue invoice.')
        ->assertScript(PROPOSAL_IS_AT_REST, true);

    $editor = boxOf($page, '[data-proposal-dock] form [contenteditable="true"]');
    $save = boxOf($page, '[data-proposal-dock] >> '.byRole('button', 'Save'));
    $footer = boxOf($page, '[data-proposal-dock] .chat-block-footer');

    expect($editor['y'] + $editor['height'])->toBeLessThanOrEqual($footer['y'])
        ->and($save['y'] + $save['height'])->toBeLessThanOrEqual($footer['y']);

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
        ->assertSee('Head of Customer Operations')
        ->assertScript(PROPOSAL_IS_AT_REST, true);

    $layout = "JSON.stringify([...document.querySelectorAll('[data-proposal-field-row]')].map((pair) => { const { x, y, width, height } = pair.getBoundingClientRect(); return [x, y, width, height].map(Math.round); }))";
    $atRest = $page->script($layout);

    foreach (['Job Title', 'Emails', 'Phone Number'] as $field) {
        $pair = "[data-proposal-field-row]:has([aria-label=\"Edit {$field}\"])";

        $page->hover($pair)->wait(0.3);

        expect($page->script($layout))->toBe($atRest)
            ->and($page->script("getComputedStyle(document.querySelector('{$pair} button')).opacity"))->toBe('1');
    }

    $page->click(byRole('button', 'Edit Job Title'))
        ->assertValue('[data-proposal-dock] form input', 'Head of Customer Operations')
        ->assertNoJavaScriptErrors();
});
