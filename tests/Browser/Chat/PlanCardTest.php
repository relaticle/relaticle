<?php

declare(strict_types=1);

use App\Actions\Task\CreateTask;
use App\Models\User;
use Illuminate\Support\Str;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\EmailIntegration\Actions\SendAssistantEmail;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Tests\Helpers\ChatBrowser;

/**
 * A plan card renders as soon as ANY step is decided, so its still-pending
 * siblings are drawn by the same partial. They have no items and no results, and
 * used to come out as "0 of 0 resolved. Review the rest below." above a dock the
 * user had not answered yet. The cascade sentence is the other half: the live
 * resolution bridge now carries cancelled_by, so a step cancelled with the one it
 * depended on explains itself without waiting for a reload.
 */
it('renders a part-decided plan without a phantom progress line, and explains a cascade cancel live', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'plan card', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            const step = (id, status, entityType, summary, name) => ({
                pending_action_id: id,
                turn_id: 'turn-1',
                status,
                operation: 'create',
                entity_type: entityType,
                display: { summary, name },
                itemResults: {},
            });

            data.messages = [{
                id: 'm1',
                role: 'assistant',
                content: 'Here is the plan.',
                rendered: true,
                html: '<p>Here is the plan.</p>',
                pending_actions: [
                    step('pa-1', 'rejected', 'company', 'Create company "Acme"', 'Acme'),
                    step('pa-2', 'pending', 'people', 'Create person "Jane"', 'Jane'),
                    step('pa-3', 'pending', 'task', 'Create task "Call Jane"', 'Call Jane'),
                ],
            }];

            return true;
        })();
    JS);

    // The plan card is on screen (a decided step forces it) with its two
    // undecided siblings, and neither of them claims any progress.
    $page->assertSee('Jane')
        ->assertVisible('[data-proposal-record-chip][data-record-type="people"]')
        ->assertSeeIn('[data-proposal-waiting-note]', '2 steps are waiting for your decision below.')
        ->assertDontSee('0 of 0 resolved')
        ->assertDontSee('Review the rest below')
        ->assertDontSee('Cancelled with the step it depended on');

    // Step 3 is cancelled because step 1 was rejected: the dock announces it
    // through the same bridge a live decision uses.
    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            data.applyProposalResolution({
                pendingActionId: 'pa-3',
                index: null,
                decision: 'rejected',
                finalized: true,
                record: null,
                cancelledBy: 'pa-1',
            });

            return true;
        })();
    JS);

    $page->assertSee('Cancelled with the step it depended on')
        ->assertDontSee('0 of 0 resolved');
});

it('does not let the second click of a double-click send the email that replaces the approve button', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'task then send', $conversationId);

    $account = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
    ]));

    $turnId = (string) Str::ulid();

    $propose = fn (string $actionClass, string $entityType, array $data, array $display): PendingAction => PendingAction::query()->create([
        'workspace_id' => $workspace->getKey(),
        'user_id' => $user->getKey(),
        'conversation_id' => $conversationId,
        'turn_id' => $turnId,
        'action_class' => $actionClass,
        'operation' => PendingActionOperation::Create,
        'entity_type' => $entityType,
        'action_data' => $data,
        'display_data' => $display,
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    $propose(CreateTask::class, 'task', ['title' => 'Call Lena'], [
        'title' => 'Create Task',
        'summary' => 'Create task "Call Lena"',
        'fields' => [['label' => 'Title', 'value' => 'Call Lena']],
    ]);

    $send = $propose(SendAssistantEmail::class, 'emails', [
        'connected_account_id' => (string) $account->getKey(),
        'to' => ['lena@acme.test'],
        'subject' => 'Q4 lanes',
        'body' => 'Confirmed.',
        'include_signature' => false,
    ], [
        'title' => 'Send Email',
        'summary' => 'Send email to lena@acme.test: Q4 lanes',
        'fields' => [['label' => 'Subject', 'value' => 'Q4 lanes']],
    ]);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->resize(1440, 900)
        ->assertSee('Q4 lanes');

    $spot = $page->script(<<<'JS'
        (() => {
            const box = document.querySelector('[wire\\:click="approveAll"]').getBoundingClientRect();

            return { x: box.right - 8, y: box.top + box.height / 2 };
        })();
    JS);

    $page->click('[wire\:click="approveAll"]')
        ->assertVisible('[wire\:click="createCurrent"]');

    $clicked = $page->script(<<<JS
        (() => {
            const button = document.elementFromPoint({$spot['x']}, {$spot['y']}).closest('button');
            const wasDisabled = button.disabled;
            const discard = document.querySelector('[wire\\\\:click="discardCurrent"]');
            const discardWasDisabled = discard.disabled;
            button.click();
            discard.click();

            return { wasDisabled, discardWasDisabled, action: button.getAttribute('wire:click') };
        })();
    JS);

    $page->wait(0.4);

    expect($clicked)->toBe(['wasDisabled' => true, 'discardWasDisabled' => true, 'action' => 'createCurrent'])
        ->and(Email::query()->count())->toBe(0)
        ->and($send->fresh()->status)->toBe(PendingActionStatus::Pending);

    $page->wait(1);

    $armed = $page->script(<<<'JS'
        document.querySelector('[wire\\:click="createCurrent"]').disabled === false;
    JS);

    expect($armed)->toBeTrue();
});

