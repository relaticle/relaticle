<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Tests\Helpers\ChatBrowser;
use Tests\Helpers\ChatDocument;

/**
 * A decided proposal in the transcript is an audit line whose whole row is the
 * disclosure: clicking anywhere on it opens the fields. The record keeps its own
 * small link at the end of the title, so reaching the record stays one click but
 * is never what an imprecise click on the row does.
 */
function seedDecidedProposal(User $user, int|string $workspaceId, string $conversationId, People $person): void
{
    $pending = PendingAction::query()->create([
        'workspace_id' => $workspaceId,
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'action_class' => 'App\\Actions\\People\\CreatePeople',
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'people',
        'action_data' => ['name' => $person->name],
        'display_data' => [
            'title' => 'Create Person',
            'summary' => "Create person \"{$person->name}\"",
            'fields' => [['label' => 'Name', 'value' => $person->name]],
        ],
        'status' => PendingActionStatus::Approved,
        'expires_at' => now()->addMinutes(15),
        'resolved_at' => now(),
        'result_data' => ['id' => (string) $person->id, 'type' => 'people'],
    ]);

    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Done.',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => storedToolSteps([[
            'id' => 'toolu_'.Str::random(8),
            'name' => 'CreatePersonTool',
            'result' => json_encode([
                'type' => 'pending_action',
                'pending_action_id' => $pending->id,
                'action' => 'CreatePeople',
                'entity_type' => 'people',
                'operation' => 'create',
                'data' => ['name' => $person->name],
                'display' => $pending->display_data,
            ]),
        ]]),
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('opens the fields from anywhere on the row and reaches the record only from the title link', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $person = People::factory()->for($workspace)->create(['name' => 'Sam']);

    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'decided proposal', $conversationId);
    seedDecidedProposal($user, $workspace->getKey(), $conversationId, $person);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSee('Sam')
        ->assertSee('Created')
        ->assertMissing('[data-proposal-details]')
        ->assertVisible('[data-proposal-record-chip]')
        ->assertVisible('[data-proposal-record-link]');

    // The toggle covers the row, and the record chip is the only interactive
    // element the pointer can reach on top of it.
    $hitTest = $page->script(<<<'JS'
        (() => {
            const row = document.querySelector('[data-proposal-row]');
            const link = document.querySelector('[data-proposal-record-link]');
            const chip = document.querySelector('[data-proposal-record-chip]');
            const pill = Array.from(row.parentElement.querySelectorAll('span'))
                .find((el) => el.textContent.trim() === 'Created');
            const chevron = document.querySelector('[data-proposal-toggle-icon]');
            const rowBox = row.getBoundingClientRect();
            const linkBox = link.getBoundingClientRect();
            const pillBox = pill.getBoundingClientRect();
            const chevronBox = chevron.getBoundingClientRect();

            const at = (x, y) => {
                const el = document.elementFromPoint(x, y);
                return el && el.closest('[data-proposal-record-link]') ? 'link'
                    : el && el.closest('[data-proposal-row]') ? 'row'
                    : 'other';
            };

            return {
                rowTag: row.tagName,
                linkTag: link.tagName,
                chipText: chip.textContent.trim(),
                chipType: chip.dataset.recordType,
                expanded: row.getAttribute('aria-expanded'),
                anchorsInsideToggle: row.querySelectorAll('a').length,
                atSummary: at(rowBox.left + rowBox.width / 2, rowBox.top + rowBox.height / 2),
                atStatusPill: at(pillBox.left + pillBox.width / 2, pillBox.top + pillBox.height / 2),
                atLink: at(linkBox.left + linkBox.width / 2, linkBox.top + linkBox.height / 2),
                atChevron: at(chevronBox.left + chevronBox.width / 2, chevronBox.top + chevronBox.height / 2),
                rowWidth: Math.round(rowBox.width),
                linkWidth: Math.round(linkBox.width),
            };
        })();
    JS);

    expect($hitTest['rowTag'])->toBe('BUTTON')
        ->and($hitTest['linkTag'])->toBe('A')
        ->and($hitTest['chipText'])->toBe('Sam')
        ->and($hitTest['chipType'])->toBe('people')
        ->and($hitTest['expanded'])->toBe('false')
        ->and($hitTest['anchorsInsideToggle'])->toBe(0)
        ->and($hitTest['atSummary'])->toBe('row')
        ->and($hitTest['atStatusPill'])->toBe('row')
        ->and($hitTest['atLink'])->toBe('link')
        ->and($hitTest['atChevron'])->toBe('row')
        ->and($hitTest['rowWidth'])->toBeGreaterThan($hitTest['linkWidth'] * 5);

    // Clicking the row opens the fields and stays in the conversation.
    $page->click('[data-proposal-row]')
        ->assertVisible('[data-proposal-details]')
        ->assertAriaAttribute('[data-proposal-row]', 'expanded', 'true')
        ->assertSeeIn('[data-proposal-details]', 'Sam')
        ->assertPathIs("/app/{$workspace->slug}/chats/{$conversationId}");

    $page->click('[data-proposal-row]')
        ->assertMissing('[data-proposal-details]');

    // The link, and only the link, leaves for the record.
    $page->click('[data-proposal-record-link]')
        ->assertPathIs("/app/{$workspace->slug}/people/{$person->id}");
});

