<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Ai\Tools\Request;
use Relaticle\Chat\Actions\ApplySequenceChange;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\Tools\SequenceDisplay;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Tools\Sequences\ListSequencesTool;
use Relaticle\Chat\Tools\Sequences\PublishSequenceTool;
use Relaticle\Chat\Tools\Sequences\SaveSequenceTool;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Http\Controllers\EnrollmentController;
use Relaticle\Sequences\Http\Controllers\SequenceController;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\SequencesQuery;
use Tests\Helpers\ProposalCardFixture;

mutates(SequenceOperation::class, SequenceController::class, EnrollmentController::class, HandleSequence::class, SequencesQuery::class, SequenceLinks::class, ApplySequenceChange::class, SequenceDisplay::class);

beforeEach(function (): void {
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    $this->draft = ['name' => 'Renewal follow-up', 'revision' => 0, 'steps' => [
        ['kind' => 'email', 'title' => 'Send pricing'],
        ['kind' => 'call', 'title' => 'Discuss pricing', 'gap' => 2],
        ['kind' => 'email', 'title' => 'Final reminder', 'gap' => 2],
    ]];
    $this->publish = function (User $user, array $draft): array {
        $handler = resolve(HandleSequence::class);
        $saved = $handler->execute($user, SequenceOperation::SAVE, ['records' => [$draft]])['data'][0];

        return $handler->execute($user, SequenceOperation::PUBLISH, ['records' => [['sequence_id' => $saved['id'], 'revision' => $saved['revision'], 'accept_starts' => true]]])['data'][0];
    };
    $this->previewRecord = fn (User $user, string $sequenceId, Model $source): array => resolve(SequencesQuery::class)->read($user, SequenceOperation::PREVIEW, [
        'records' => [['sequence_id' => $sequenceId, 'source_type' => $source->getMorphClass(), 'source_id' => $source->getKey()]],
    ])['data'][0]['record'];
    $this->enroll = fn (User $user, string $sequenceId, Model $source): array => resolve(HandleSequence::class)->execute($user, SequenceOperation::ENROLL, [
        'records' => [[...($this->previewRecord)($user, $sequenceId, $source), 'request_id' => (string) Str::ulid()]],
    ])['data'][0];
    $this->read = fn (string $tool, array $input): array => json_decode(
        resolve("Relaticle\\Chat\\Tools\\Sequences\\{$tool}Tool")->handle(new Request($input)), true, flags: JSON_THROW_ON_ERROR,
    );
    $this->propose = fn (string $tool, array ...$records): array => json_decode(
        resolve("Relaticle\\Chat\\Tools\\Sequences\\{$tool}Tool")->setTurnId((string) Str::ulid())->handle(new Request(['records' => $records])), true, flags: JSON_THROW_ON_ERROR,
    );
    $this->approve = function (array $proposal): PendingAction {
        expect($proposal)->toHaveKey('pending_action_id');
        livewire(ProposalCard::class)->call('setActive', $proposal['pending_action_id'])->call('createCurrent');

        return PendingAction::findOrFail($proposal['pending_action_id']);
    };
    $this->send = function (string $surface, string $tool, array $record): array {
        if ($surface === 'mcp') {
            return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => Str::kebab($tool).'-tool', 'arguments' => ['records' => [$record]]],
            ])->assertOk()->json('result');
        }
        [$method, $path] = match ($tool) {
            'SaveSequence' => ['POST', ''], 'PublishSequence' => ['POST', '/publish'], 'EnrollRecords' => ['POST', '/enroll'], 'UpdateSequenceRun' => ['PATCH', '/runs'],
        };
        $response = $this->json($method, '/api/v1/sequences'.$path, ['records' => [$record]]);

        return $response->status() === 403 ? ['isError' => true] : ['structuredContent' => $response->assertOk()->json()];
    };
});