it('renders a streamed proposal the user already decided as a decided card and docks nothing', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'retried turn', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $resolveInterface = ChatBrowser::resolveInterface();

    $result = $page->script(<<<JS
        (() => {
            {$resolveInterface}

            data.messages = [];
            data.handleToolResult({
                invocation_id: 'inv-1',
                result: JSON.stringify({
                    type: 'pending_action',
                    pending_action_id: 'pa-decided',
                    turn_id: 'turn-1',
                    status: 'approved',
                    operation: 'create',
                    entity_type: 'task',
                    display: { summary: 'Create task "Call Lena"', fields: [] },
                    meta: { agent_should_stop: false },
                }),
            });
            data.handleToolResult({
                invocation_id: 'inv-1',
                result: JSON.stringify({
                    type: 'pending_action',
                    pending_action_id: 'pa-open',
                    turn_id: 'turn-1',
                    operation: 'create',
                    entity_type: 'task',
                    display: { summary: 'Create task "Email Lena"', fields: [] },
                    meta: { agent_should_stop: true },
                }),
            });

            const actions = data.messages.flatMap((m) => m.pending_actions || []);

            return {
                statuses: actions.map((a) => a.status),
                docked: data.visiblePendingActions().map((a) => a.pending_action_id),
            };
        })();
    JS);

    expect($result)->toBe(['statuses' => ['approved', 'pending'], 'docked' => ['pa-open']]);
});

function seedReceiptMessages(string $messagesJson): string
{
    $resolveInterface = ChatBrowser::resolveInterface();

    return <<<JS
        (() => {
            {$resolveInterface}

            const step = (id, status, entityType, operation, summary, extra = {}) => ({
                pending_action_id: id,
                turn_id: extra.turn ?? null,
                status,
                operation,
                entity_type: entityType,
                display: { summary, fields: extra.fields ?? [], items: extra.items, done: extra.done, confirm: extra.confirm },
                itemResults: extra.itemResults ?? {},
                record: extra.record ?? null,
                outcome: extra.outcome ?? null,
                excluded: extra.excluded ?? [],
                moved_to: extra.moved_to ?? null,
                moved_total: extra.moved_total ?? null,
                resolved_at: extra.resolvedAt ?? null,
            });

            const message = (id, actions) => ({ id, role: 'assistant', content: 'Done.', rendered: true, html: '<p>Done.</p>', pending_actions: actions });

            data.messages = {$messagesJson};

            return true;
        })();
    JS;
}