it('leads each decided batch item with the record pill, beside its outcome chip', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $task = Task::factory()->for($workspace)->create(['title' => 'Send proposal to Meridian']);

    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'decided batch', $conversationId);

    $pending = PendingAction::query()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'action_class' => 'App\\Actions\\Task\\CreateTask',
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'task',
        'action_data' => ['_batch' => true, 'records' => [
            ['title' => 'Send proposal to Meridian'],
            ['title' => 'Book onboarding session'],
        ]],
        'display_data' => [
            'title' => 'Create Tasks',
            'summary' => 'Create 2 tasks',
            'items' => [
                ['title' => 'Create Task', 'summary' => 'Create task "Send proposal to Meridian"', 'fields' => [['label' => 'Title', 'value' => 'Send proposal to Meridian']]],
                ['title' => 'Create Task', 'summary' => 'Create task "Book onboarding session"', 'fields' => [['label' => 'Title', 'value' => 'Book onboarding session']]],
            ],
        ],
        'status' => PendingActionStatus::Approved,
        'expires_at' => now()->addMinutes(15),
        'resolved_at' => now(),
        'result_data' => ['items' => [
            ['status' => 'approved', 'id' => (string) $task->id],
            ['status' => 'rejected'],
        ]],
    ]);

    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Done.',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => storedToolSteps([[
            'id' => 'toolu_'.Str::random(8),
            'name' => 'CreateTaskTool',
            'result' => json_encode([
                'type' => 'pending_action',
                'pending_action_id' => $pending->id,
                'action' => 'CreateTask',
                'entity_type' => 'task',
                'operation' => 'create',
                'data' => $pending->action_data,
                'display' => $pending->display_data,
            ]),
        ]]),
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSee('Created 1 task')
        ->assertSee('Book onboarding session')
        ->assertSee('left out');

    $page->click('[data-proposal-row]')
        ->assertVisible('[data-proposal-details]');

    $items = $page->script(<<<'JS'
        (() => {
            const details = document.querySelector('[data-proposal-details]');
            const chips = Array.from(details.querySelectorAll('[data-proposal-record-chip]'));

            return {
                chipLabels: chips.map((chip) => chip.textContent.trim()),
                chipTypes: chips.map((chip) => chip.dataset.recordType),
                outcomes: details.textContent.includes('Created') && details.textContent.includes('left out'),
            };
        })();
    JS);

    expect($items['chipLabels'])->toBe(['Send proposal to Meridian', 'Book onboarding session'])
        ->and($items['chipTypes'])->toBe(['task', 'task'])
        ->and($items['outcomes'])->toBeTrue();
});

/**
 * A partially-skipped batch finalizes as Approved, so the header cannot echo
 * that status: it reports the per-item counts instead. A batch that wrote
 * nothing finalizes as Rejected and keeps the plain chip, which says more than
 * "0 created" would.
 *
 * @param  list<array<string, mixed>>  $resultItems
 * @param  list<array<string, mixed>>|null  $items
 */