it('runs the same three reminders through all four surfaces', function (string $surface): void {
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $this->assertDatabaseCount('connected_accounts', 0);
    if (in_array($surface, ['panel', 'chat'], true)) {
        $this->actingAs($this->user);
        Filament::setTenant($this->workspace);
    } else {
        $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    }

    $call = function (string $tool, array $input) use ($surface): array {
        if ($surface === 'rest') {
            [$method, $path] = match ($tool) {
                'SaveSequence' => ['POST', ''], 'PublishSequence' => ['POST', '/publish'],
                'PreviewEnrollment' => ['POST', '/preview'], 'EnrollRecords' => ['POST', '/enroll'],
                'ListSequenceRuns' => ['GET', '/runs?'.http_build_query($input)], 'UpdateSequenceRun' => ['PATCH', '/runs'],
            };

            return $this->json($method, '/api/v1/sequences'.$path, $method === 'GET' ? [] : $input)->assertOk()->json('data.0');
        }
        if ($surface === 'mcp') {
            return $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => Str::kebab($tool).'-tool', 'arguments' => $input],
            ])->assertOk()->assertJsonMissingPath('error')->assertJsonStructure(['result' => ['structuredContent' => ['data']]])->json('result.structuredContent.data.0');
        }

        $result = json_decode(resolve("Relaticle\\Chat\\Tools\\Sequences\\{$tool}Tool")->handle(new Request($input)), true, flags: JSON_THROW_ON_ERROR);
        expect($result)->not->toHaveKey('error');
        if (isset($result['pending_action_id'])) {
            $pending = PendingAction::findOrFail($result['pending_action_id']);
            livewire(ProposalCard::class)->call('setActive', $pending->id)->call('createCurrent')->assertHasNoErrors();
            expect($pending->refresh()->status)->toBe(PendingActionStatus::Approved);

            return $pending->result_data;
        }
        expect($result['display_block']['rows'][0]['url'])->toContain('/sequences/');

        return $result['data'][0];
    };

    if ($surface === 'panel') {
        livewire(Sequences::class)->call('openDraft')->set('name', $this->draft['name'])->call('saveDraft')->assertHasNoErrors();
        $editor = livewire(SequenceEditor::class, ['sequenceId' => Sequence::sole()->id]);
        foreach ($this->draft['steps'] as $i => $step) {
            $editor->call('addStep', $step['kind'], $i)->set('steps.'.$editor->get('order')[$i].'.title', $step['title']);
        }
        $editor->call('publish')->call('toggleEnabled')->assertHasNoErrors();
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])->call('start')->assertHasNoErrors();
    } else {
        $saved = $call('SaveSequence', ['records' => [$this->draft]]);
        $call('PublishSequence', ['records' => [['sequence_id' => $saved['id'], 'revision' => 1, 'accept_starts' => true]]]);
        $preview = $call('PreviewEnrollment', ['records' => [['sequence_id' => $saved['id'], 'source_type' => 'opportunity', 'source_id' => $opportunity->id]]]);
        expect($preview['disposition'])->toBe('start');
        $call('EnrollRecords', ['records' => [$preview['record'] + ['request_id' => 'enroll-renewal']]]);
    }

    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travelTo('2027-01-06 10:00:00');
    foreach (['sent' => '2027-01-04T09:00:00Z', 'reached' => '2027-01-06T10:00:00Z'] as $outcome => $date) {
        if ($surface === 'panel') {
            livewire(StepControls::class, ['enrollmentId' => Enrollment::sole()->id])->set('date', substr($date, 0, 16))->call('apply', $outcome)->assertHasNoErrors();
        } else {
            $run = $call('ListSequenceRuns', ['due' => $outcome === 'sent' ? 'overdue' : 'today']);
            expect($run['url'])->toContain('enrollment='.$run['id']);
            $call('UpdateSequenceRun', ['records' => [[
                'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'],
                'command' => $outcome, 'at' => $date, 'request_id' => $outcome,
            ]]]);
        }
        $this->artisan('sequences:run-due')->assertSuccessful();
    }
    $this->travelTo('2027-01-08 17:00:00');
    Notification::fake();
    $this->artisan('sequences:run-due')->assertSuccessful();
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $fridayTasks = Task::where('title', 'Final reminder')->count();
    $fridayNotices = count(Notification::sentNotifications());
    $outbound = DB::table('emails')->count();
    expect([$fridayTasks, $fridayNotices, $outbound])->toBe([0, 0, 0]);
    expect(Task::orderBy('id')->pluck('title')->all())->toBe(['Send pricing', 'Discuss pricing']);
    $run = Enrollment::sole()->run;
    expect($run->state)->toBe('reached')->and($run->events()->where('reason', 'reached')->count())->toBe(1);
})->with(['rest', 'mcp', 'chat', 'panel']);