it('receipts an applied plan as check lines under one head, with no status dots', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'applied plan', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [message('m1', [
            step('pa-1', 'approved', 'company', 'create', 'Create company "Acme"', { turn: 't1', outcome: 'applied', record: { id: 'c1', type: 'company', label: 'Acme', url: '/app/x/companies/c1' }, fields: [{ label: 'Name', value: 'Acme' }] }),
            step('pa-2', 'approved', 'task', 'create', 'Create task "Call Jane"', { turn: 't1', outcome: 'applied', record: { id: 't1', type: 'task', label: 'Call Jane', url: '/app/x/tasks/t1' } }),
            step('pa-3', 'approved', 'opportunity', 'update', 'Update opportunity "Renewal"', { turn: 't1', outcome: 'applied', excluded: ['amount'], record: { id: 'o1', type: 'opportunity', label: 'Renewal', url: '/app/x/opportunities/o1' }, fields: [{ label: 'Stage', code: 'stage', old: 'Open', new: 'Won' }, { label: 'Amount', code: 'amount', old: '1', new: '2' }] }),
        ])]
    JS));

    $page->assertSee('Applied 3 changes · just now');

    expect(receiptLineTexts($page))->toBe([
        'Created | Acme',
        'Created | Call Jane',
        'Updated | Renewal | Stage Open → Won · Amount left out',
    ]);

    $receipt = $page->script(<<<'JS'
        (() => {
            const receipt = document.querySelector('[data-proposal-receipt]');
            const transcript = document.querySelector('[x-ref="messages"]');
            const dots = Array.from(transcript.querySelectorAll('.rounded-full'))
                .filter((el) => /\bbg-(green|red)-|\bbg-gray-400\b/.test(el.className));

            return {
                lines: receipt.querySelectorAll('[data-proposal-line][data-outcome="applied"]').length,
                icons: receipt.querySelectorAll('[data-proposal-line] svg[class*="size-4"]').length,
                dots: dots.length,
            };
        })();
    JS);

    expect($receipt)->toBe(['lines' => 3, 'icons' => 3, 'dots' => 0]);
});

it('receipts a mixed outcome on lines of one height: a moved batch with a left-out row, a cleared value and an unsent email', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'mixed plan', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [message('m1', [
            step('pa-1', 'approved', 'opportunity', 'update', 'Update 6 opportunities', {
                turn: 't1',
                outcome: 'applied',
                moved_to: 'Negotiation',
                moved_total: '$110,200',
                items: ['Kovra renewal', 'Kovra add-on seats', 'Kovra platform expansion', 'Kovra pilot', 'Kovra support', 'Kovra training'].map((name) => ({
                    name,
                    summary: 'Update opportunity "' + name + '"',
                    fields: [{ label: 'Stage', old: 'Open', new: 'Negotiation' }],
                })),
                itemResults: { 1: { status: 'skipped', outcome: 'left_out', excluded: [], record: null } },
            }),
            step('pa-2', 'rejected', 'emails', 'create', 'Email: Q4 lanes', { turn: 't1', outcome: 'not_sent', fields: [{ label: 'To', value: 'Priya Nair' }, { label: 'Subject', value: 'Q4 lanes' }] }),
            step('pa-3', 'approved', 'task', 'update', 'Update task "Chase the order form"', {
                turn: 't1',
                outcome: 'applied',
                record: { label: 'Chase the order form', url: '/tasks?task=1' },
                fields: [{ label: 'Priority', code: 'priority', type: 'badges', old: 'High', new: null, values: [] }],
            }),
        ])]
    JS));

    $page->assertSee('Applied 6 changes · just now');

    expect(receiptLineTexts($page))->toBe([
        'Moved 5 of 6 opportunities to Negotiation | left out: Kovra add-on seats · $110,200',
        'Not sent | email to Priya Nair | Q4 lanes',
        'Updated | Chase the order form | Priority cleared',
    ]);

    $heights = $page->script(<<<'JS'
        (() => Array.from(document.querySelectorAll('[data-proposal-line] > .chat-line'), (line) => {
            const style = getComputedStyle(line);

            return [line.getBoundingClientRect().height, parseFloat(style.paddingTop) + parseFloat(style.lineHeight) + parseFloat(style.paddingBottom)];
        }))();
    JS);

    expect($heights)->toHaveCount(3)->each(fn ($line) => $line->toBe($heights[0])->and($line->value[0])->toBe($line->value[1]));
});