function seedResolvedBatch(User $user, int|string $workspaceId, string $conversationId, PendingActionStatus $status, array $resultItems, ?array $items = null, PendingActionOperation $operation = PendingActionOperation::Create): void
{
    $pending = PendingAction::query()->create([
        'workspace_id' => $workspaceId,
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'action_class' => $operation === PendingActionOperation::Create ? 'App\\Actions\\Task\\CreateTask' : 'App\\Actions\\Task\\UpdateTask',
        'operation' => $operation,
        'entity_type' => 'task',
        'action_data' => ['_batch' => true, 'records' => [
            ['title' => 'Draft the renewal note'],
            ['title' => 'Book onboarding session'],
        ]],
        'display_data' => [
            'title' => 'Create Tasks',
            'summary' => 'Create 2 tasks',
            'items' => $items ?? [
                ['title' => 'Create Task', 'summary' => 'Create task "Draft the renewal note"', 'fields' => [['label' => 'Title', 'value' => 'Draft the renewal note']]],
                ['title' => 'Create Task', 'summary' => 'Create task "Book onboarding session"', 'fields' => [['label' => 'Title', 'value' => 'Book onboarding session']]],
            ],
        ],
        'status' => $status,
        'expires_at' => now()->addMinutes(15),
        'resolved_at' => now(),
        'result_data' => ['items' => $resultItems],
    ]);

    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Done.',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => storedToolSteps([[
            'id' => 'toolu_'.Str::random(8),
            'name' => 'CreateTaskTool',
            'result' => json_encode([
                'type' => 'pending_action',
                'pending_action_id' => $pending->id,
                'action' => 'CreateTask',
                'entity_type' => 'task',
                'operation' => $operation->value,
                'data' => $pending->action_data,
                'display' => $pending->display_data,
            ]),
        ]]),
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('receipts a part-skipped batch from its per-item results rather than its Approved status', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $task = Task::factory()->for($workspace)->create(['title' => 'Draft the renewal note']);

    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'part-skipped batch', $conversationId);
    seedResolvedBatch($user, $workspace->getKey(), $conversationId, PendingActionStatus::Approved, [
        ['status' => 'approved', 'id' => (string) $task->id],
        ['status' => 'rejected'],
    ]);

    $receipt = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSee('Applied 1 change')
        ->script(<<<'JS'
            (() => document.querySelector('[data-proposal-receipt]').textContent.replace(/\s+/g, ' ').trim())();
        JS);

    expect($receipt)->toContain('Created 1 task')
        ->and($receipt)->toContain('Book onboarding session · left out')
        ->and($receipt)->not->toContain('Approved')
        ->and($receipt)->not->toContain('skipped');
});

it('says a value every record of a decided batch shares once, above the records', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $tasks = Task::factory()->for($workspace)->count(2)->create();

    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'shared receipt values', $conversationId);
    seedResolvedBatch($user, $workspace->getKey(), $conversationId, PendingActionStatus::Approved, [
        ['status' => 'approved', 'id' => (string) $tasks[0]->id],
        ['status' => 'approved', 'id' => (string) $tasks[1]->id],
    ], [
        ['title' => 'Update Task', 'summary' => 'Update task "Draft the renewal note"', 'name' => 'Draft the renewal note', 'fields' => [
            ['label' => 'Priority', 'old' => 'Low', 'new' => 'High', 'values' => ['High'], 'type' => 'badges'],
            ['label' => 'Due Date', 'old' => 'Jan 5, 2027', 'new' => 'Jan 8, 2027'],
        ]],
        ['title' => 'Update Task', 'summary' => 'Update task "Book onboarding session"', 'name' => 'Book onboarding session', 'fields' => [
            ['label' => 'Priority', 'old' => 'Medium', 'new' => 'High', 'values' => ['High'], 'type' => 'badges'],
            ['label' => 'Due Date', 'old' => 'Jan 5, 2027', 'new' => 'Jan 8, 2027'],
        ]],
    ], PendingActionOperation::Update);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId);
    $page->click('[data-proposal-row]')->assertVisible('[data-proposal-details]');

    $details = $page->script(<<<'JS'
        (() => ({
            shared: Array.from(document.querySelectorAll('[data-proposal-shared-values] [data-proposal-field-row]')).map((row) => row.textContent.replace(/\s+/g, ' ').trim()),
            items: Array.from(document.querySelectorAll('[data-proposal-item]')).map((item) => item.textContent.replace(/\s+/g, ' ').trim()),
        }))();
    JS);

    expect($details['shared'])->toBe(['Priority High', 'Due Date Jan 5, 2027 Jan 8, 2027'])
        ->and($details['items'])->toBe(['Draft the renewal note Priority Low', 'Book onboarding session Priority Medium']);
});