it('chains publication only to its own draft and leaves rejected work untouched', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    [$conversation, $turn] = ProposalCardFixture::startPlan($this->user);
    $save = resolve(SaveSequenceTool::class)->setConversationId($conversation)->setTurnId($turn);
    $publish = resolve(PublishSequenceTool::class)->setConversationId($conversation)->setTurnId($turn);
    $proposal = json_decode($save->handle(new Request(['records' => [$this->draft]])), true);
    $id = $proposal['pending_action_id'];
    $input = new Request(['records' => [['sequence_id' => PlanReference::to($id), 'revision' => 1, 'accept_starts' => true]]]);
    expect(json_decode($publish->setTurnId((string) Str::ulid())->handle($input), true))->toHaveKey('error');
    $publish->setTurnId($turn)->handle($input);
    expect(Sequence::count())->toBe(0)->and(PendingAction::count())->toBe(2);
    livewire(ProposalCard::class)->call('setActive', $id)->assertSee('Discuss pricing')->assertSee('Renewal follow-up')
        ->call('approveAll')->call('approveAll')->assertHasNoErrors();
    expect(Sequence::sole()->enabled)->toBeTrue();
    $rejected = json_decode($save->setTurnId((string) Str::ulid())->handle(new Request(['records' => [$this->draft]])), true);
    livewire(ProposalCard::class)->call('setActive', $rejected['pending_action_id'])->call('discardCurrent');
    expect(Sequence::count())->toBe(1)->and(PendingAction::find($rejected['pending_action_id'])->status)->toBe(PendingActionStatus::Rejected);
});

it('creates no work when a proposal is approved twice or after the approver lost the role', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->getKey(), 'timezone' => 'UTC']);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $this->actingAs($member);
    Filament::setTenant($this->workspace);
    $propose = fn (string $name): string => json_decode(
        resolve(SaveSequenceTool::class)->setTurnId((string) Str::ulid())->handle(new Request(['records' => [[...$this->draft, 'name' => $name]]])),
        true,
        flags: JSON_THROW_ON_ERROR,
    )['pending_action_id'];

    $first = $propose('Renewal follow-up');
    livewire(ProposalCard::class)->call('setActive', $first)->call('createCurrent')->call('setActive', $first)->call('createCurrent');
    expect(Sequence::count())->toBe(1)->and(Sequence::sole()->revision)->toBe(1);

    $second = $propose('Expansion follow-up');
    $this->workspace->users()->updateExistingPivot($member, ['role' => WorkspaceRole::Viewer->value]);
    livewire(ProposalCard::class)->call('setActive', $second)->call('createCurrent');
    expect(Sequence::count())->toBe(1)->and(PendingAction::findOrFail($second)->status)->not->toBe(PendingActionStatus::Approved);
});

it('answers each record of a batch on its own and refuses a call or a task that runs without a person', function (string $surface, string $kind, string $mode): void {
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    $records = [$this->draft, ['name' => 'Automatic', 'revision' => 0, 'steps' => [['kind' => $kind, 'title' => 'Discuss pricing', 'mode' => $mode]]]];

    $rows = $surface === 'rest'
        ? $this->postJson('/api/v1/sequences', ['records' => $records])->assertOk()->json('data')
        : $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'save-sequence-tool', 'arguments' => ['records' => $records]],
        ])->assertOk()->json('result.structuredContent.data');

    resolve(CurrentWorkspace::class)->set($this->workspace);
    expect($rows)->toHaveCount(2)
        ->and($rows[0]['id'])->toBe(Sequence::sole()->id)
        ->and($rows[0]['url'])->toContain('/sequences/')
        ->and($rows[1])->toHaveKey('error')->not->toHaveKey('id');
})->with(['rest', 'mcp'])->with([['call', 'automatic'], ['task', 'draft'], ['email', 'scheduled']]);