it('words batch deletes, discarded updates, clears, partial moves and plan names truthfully', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'truthful receipts', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        (() => {
            const items = (entity, names, fields = () => []) => names.map((name, index) => ({ name, summary: 'Change ' + entity + ' "' + name + '"', fields: fields(index) }));

            return [
                message('m1', [step('pa-1', 'rejected', 'company', 'delete', 'Delete company "Acme"', { outcome: 'discarded', fields: [{ label: 'Name', value: 'Acme' }] })]),
                message('m2', [step('pa-2', 'rejected', 'company', 'delete', 'Delete 2 companies', { outcome: 'discarded', items: items('company', ['Kite', 'Anchor']) })]),
                message('m3', [step('pa-3', 'rejected', 'task', 'update', 'Update 3 tasks', { outcome: 'discarded', items: items('task', ['Call Kite', 'Email Kite', 'Visit Kite'], () => [{ label: 'Priority', code: 'priority', type: 'badges', old: 'Low', new: 'High', values: ['High'] }]) })]),
                message('m4', [step('pa-4', 'approved', 'task', 'update', 'Update 2 tasks', { outcome: 'applied', items: items('task', ['Call Kite', 'Email Kite'], (index) => [{ label: 'Priority', code: 'priority', type: 'badges', old: index === 0 ? 'High' : 'Low', new: '', values: [] }]) })]),
                message('m5', [step('pa-5', 'approved', 'opportunity', 'update', 'Update 2 opportunities', { outcome: 'applied', moved_to: 'Won', items: items('opportunity', ['Deal one', 'Deal two'], () => [{ label: 'Stage', code: 'stage', type: 'badges', old: 'Open', new: 'Won', values: ['Won'] }]), itemResults: { 1: { status: 'skipped', outcome: 'left_out', excluded: [], record: null } } })]),
                message('m6', [step('pa-6', 'approved', 'company', 'update', 'Update company "Acme"', { outcome: 'applied', record: { label: 'Acme', url: '/companies/1' }, fields: [{ label: 'Account Owner', code: 'account_owner_id', old: 'Lena Ward', new: '(none)' }] })]),
                message('m7', [step('pa-7', 'approved', 'company', 'update', 'Update company "Acme"', { outcome: 'applied', record: { label: 'Acme', url: '/companies/1' }, fields: [{ label: 'Account Owner', code: 'account_owner_id', old: '(none)', new: 'Lena Ward' }] })]),
                message('m8', [
                    step('pa-8', 'approved', 'company', 'create', 'Create company "Acme"', { turn: 't8', outcome: 'applied', record: { label: 'Acme', url: '/companies/1' }, fields: [{ label: 'Name', value: 'Acme' }] }),
                    step('pa-9', 'approved', 'task', 'create', 'Create task "Onboarding (step 2)"', { turn: 't8', outcome: 'applied', record: { label: 'Onboarding (step 2)', url: '/tasks/1' }, fields: [{ label: 'Title', value: 'Onboarding (step 2)' }] }),
                    step('pa-10', 'approved', 'task', 'update', 'Update task "Call Acme"', { turn: 't8', outcome: 'applied', record: { label: 'Call Acme', url: '/tasks/2' }, fields: [{ label: 'Companies', code: 'companies', old: null, new: 'Acme (step 1)' }] }),
                ]),
                message('m9', [step('pa-11', 'approved', 'company', 'create', 'Create company "Tom $& Jerry"', { outcome: 'applied', record: { label: 'Tom $& Jerry', url: '/companies/2' }, fields: [{ label: 'Name', value: 'Tom $& Jerry' }] })]),
                message('m10', [step('pa-12', 'approved', 'task', 'create', 'Create 2 tasks', { outcome: 'applied', items: items('task', ['Tom $& Jerry', 'Ben']), itemResults: { 0: { status: 'approved', record: { url: '/tasks/3' } }, 1: { status: 'approved', record: { url: '/tasks/4' } } } })]),
                message('m11', [step('pa-13', 'approved', 'sequence_run_updates', 'create', 'Update enrollment "Grace Kim"', { outcome: 'applied', done: 'Contact made:', confirm: 'Contact made', record: { type: 'people', label: 'Grace Kim', url: '/people/1' }, fields: [{ label: 'Sequence', value: 'Yearly plan renewal' }] })]),
                message('m12', [step('pa-14', 'approved', 'sequence_run_updates', 'create', 'Update 2 enrollments', { outcome: 'applied', items: items('enrollment', ['Lee Park', 'Tom Reed']).map((item) => ({ ...item, done: 'Stopped:' })) })]),
                message('m13', [step('pa-15', 'rejected', 'sequence_run_updates', 'create', 'Update enrollment "Ava Martin"', { outcome: 'discarded', done: 'Paused:', confirm: 'Pause', record: { type: 'people', label: 'Ava Martin', url: '/people/2' } })]),
            ];
        })()
    JS));

    expect(receiptLineTexts($page))->toBe([
        'Discarded | Acme | deletion',
        'Discarded | 2 companies | Kite, Anchor · deletion',
        'Discarded | 3 tasks | Priority Low → High',
        'Updated 2 tasks | Priority cleared',
        'Moved 1 of 2 opportunities to Won | left out: Deal two',
        'Updated | Acme | Account Owner cleared',
        'Updated | Acme | Account Owner Lena Ward',
        'Created | Acme',
        'Created | Onboarding (step 2)',
        'Updated | Call Acme | Companies Acme',
        'Created | Tom $& Jerry',
        'Created 2 tasks | Tom $& Jerry, Ben',
        'Contact made: | Grace Kim | Yearly plan renewal',
        'Stopped: | Lee Park, Tom Reed',
        'Discarded | enrollment Ava Martin | Pause',
    ]);

    expect($page->script("Array.from(document.querySelectorAll('[data-proposal-record-link]'), (link) => link.title).filter((title) => title.includes('Tom'))"))->toBe(['View Tom $& Jerry', 'View Tom $& Jerry']);
});