it('settles a fully-skipped batch as discarded, since it wrote nothing', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'fully-skipped batch', $conversationId);
    seedResolvedBatch($user, $workspace->getKey(), $conversationId, PendingActionStatus::Rejected, [
        ['status' => 'rejected'],
        ['status' => 'rejected'],
    ]);

    $receipt = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSee('Create 2 tasks')
        ->assertVisible('[data-propose-again]')
        ->script(<<<'JS'
            (() => document.querySelector('[data-proposal-settled]').textContent.replace(/\s+/g, ' ').trim())();
        JS);

    expect($receipt)->toContain('Create 2 tasks · discarded')
        ->and($receipt)->toContain('Propose again')
        ->and($receipt)->not->toContain('Applied');
});

it('words a decided email by what happened to it and links to no record', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'decided emails', $conversationId);

    $steps = [];

    foreach ([['emails', 'SendAssistantEmail', 'Q4 lanes'], ['email_drafts', 'SaveAssistantEmailDraft', 'Next steps']] as [$entityType, $action, $subject]) {
        $pending = PendingAction::query()->create([
            'workspace_id' => $workspace->getKey(),
            'user_id' => $user->getKey(),
            'conversation_id' => $conversationId,
            'action_class' => "Relaticle\\EmailIntegration\\Actions\\{$action}",
            'operation' => PendingActionOperation::Create,
            'entity_type' => $entityType,
            'action_data' => ['subject' => $subject],
            'display_data' => [
                'title' => $entityType === 'emails' ? 'Send Email' : 'Save Email Draft',
                'summary' => "Email: {$subject}",
                'fields' => [['label' => 'To', 'value' => 'Priya Nair'], ['label' => 'Subject', 'value' => $subject]],
            ],
            'status' => PendingActionStatus::Approved,
            'expires_at' => now()->addMinutes(15),
            'resolved_at' => now(),
            'result_data' => ['id' => (string) Str::ulid(), 'type' => $entityType],
        ]);

        $steps[] = [
            'id' => 'toolu_'.Str::random(8),
            'name' => 'EmailTool',
            'result' => json_encode([
                'type' => 'pending_action',
                'pending_action_id' => $pending->id,
                'action' => $action,
                'entity_type' => $entityType,
                'operation' => 'create',
                'data' => ['subject' => $subject],
                'display' => $pending->display_data,
            ]),
        ];
    }

    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Done.',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => storedToolSteps($steps),
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSee('Queued email to')
        ->assertSee('Priya Nair')
        ->assertSee('Q4 lanes')
        ->assertSee('Saved')
        ->assertDontSee('Created')
        ->assertMissing('[data-proposal-record-link]');
});

it('words a decided invitation as invited', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();

    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'decided teammate', $conversationId);

    $pending = PendingAction::query()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'action_class' => 'App\\Actions\\Workspace\\CreateWorkspaceInvitation',
        'operation' => PendingActionOperation::Create,
        'entity_type' => 'workspace_invitations',
        'action_data' => ['email' => 'alex@example.com', 'role' => 'member'],
        'display_data' => [
            'title' => 'Invite Teammate',
            'summary' => 'Invite alex@example.com as Member',
            'fields' => [['label' => 'Email', 'value' => 'alex@example.com'], ['label' => 'Role', 'value' => 'Member']],
        ],
        'status' => PendingActionStatus::Approved,
        'expires_at' => now()->addMinutes(15),
        'resolved_at' => now(),
        'result_data' => ['id' => (string) Str::ulid(), 'type' => 'workspace_invitations'],
    ]);

    DB::table('agent_conversation_messages')->insert([
        'id' => (string) Str::uuid7(),
        'conversation_id' => $conversationId,
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'agent' => 'Relaticle\\Chat\\Agents\\CrmAssistant',
        'role' => 'assistant',
        'content' => 'Done.',
        'document' => ChatDocument::emptyJson(),
        'attachments' => '[]',
        'steps' => storedToolSteps([[
            'id' => 'toolu_'.Str::random(8),
            'name' => 'InviteWorkspaceMemberTool',
            'result' => json_encode([
                'type' => 'pending_action',
                'pending_action_id' => $pending->id,
                'action' => 'CreateWorkspaceInvitation',
                'entity_type' => 'workspace_invitations',
                'operation' => 'create',
                'data' => ['email' => 'alex@example.com', 'role' => 'member'],
                'display' => $pending->display_data,
            ]),
        ]]),
        'usage' => '{}',
        'meta' => '{}',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSee('Invited')
        ->assertSee('alex@example.com')
        ->assertDontSee('Created');
});