it('saves and publishes a step that runs without a person on every surface and only points to the review in the app', function (string $surface): void {
    if ($surface === 'chat') {
        $this->actingAs($this->user);
        Filament::setTenant($this->workspace);
    }
    $call = sequenceSurface($this, $this->user, $surface);
    $card = [__('sequences::authority.card')];
    $steps = [
        ['kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your offer', 'body' => 'Hello'],
        ['kind' => 'email', 'title' => 'Prepare the reminder', 'mode' => 'draft', 'subject' => 'A reminder', 'body' => 'Hello again', 'gap' => 2],
        ['kind' => 'call', 'title' => 'Discuss the offer', 'gap' => 2],
    ];

    $saved = $call('SaveSequence', ['records' => [['name' => 'Automatic offer', 'revision' => 0, 'steps' => $steps]]], $card);
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $sequence = Sequence::sole();
    $published = $call('PublishSequence', ['records' => [['sequence_id' => $sequence->id, 'revision' => 1, 'accept_starts' => true]]], $card);
    $read = $call('GetSequence', ['sequence_id' => $sequence->id]);

    $link = "/sequences/{$sequence->id}?tab=settings";
    expect($read)->automation->toBe('inactive')
        ->automation_note->toBe(__('sequences::authority.agent_inactive'))
        ->review_url->toEndWith($link)
        ->and(array_column($read['published']['steps'], 'mode'))->toBe(['automatic', 'draft', 'reminder']);
    if ($surface !== 'chat') {
        expect($saved)->automation->toBe('draft')->automation_note->toBe(__('sequences::authority.agent_draft'))->review_url->toEndWith($link)
            ->and($published)->automation->toBe('inactive')->automation_note->toBe(__('sequences::authority.agent_inactive'))->review_url->toEndWith($link);
    }
    if ($surface === 'mcp') {
        $tools = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => ['per_page' => 200]])->assertOk()->json('result.tools.*.name');
        expect($tools)->toContain('publish-sequence-tool')
            ->and(array_values(preg_grep('/activat|consent|revok|approv/', $tools)))->toBe([]);
    }
    expect(DB::table('sequence_plan_approvals')->count())->toBe(0)
        ->and(DB::table('sequence_mailbox_consents')->count())->toBe(0);
})->with(['rest', 'mcp', 'chat']);

it('refuses a token without the ability and a sequence of another workspace', function (): void {
    $stranger = User::factory()->withWorkspace()->create();
    $this->actingAs($stranger);
    $foreign = resolve(SaveSequence::class)->execute($stranger, null, ['name' => 'Private plan'], 0);
    auth()->forgetGuards();

    $this->withToken($this->user->createToken('Read only', ['read'])->plainTextToken);
    $this->postJson('/api/v1/sequences', ['records' => [$this->draft]])->assertForbidden();
    $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => 'save-sequence-tool', 'arguments' => ['records' => [$this->draft]]],
    ])->assertOk()->assertJsonPath('result.isError', true);
    $this->getJson("/api/v1/sequences/{$foreign->id}")->assertNotFound();
    $this->getJson('/api/v1/sequences')->assertOk()->assertJsonCount(0, 'data');

    auth()->forgetGuards();
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    $row = $this->postJson('/api/v1/sequences/publish', ['records' => [['sequence_id' => $foreign->id, 'revision' => 1]]])->assertOk()->json('data.0');
    expect($row)->toHaveKey('error')
        ->and(Sequence::withoutGlobalScopes()->sole()->published_version_id)->toBeNull();
});

it('applies the current role to a token and links a sequence only for a member who may open it', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);
    $list = fn (array $input): array => json_decode(resolve(ListSequencesTool::class)->handle(new Request($input)), true, flags: JSON_THROW_ON_ERROR);
    expect($list(['lookup' => true]))->not->toHaveKey('display_block')
        ->and($list([])['display_block']['rows'][0]['url'])->toContain('/sequences/');

    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($viewer);
    $shown = $list([]);
    expect($shown['data'][0]['url'])->toBeNull()->and($shown['display_block']['rows'][0])->not->toHaveKey('url');

    auth()->forgetGuards();
    $this->withToken($viewer->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    $row = $this->postJson('/api/v1/sequences', ['records' => [[...$this->draft, 'name' => 'Expansion follow-up']]])->assertOk()->json('data.0');
    expect($row)->toHaveKey('error')->and(Sequence::withoutGlobalScopes()->count())->toBe(1);
});

it('starts each record the assistant enrolls in its own turn', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);

    foreach (Opportunity::factory()->for($this->workspace)->count(2)->create() as $opportunity) {
        $record = ($this->read)('PreviewEnrollment', ['lookup' => true, 'records' => [
            ['sequence_id' => $sequence['id'], 'source_type' => 'opportunity', 'source_id' => $opportunity->id],
        ]])['data'][0]['record'];
        $proposal = ($this->propose)('EnrollRecords', [...$record, 'request_id' => 'enroll-1']);
        expect(($this->approve)($proposal)->status)->toBe(PendingActionStatus::Approved);
    }

    expect(Enrollment::count())->toBe(2);
});