it('words a discarded, expired and replaced proposal like an applied one, outcome first', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'settled lines', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [
            message('m1', [step('pa-1', 'rejected', 'company', 'create', 'Create company "Acme"', { outcome: 'discarded', fields: [{ label: 'Name', value: 'Acme' }] })]),
            message('m2', [step('pa-2', 'superseded', 'task', 'create', 'Create task "Call Jane"', { outcome: 'replaced', fields: [{ label: 'Title', value: 'Call Jane' }] })]),
            message('m3', [
                step('pa-3', 'expired', 'company', 'create', 'Create company "Globex"', { turn: 't3', outcome: 'expired', fields: [{ label: 'Name', value: 'Globex' }] }),
                step('pa-4', 'expired', 'task', 'create', 'Create task "Email Globex"', { turn: 't3', outcome: 'expired', fields: [{ label: 'Title', value: 'Email Globex' }] }),
            ]),
        ]
    JS));

    $page->assertSee('Expired · 2 changes');

    expect(receiptLineTexts($page))->toBe([
        'Discarded | Acme',
        'Replaced | Call Jane',
        'Globex',
        'Email Globex',
    ]);

    $buttons = $page->script(<<<'JS'
        (() => {
            const settled = Array.from(document.querySelectorAll('[data-proposal-settled]'));

            return settled.map((el) => el.querySelector('[data-propose-again]') !== null);
        })();
    JS);

    expect($buttons)->toBe([false, false, true]);
});

it('offers Propose again on the latest decided proposal only, and never while one is pending', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'propose again', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [
            message('m1', [step('pa-1', 'rejected', 'company', 'create', 'Create company "Acme"', { outcome: 'discarded' })]),
            message('m2', [step('pa-2', 'rejected', 'task', 'create', 'Create task "Call Jane"', { outcome: 'discarded' })]),
        ]
    JS));

    $page->assertSee('Create task "Call Jane"');

    $sent = $page->script(<<<'JS'
        (() => {
            const hosts = Array.from(document.querySelectorAll('[x-data^="chatInterface"]'));
            const host = hosts.find((el) => el.offsetParent !== null) ?? hosts[0];
            const data = Alpine.$data(host);
            const owner = (el) => el.closest('[data-proposal-settled]').textContent;

            const buttons = Array.from(document.querySelectorAll('[data-propose-again]'));
            let prompt = null;
            data.sendNextStep = (step) => { prompt = step.prompt; };
            buttons[0].click();

            return { count: buttons.length, owner: owner(buttons[0]).includes('Call Jane'), prompt };
        })();
    JS);

    expect($sent['count'])->toBe(1)
        ->and($sent['owner'])->toBeTrue()
        ->and($sent['prompt'])->toBe('Propose again: Create task "Call Jane"');

    $page->script(seedReceiptMessages(<<<'JS'
        [
            message('m1', [step('pa-1', 'rejected', 'company', 'create', 'Create company "Acme"', { outcome: 'discarded' })]),
            message('m2', [step('pa-2', 'rejected', 'task', 'create', 'Create task "Call Jane"', { outcome: 'discarded' })]),
            message('m3', [step('pa-3', 'pending', 'people', 'create', 'Create person "Jane"')]),
        ]
    JS));

    $page->assertMissing('[data-propose-again]');
});