it('pauses a run again after the assistant paused and resumed it', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $run = ($this->enroll)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());

    foreach ([['paused', 'pause-1'], ['resumed', 'resume-1'], ['paused', 'pause-1']] as [$command, $request]) {
        $run = ($this->read)('ListSequenceRuns', ['lookup' => true, 'enrollment_id' => $run['id']])['data'][0];
        $proposal = ($this->propose)('UpdateSequenceRun', [
            'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => $command, 'request_id' => $request,
            ...($command === 'paused' ? ['reason' => 'Customer is away'] : ['at' => '2027-01-05T10:00:00Z']),
        ]);
        expect(($this->approve)($proposal)->status)->toBe(PendingActionStatus::Approved);
    }

    expect(Enrollment::sole()->run->state)->toBe('paused');
});

it('shows on the card the wording, wait and recipient an assistant enrollment writes', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $company = Company::factory()->for($this->workspace)->create();
    $person = People::factory()->for($this->workspace)->create(['company_id' => $company->id, 'name' => 'Dana Whitfield']);
    $call = Sequence::sole()->publishedVersion->definition->steps[1];

    $record = ($this->read)('PreviewEnrollment', ['lookup' => true, 'records' => [[
        'sequence_id' => $sequence['id'], 'source_type' => 'company', 'source_id' => $company->id, 'recipient_id' => $person->id,
        'overrides' => [$call->id => ['title' => 'Call about the quote', 'gap' => 5]],
    ]]])['data'][0]['record'];
    $proposal = ($this->propose)('EnrollRecords', [...$record, 'request_id' => 'enroll-1']);

    expect($proposal)->toHaveKey('pending_action_id');
    livewire(ProposalCard::class)->call('setActive', $proposal['pending_action_id'])
        ->assertSee('Call about the quote')
        ->assertSee(__('sequences::editor.wait').' 5 '.__('sequences::editor.calendar'))
        ->assertSee('Dana Whitfield');

    $save = ($this->propose)('SaveSequence', ['name' => 'Expansion follow-up', 'revision' => 0, 'steps' => [
        ['kind' => 'call', 'title' => 'Call the buyer', 'notes' => 'Mention the renewal discount', 'policy' => 'required', 'assignee_id' => $this->user->id],
    ]]);
    livewire(ProposalCard::class)->call('setActive', $save['pending_action_id'])
        ->assertSee('Mention the renewal discount')
        ->assertSee(__('sequences::editor.policy').': '.__('sequences::editor.required'))
        ->assertSee(__('sequences::editor.assignee').': '.$this->user->name);
});

it('starts an assistant enrollment on the dates its card showed', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $record = ($this->read)('PreviewEnrollment', ['lookup' => true, 'records' => [
        ['sequence_id' => $sequence['id'], 'source_type' => 'opportunity', 'source_id' => $opportunity->id],
    ]])['data'][0]['record'];

    $this->travelTo('2027-01-04 11:00:00');
    $proposal = ($this->propose)('EnrollRecords', [...$record, 'approval' => str_repeat('0', 64), 'request_id' => 'enroll-1']);
    expect($proposal)->toHaveKey('pending_action_id');
    livewire(ProposalCard::class)->call('setActive', $proposal['pending_action_id'])->assertSee('4 Jan 2027 09:00');

    $this->travelTo('2027-01-04 13:00:00');
    expect(($this->approve)($proposal)->status)->toBe(PendingActionStatus::Approved)
        ->and(Enrollment::sole()->run->steps->min('planned_at')->toDateTimeString())->toBe('2027-01-04 09:00:00');
});

it('stops new enrollments without publishing draft edits', function (string $surface): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $edited = resolve(HandleSequence::class)->execute($this->user, SequenceOperation::SAVE, ['records' => [[
        ...$this->draft, 'sequence_id' => $sequence['id'], 'revision' => $sequence['revision'],
        'steps' => [...$this->draft['steps'], ['kind' => 'task', 'title' => 'Unreviewed step']],
    ]]])['data'][0];
    $record = ['sequence_id' => $sequence['id'], 'revision' => $edited['revision'], 'publish' => false, 'accept_starts' => false];

    if ($surface === 'chat') {
        $pending = ($this->approve)(($this->propose)('PublishSequence', $record));
        expect($pending->status)->toBe(PendingActionStatus::Approved)->and($pending->entity_type)->toBe(ProposalEntity::SequenceDisabling);
    } else {
        auth()->forgetGuards();
        $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
        expect(($this->send)($surface, 'PublishSequence', $record)['structuredContent']['data'][0])->not->toHaveKey('error');
    }

    resolve(CurrentWorkspace::class)->set($this->workspace);
    $stored = Sequence::sole();
    expect($stored->enabled)->toBeFalse()
        ->and($stored->publishedVersion->ordinal)->toBe(1)
        ->and($stored->hasUnpublishedChanges())->toBeTrue();
})->with(['rest', 'mcp', 'chat']);

it('proposes no run update the assistant can tell will fail', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $run = ($this->enroll)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());
    $update = fn (array $change): array => ($this->propose)('UpdateSequenceRun', [
        'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'request_id' => 'update-1', ...$change,
    ]);

    expect($update(['command' => 'reassigned', 'assignee_id' => User::factory()->create()->id]))->toHaveKey('error')
        ->and($update(['command' => 'resumed', 'at' => '2027-01-05T10:00:00Z']))->toHaveKey('error');

    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->getKey(), 'timezone' => 'UTC']);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($viewer);

    $record = ($this->previewRecord)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());
    expect($update(['command' => 'paused', 'reason' => 'Customer is away']))->toHaveKey('error')
        ->and(($this->propose)('EnrollRecords', $record))->toHaveKey('error')
        ->and(PendingAction::count())->toBe(0);
});

it('refuses a run, a version and a record of another workspace', function (string $surface): void {
    $stranger = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->actingAs($stranger);
    $foreign = ($this->publish)($stranger, $this->draft);
    $foreignRecord = Opportunity::factory()->for($stranger->currentWorkspace)->create();
    $foreignRun = ($this->enroll)($stranger, $foreign['id'], $foreignRecord);
    $foreignPerson = People::factory()->for($stranger->currentWorkspace)->create();
    auth()->forgetGuards();
    $this->actingAs($this->user);
    $own = ($this->publish)($this->user, $this->draft);
    $record = ($this->previewRecord)($this->user, $own['id'], Opportunity::factory()->for($this->workspace)->create());
    auth()->forgetGuards();
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    $row = fn (string $tool, array $input): array => ($this->send)($surface, $tool, $input)['structuredContent']['data'][0];

    expect($row('EnrollRecords', [...$record, 'version_id' => $foreign['version_id'], 'request_id' => 'version']))->toHaveKey('error')
        ->and($row('EnrollRecords', [...$record, 'source_id' => $foreignRecord->id, 'request_id' => 'source']))->not->toHaveKey('id')
        ->and($row('EnrollRecords', [...$record, 'owner_id' => $stranger->id, 'request_id' => 'owner']))->not->toHaveKey('id')
        ->and($row('EnrollRecords', [...$record, 'recipient_id' => $foreignPerson->id, 'request_id' => 'recipient']))->not->toHaveKey('id')
        ->and($row('EnrollRecords', [...$record, 'restart_after' => $foreignRun['id'], 'request_id' => 'restart']))->not->toHaveKey('id')
        ->and($row('EnrollRecords', [...$record, 'preview_at' => now()->addMinutes(2)->getTimestamp(), 'request_id' => 'future']))->toHaveKey('error')
        ->and($row('UpdateSequenceRun', [
            'enrollment_id' => $foreignRun['id'], 'step_id' => $foreignRun['step_id'], 'revision' => $foreignRun['revision'],
            'command' => 'stopped', 'reason' => 'Not ours', 'request_id' => 'run',
        ]))->toHaveKey('error');

    $stored = Enrollment::withoutGlobalScopes()->sole();
    expect($stored->id)->toBe($foreignRun['id'])->and($stored->ended_at)->toBeNull();
})->with(['rest', 'mcp']);