it('ends a one-step receipt with when it was decided', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'receipt age', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [
            message('m1', [step('pa-1', 'approved', 'company', 'create', 'Create company "Acme"', { outcome: 'applied', resolvedAt: new Date(Date.now() - 5 * 60000).toISOString(), record: { id: 'c1', type: 'company', label: 'Acme', url: '/x' } })]),
            message('m2', [step('pa-2', 'approved', 'task', 'create', 'Create task "Call Jane"', { outcome: 'applied', resolvedAt: new Date(Date.now() - 20000).toISOString(), record: { id: 't1', type: 'task', label: 'Call Jane', url: '/y' } })]),
            message('m3', [step('pa-3', 'approved', 'task', 'create', 'Create task "Email Jane"', { outcome: 'applied', resolvedAt: new Date(Date.now() - 21 * 86400000).toISOString(), record: { id: 't2', type: 'task', label: 'Email Jane', url: '/z' } })]),
            message('m4', [step('pa-4', 'approved', 'task', 'create', 'Create task "Visit Jane"', { outcome: 'applied', resolvedAt: new Date(Date.now() - 2545 * 86400000).toISOString(), record: { id: 't3', type: 'task', label: 'Visit Jane', url: '/w' } })]),
        ]
    JS));

    $when = $page->script(<<<'JS'
        (() => Array.from(document.querySelectorAll('[data-proposal-when]')).map((when) => when.textContent.trim()))();
    JS);

    expect($when)->toBe(['5 minutes ago', 'just now', '3 weeks ago', '7 years ago'])
        ->and($page->script("document.querySelectorAll('[data-proposal-receipt-head]').length"))->toBe(0);
});

it('marks a left-out field in the disclosure of an update', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'left out field', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [message('m1', [
            step('pa-1', 'approved', 'opportunity', 'update', 'Update opportunity "Renewal"', {
                outcome: 'applied',
                excluded: ['name'],
                record: { id: 'o1', type: 'opportunity', label: 'Renewal', url: '/z' },
                fields: [{ label: 'Name', code: 'name', old: 'Renewal', new: 'Renewal 2027' }, { label: 'Amount', code: 'amount', old: '1', new: '2' }],
            }),
        ]), message('m2', [
            step('pa-2', 'approved', 'task', 'create', 'Create task "Brief Kite"', {
                outcome: 'applied',
                record: { id: 't1', type: 'task', label: 'Brief Kite', url: '/tasks/1' },
                fields: [
                    { label: 'Title', value: 'Brief Kite' },
                    { label: 'Description', code: 'description', attribute_icon: 'lucide-text-align-start', value: 'Walk the buyer through the pallet count, the dock schedule and the Q4 lane rates before Friday, then confirm who signs the order form on their side and when legal expects the redlines back from procurement, so the renewal call has nothing open.' },
                ],
            }),
        ])]
    JS));

    expect(receiptLineTexts($page))->toBe(['Updated | Renewal | Amount 1 → 2 · Name left out', 'Created | Brief Kite']);

    $page->script("document.querySelector('[data-proposal-row]').click()");

    $rows = $page->script(<<<'JS'
        (() => Array.from(document.querySelector('[data-proposal-details]').querySelectorAll('[data-proposal-field-row]')).map((row) => [row.dataset.leftOut, row.textContent.includes('left out')]))();
    JS);

    expect($rows)->toBe([['true', true], ['false', false]]);

    $measureLongValue = <<<'JS'
        (() => {
            const row = document.querySelectorAll('[data-proposal-details]')[1].querySelector('[data-proposal-field-row]');
            const label = Array.from(row.querySelectorAll('span, p')).find((el) => el.textContent.trim() === 'Description');
            const value = Array.from(row.querySelectorAll('span')).find((el) => el.children.length === 0 && el.textContent.startsWith('Walk the buyer'));
            const more = Array.from(row.querySelectorAll('button')).find((button) => button.innerText.trim() === 'more');

            return {
                label: label.offsetWidth > 1,
                lines: Math.round(value.getBoundingClientRect().height / parseFloat(getComputedStyle(value).lineHeight)),
                more: more !== undefined,
            };
        })();
    JS;

    $page->script("document.querySelectorAll('[data-proposal-row]')[1].click()");

    expect($page->wait(0.4)->script($measureLongValue))->toBe(['label' => true, 'lines' => 2, 'more' => true]);

    $page->script("Array.from(document.querySelectorAll('[data-proposal-details]')[1].querySelectorAll('button')).find((button) => button.innerText.trim() === 'more').click()");

    expect($page->wait(0.2)->script($measureLongValue)['lines'])->toBeGreaterThan(2);
});