it('refuses each write to a token without its ability', function (string $surface): void {
    $this->actingAs($this->user);
    $sequence = ($this->publish)($this->user, $this->draft);
    $opportunity = Opportunity::factory()->for($this->workspace)->create();
    $record = ($this->previewRecord)($this->user, $sequence['id'], $opportunity);
    $run = ($this->enroll)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());
    auth()->forgetGuards();

    $this->withToken($this->user->createToken('No update', ['read', 'create'])->plainTextToken);
    expect(($this->send)($surface, 'SaveSequence', [...$this->draft, 'name' => 'Expansion follow-up']))->toHaveKey('isError')
        ->and(($this->send)($surface, 'PublishSequence', ['sequence_id' => $sequence['id'], 'revision' => $sequence['revision'], 'accept_starts' => false]))->toHaveKey('isError')
        ->and(($this->send)($surface, 'UpdateSequenceRun', [
            'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'],
            'command' => 'stopped', 'reason' => 'No longer needed', 'request_id' => 'stop',
        ]))->toHaveKey('isError');

    auth()->forgetGuards();
    $this->withToken($this->user->createToken('No create', ['read', 'update'])->plainTextToken);
    expect(($this->send)($surface, 'EnrollRecords', [...$record, 'request_id' => 'enroll']))->toHaveKey('isError');

    resolve(CurrentWorkspace::class)->set($this->workspace);
    expect(Sequence::sole()->enabled)->toBeTrue()
        ->and(Enrollment::count())->toBe(1)
        ->and(Enrollment::sole()->ended_at)->toBeNull();
})->with(['rest', 'mcp']);

it('proposes nothing for a run, a version and a record of another workspace', function (): void {
    $stranger = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->actingAs($stranger);
    $foreign = ($this->publish)($stranger, $this->draft);
    $foreignRecord = Opportunity::factory()->for($stranger->currentWorkspace)->create();
    $foreignRun = ($this->enroll)($stranger, $foreign['id'], $foreignRecord);
    auth()->forgetGuards();
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $own = ($this->publish)($this->user, $this->draft);
    $record = ($this->previewRecord)($this->user, $own['id'], Opportunity::factory()->for($this->workspace)->create());

    expect(($this->propose)('EnrollRecords', [...$record, 'version_id' => $foreign['version_id']]))->toHaveKey('error')
        ->and(($this->propose)('EnrollRecords', [...$record, 'source_id' => $foreignRecord->id]))->toHaveKey('error')
        ->and(($this->propose)('EnrollRecords', [...$record, 'sequence_id' => $foreign['id']]))->toHaveKey('error')
        ->and(($this->propose)('UpdateSequenceRun', [
            'enrollment_id' => $foreignRun['id'], 'step_id' => $foreignRun['step_id'], 'revision' => $foreignRun['revision'],
            'command' => 'stopped', 'reason' => 'Not ours',
        ]))->toHaveKey('error')
        ->and(PendingAction::count())->toBe(0);
});

it('checks the role and the revision on a toggle that changes nothing', function (string $surface): void {
    $this->actingAs($this->user);
    $sequence = ($this->publish)($this->user, $this->draft);
    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $refused = function (int $revision) use ($surface, $sequence): bool {
        $result = ($this->send)($surface, 'PublishSequence', ['sequence_id' => $sequence['id'], 'revision' => $revision, 'publish' => false, 'accept_starts' => true]);

        return ($result['isError'] ?? false) || isset($result['structuredContent']['data'][0]['error']);
    };

    auth()->forgetGuards();
    $this->withToken($viewer->createToken('Sequences', ['read', 'update'])->plainTextToken);
    expect($refused($sequence['revision']))->toBeTrue();

    auth()->forgetGuards();
    $this->withToken($this->user->createToken('Sequences', ['read', 'update'])->plainTextToken);
    expect($refused(999))->toBeTrue()
        ->and($refused($sequence['revision']))->toBeFalse();

    resolve(CurrentWorkspace::class)->set($this->workspace);
    expect(Sequence::sole()->revision)->toBe($sequence['revision']);
})->with(['rest', 'mcp']);

it('proposes a record once when the assistant repeats it in one call', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $record = ($this->previewRecord)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());
    $proposal = ($this->propose)('EnrollRecords', $record, $record);

    expect($proposal['skipped_records'] ?? [])->toHaveCount(1)
        ->and(($this->approve)($proposal)->action_data)->not->toHaveKey('_batch')
        ->and(Enrollment::count())->toBe(1);
});