it('labels an opened batch like the pending card: by code, and by icon only where it is unique', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'batch labels', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [message('m1', [step('pa-1', 'approved', 'task', 'create', 'Create 2 tasks', {
            outcome: 'applied',
            items: ['Call Kite', 'Email Kite'].map((name, index) => ({
                name,
                summary: 'Create task "' + name + '"',
                fields: [
                    { label: 'Title', value: name },
                    { label: 'Due Date', code: 'due_date', attribute_icon: 'lucide-calendar', value: 'Jan 8, 2027' },
                    { label: 'Reminder', code: 'reminder', attribute_icon: 'lucide-calendar', value: index === 0 ? 'Jan 7' : 'Jan 6' },
                    { label: 'Assignee', code: 'assignees', attribute_icon: 'lucide-user', value: index === 0 ? 'Sam Hill' : 'Lena Ward', keeps_label: true },
                    { label: 'Stage', code: 'stage', type: 'badges', attribute_icon: 'lucide-list', value: 'Won', values: ['Won'], keeps_label: true },
                    { label: 'Stage', code: 'deal_stage', attribute_icon: 'lucide-circle-dot', value: index === 0 ? 'Early' : 'Late' },
                ],
            })),
            itemResults: { 0: { status: 'approved', record: { url: '/tasks/1' } }, 1: { status: 'approved', record: { url: '/tasks/2' } } },
        })])]
    JS));

    $page->script("document.querySelector('[data-proposal-row]').click()");

    $rows = $page->script(<<<'JS'
        (() => {
            const read = (row) => row.textContent.replace(/\s+/g, ' ').trim() + (row.querySelector('.sr-only') ? ' [icon]' : '');

            return {
                shared: Array.from(document.querySelectorAll('[data-proposal-shared-values] [data-proposal-field-row]'), read),
                first: Array.from(document.querySelector('[data-proposal-item]').querySelectorAll('[data-proposal-field-row]'), read),
            };
        })();
    JS);

    expect($rows)->toBe([
        'shared' => ['Due Date Jan 8, 2027', 'Stage Won'],
        'first' => ['Reminder Jan 7', 'Assignee Sam Hill', 'Stage Early [icon]'],
    ]);
});

it('settles a proposal that lapses or is replaced while open, with the outcome the server would give', function (): void {
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $conversationId = (string) Str::uuid7();
    ChatBrowser::seedConversation($user, $workspace->getKey(), 'local settle', $conversationId);

    $page = ChatBrowser::logIn($user, $workspace->slug, $conversationId)
        ->assertSourceHas('placeholder="Ask anything..."');

    $page->script(seedReceiptMessages(<<<'JS'
        [message('m1', [Object.assign(step('pa-1', 'pending', 'company', 'create', 'Create company "Acme"', 'Acme'), { expires_at: new Date(Date.now() - 1000).toISOString() })])]
    JS));

    $resolveInterface = ChatBrowser::resolveInterface();

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            data.sweepLapsedProposals();

            return true;
        })();
    JS);

    expect(receiptLineTexts($page))->toBe(['Expired | Create company "Acme"']);

    $page->assertVisible('[data-propose-again]');

    expect($page->script('Math.round(document.querySelector("[data-propose-again]").getBoundingClientRect().height)'))->toBeGreaterThanOrEqual(32);

    $page->script(seedReceiptMessages(<<<'JS'
        [message('m1', [step('pa-2', 'pending', 'task', 'create', 'Create task "Call Jane"')])]
    JS));

    $page->script(<<<JS
        (() => {
            {$resolveInterface}

            data.markPendingActionsSuperseded();

            return true;
        })();
    JS);

    expect(receiptLineTexts($page))->toBe(['Replaced | Create task "Call Jane"']);

    $page->assertMissing('[data-propose-again]');
});
