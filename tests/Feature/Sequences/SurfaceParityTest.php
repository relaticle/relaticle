<?php

declare(strict_types=1);

use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Mcp\Schema\SequenceSchema;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Endpoint;
use Knuckles\Scribe\Attributes\Response;
use Laravel\Ai\Tools\Request;
use Livewire\Features\SupportTesting\Testable;
use Relaticle\Chat\Actions\ApplySequenceChange;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Jobs\ProcessChatMessage;
use Relaticle\Chat\Livewire\Chat\ProposalCard;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\Tools\SequenceDisplay;
use Relaticle\Chat\Support\PlanReference;
use Relaticle\Chat\Tools\Sequences\ListSequencesTool;
use Relaticle\Chat\Tools\Sequences\PublishSequenceTool;
use Relaticle\Chat\Tools\Sequences\SaveSequenceTool;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Jobs\SendEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\Sequences\Actions\ActivatePlan;
use Relaticle\Sequences\Actions\ApproveMessage;
use Relaticle\Sequences\Actions\ConfirmRecordChange;
use Relaticle\Sequences\Actions\ConsentToMailbox;
use Relaticle\Sequences\Actions\EditMessage;
use Relaticle\Sequences\Actions\HandleSequence;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Actions\SwitchTrigger;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Trigger;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Filament\SequenceLinks;
use Relaticle\Sequences\Http\Controllers\EnrollmentController;
use Relaticle\Sequences\Http\Controllers\SequenceController;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMessage;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\RunRefusalQuery;
use Relaticle\Sequences\Queries\SequenceReportQuery;
use Relaticle\Sequences\Queries\SequencesQuery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Helpers\ProposalCardFixture;

mutates(SequenceOperation::class, SequenceController::class, EnrollmentController::class, HandleSequence::class, SequencesQuery::class, SequenceLinks::class, ApplySequenceChange::class, SequenceDisplay::class, RunRefusalQuery::class);

beforeEach(function (): void {
    Bus::fake([ProcessChatMessage::class]);
    $this->travelTo('2027-01-04 09:00:00');
    $this->user = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->workspace = $this->user->currentWorkspace;
    $this->draft = ['name' => 'Renewal follow-up', 'revision' => 0, 'steps' => [
        ['kind' => 'email', 'title' => 'Send pricing'],
        ['kind' => 'task', 'title' => 'Discuss pricing', 'gap' => 2],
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

it('previews a person two rows share the way the rows enroll', function (): void {
    $this->actingAs($this->user);
    $sequence = ($this->publish)($this->user, $this->draft);
    $person = People::factory()->for($this->workspace)->create();
    $rows = Opportunity::factory()->for($this->workspace)->count(2)->create(['contact_id' => $person->id])
        ->map(static fn (Opportunity $deal): array => ['sequence_id' => $sequence['id'], 'source_type' => 'opportunity', 'source_id' => $deal->id, 'recipient_id' => $person->id]);

    $previews = resolve(SequencesQuery::class)->read($this->user, SequenceOperation::PREVIEW, ['records' => [$rows[0], ['sequence_id' => $sequence['id']], $rows[1]]])['data'];
    $started = resolve(HandleSequence::class)->execute($this->user, SequenceOperation::ENROLL, [
        'records' => array_map(static fn (int $index): array => [...$previews[$index]['record'], 'request_id' => (string) Str::ulid()], [0, 2]),
    ])['data'];

    expect($previews[1])->toHaveKey('errors.source_id')
        ->and([$previews[0]['disposition'], $previews[2]['disposition'], $previews[2]['overlap']])->toBe(['start', 'review', true])
        ->and(array_column($started, 'disposition'))->toBe(['started', 'pending']);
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
    foreach (['sent' => '2027-01-04T09:00:00Z', 'contacted' => '2027-01-06T10:00:00Z'] as $outcome => $date) {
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
    expect($run->state)->toBe('contacted')->and($run->events()->where('reason', 'contacted')->count())->toBe(1);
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

it('answers each record of a batch on its own and refuses a task that runs without a person', function (string $surface, string $kind, string $mode): void {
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
})->with(['rest', 'mcp'])->with([['task', 'automatic'], ['task', 'draft'], ['email', 'scheduled']]);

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
        ['kind' => 'task', 'title' => 'Discuss the offer', 'gap' => 2],
    ];

    $opensReview = fn (Testable $card): Testable => $card->assertDispatched('proposal:resolved', fn (string $event, array $params): bool => $params['decision'] === 'approved'
        && str_contains($params['record']['url'], '/sequences/') && str_ends_with($params['record']['url'], '?tab=settings'));

    $saved = $call('SaveSequence', ['records' => [['name' => 'Automatic offer', 'revision' => 0, 'steps' => $steps]]], $card, false, $opensReview);
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $sequence = Sequence::sole();
    $published = $call('PublishSequence', ['records' => [['sequence_id' => $sequence->id, 'revision' => 1, 'accept_starts' => true]]], $card, false, $opensReview);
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
    expect($list([])['display_block']['rows'][0]['url'])->toContain('/sequences/');
    Sequence::query()->update(['access' => SequenceAccess::None->value]);
    expect($list([])['data'])->toBe([]);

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

it('enrolls a recipient with one address and none chosen', function (string $surface): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $person = People::factory()->for($this->workspace)->create(['custom_attributes' => ['emails' => ['dana@northwind.test']]]);
    $call = sequenceSurface($this, $this->user, $surface);
    $source = ['sequence_id' => $sequence['id'], 'source_type' => 'people', 'source_id' => $person->id];

    expect($call('PreviewEnrollment', ['records' => [$source]])['record']['address'])->toBe('dana@northwind.test');

    $record = $call('PreviewEnrollment', ['records' => [[...$source, 'address' => '']]])['record'];
    $call('EnrollRecords', ['records' => [[...Arr::except($record, $surface === 'chat' ? ['approval'] : []), 'request_id' => 'enroll-1']]], $surface === 'chat' ? [__('sequences::enroll.address')] : []);

    resolve(CurrentWorkspace::class)->set($this->workspace);
    expect(Enrollment::sole()->only(['recipient_id', 'address']))->toBe(['recipient_id' => $person->id, 'address' => null]);
})->with(['rest', 'mcp', 'chat']);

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
        ->assertSee(Step::describeWait(5, 'calendar'))
        ->assertSee('Dana Whitfield');

    $save = ($this->propose)('SaveSequence', ['name' => 'Expansion follow-up', 'revision' => 0, 'steps' => [
        ['kind' => 'task', 'title' => 'Call the buyer', 'notes' => 'Mention the renewal discount', 'policy' => 'required', 'assignee_id' => $this->user->id],
    ]]);
    livewire(ProposalCard::class)->call('setActive', $save['pending_action_id'])
        ->assertSee('Mention the renewal discount')
        ->assertSee(__('sequences::editor.policy').': '.__('sequences::editor.required'))
        ->assertSee(__('sequences::editor.assignee').': '.$this->user->name);
});

it('keeps what an edit leaves out of a kept step and removes a step it leaves out', function (string $surface): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $saved = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send pricing', 'subject' => 'Your pricing', 'body' => '<p>Hello</p>', 'notes' => 'Attach the quote', 'gap' => 3, 'unit' => 'business'],
        ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Confirm pricing', 'notes' => 'Ask about the budget'],
        ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Close the file'],
    ]], 0);
    [$email, $call] = array_column($saved->draft->toArray()['steps'], null);

    sequenceSurface($this, $this->user, $surface)('SaveSequence', ['records' => [[
        'sequence_id' => $saved->id, 'name' => 'Renewal follow-up', 'revision' => $saved->revision, 'steps' => [
            ['id' => $call['id'], 'kind' => 'task', 'title' => 'Prepare the call'],
            ['id' => $email['id'], 'kind' => 'email', 'title' => 'Send pricing', 'subject' => '', 'gap' => 1],
        ],
    ]]]);

    resolve(CurrentWorkspace::class)->set($this->workspace);
    $steps = Sequence::sole()->draft->toArray()['steps'];
    expect(array_column($steps, 'id'))->toBe([$call['id'], $email['id']])
        ->and(Arr::only($steps[0], ['kind', 'title', 'notes']))->toEqualCanonicalizing(['kind' => 'task', 'title' => 'Prepare the call', 'notes' => ''])
        ->and($steps[1])->toEqual([...$email, 'subject' => '', 'gap' => 1]);
})->with(['rest', 'mcp', 'chat']);

it('shows only what an edit changes on its card, and proposes nothing when nothing changes', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    [$first, $second, $third] = [(string) Str::ulid(), (string) Str::ulid(), (string) Str::ulid()];
    $saved = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => $first, 'kind' => 'email', 'title' => 'Send pricing', 'body' => '<p>Hello {{recipient.first_name|there}}</p>'],
        ['id' => $second, 'kind' => 'task', 'title' => 'Discuss pricing', 'gap' => 2],
        ['id' => $third, 'kind' => 'task', 'title' => 'Close the file'],
    ]], 0);
    $edit = ['sequence_id' => $saved->id, 'name' => 'Renewal follow-up', 'revision' => $saved->revision];
    $kept = [['id' => $first, 'kind' => 'email', 'title' => 'Send pricing'], ['id' => $second, 'kind' => 'task', 'title' => 'Discuss pricing'], ['id' => $third, 'kind' => 'task', 'title' => 'Close the file']];

    expect(($this->propose)('SaveSequence', [...$edit, 'steps' => $kept]))->toHaveKey('error')
        ->and(PendingAction::count())->toBe(0);

    $proposal = ($this->propose)('SaveSequence', [...$edit, 'name' => 'Expansion follow-up', 'steps' => [
        ['gap' => 5] + $kept[1], ['body' => '<p>Good morning, step one: {{step.'.$second.'.result}}</p>'] + $kept[0], ['kind' => 'note', 'title' => 'Log the result', 'body' => 'We finished'],
    ]]);
    $fields = array_map(
        static fn (array $row): array => [$row['label'], $row['old'] ?? null, $row['values'] ?? $row['new'] ?? $row['value'] ?? null],
        PendingAction::findOrFail($proposal['pending_action_id'])->display_data['fields'],
    );

    expect($fields)->toBe([
        ['Name', 'Renewal follow-up', 'Expansion follow-up'],
        ['Step 1', 'Wait 2 calendar days', 'Wait 5 calendar days'],
        ['Step 2 · Message', 'Hello [Recipient › First name | there]', 'Good morning, step one: [Earlier steps › Step 1 result]'],
        ['Step 3, new', null, 'Note: Log the result'],
        ['Step 3 · Message', null, 'We finished'],
        ['Step 3, removed', null, 'Task: Close the file'],
        ['Step order', null, ['Task: Discuss pricing', 'Email reminder: Send pricing', 'Note: Log the result']],
        [__('sequences::authority.heading'), null, __('sequences::authority.card')],
    ]);

    $kind = ($this->propose)('SaveSequence', [...$edit, 'steps' => [['kind' => 'task'] + $kept[0], $kept[1], $kept[2]]]);
    livewire(ProposalCard::class)->call('setActive', $kind['pending_action_id'])
        ->assertSeeHtmlInOrder(['Step 1 · '.__('sequences::editor.mode'), 'Email reminder', 'Task']);
});

it('lists the steps in order on the card of a plan and keeps each text beside its step', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    [$conversation, $turn] = ProposalCardFixture::startPlan($this->user);
    $propose = fn (string $tool, array $record): array => json_decode(resolve($tool)->setConversationId($conversation)->setTurnId($turn)
        ->handle(new Request(['records' => [$record]])), true, flags: JSON_THROW_ON_ERROR);
    $save = $propose(SaveSequenceTool::class, ['name' => 'Renewal follow-up', 'revision' => 0, 'steps' => [
        ['kind' => 'email', 'title' => 'Send pricing', 'subject' => 'Your pricing', 'body' => '<p>Hello Dana,</p><p>Here is the pricing we talked about.</p>'],
        ['kind' => 'task', 'title' => 'Discuss pricing', 'notes' => 'Ask about the budget', 'gap' => 2, 'policy' => 'required'],
    ]]);
    $propose(PublishSequenceTool::class, ['sequence_id' => PlanReference::to($save['pending_action_id']), 'revision' => 1, 'accept_starts' => true]);

    livewire(ProposalCard::class)->call('setActive', $save['pending_action_id'])->assertSeeHtmlInOrder([
        'Renewal follow-up',
        'Steps', 'Email reminder: Send pricing', 'Task: Discuss pricing', 'Wait 2 calendar days · '.__('sequences::editor.policy').': '.__('sequences::editor.required'),
        'Step 1 · Subject', 'Your pricing', 'Step 1 · Message', 'Hello Dana,', 'Here is the pricing we talked about.',
        'Step 2 · Instructions', 'Ask about the budget',
    ]);
});

it('names a run change by its command on the card and its button, also beside another one', function (string $command, array $input, string $verb, string $button): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $record = function (string $deal) use ($sequence, $command, $input): array {
        $run = ($this->enroll)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create(['name' => $deal]));

        return ['enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => $command, ...$input];
    };
    $single = ($this->propose)('UpdateSequenceRun', $record('Northwind renewal'));

    livewire(ProposalCard::class)->call('setActive', $single['pending_action_id'])
        ->assertSeeHtmlInOrder([$verb, 'Northwind renewal', 'Renewal follow-up', 'Send pricing', $button])
        ->assertDontSeeText('Update');

    $both = ($this->propose)('UpdateSequenceRun', $record('Contoso pilot'), $record('Fabrikam rollout'));

    livewire(ProposalCard::class)->call('setActive', $both['pending_action_id'])
        ->assertSeeHtmlInOrder([$verb, 'Contoso pilot', $verb, 'Fabrikam rollout']);
})->with([
    'stop' => ['stopped', ['reason' => 'Chose another vendor'], 'Stop:', 'Stop'],
    'pause' => ['paused', ['reason' => 'Customer is away'], 'Pause:', 'Pause'],
    'contact made' => ['contacted', ['at' => '2027-01-04T09:00:00Z'], 'Contact made:', 'Contact made'],
]);

it('still draws the card of a run change that was proposed before cards named their command', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $run = ($this->enroll)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal']));
    $proposal = ($this->propose)('UpdateSequenceRun', ['enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => 'stopped', 'reason' => 'Chose another vendor']);
    $stored = PendingAction::findOrFail($proposal['pending_action_id']);
    $stored->forceFill(['display_data' => Arr::except($stored->display_data, ['verb', 'confirm', 'done'])])->save();

    livewire(ProposalCard::class)->call('setActive', $proposal['pending_action_id'])
        ->assertSeeHtmlInOrder(['Update', 'Northwind renewal', 'Update'])
        ->call('createCurrent')->assertHasNoErrors();

    expect(Enrollment::sole()->run->state)->toBe('stopped');
});

it('names the sequence once above the enrollments it lists, and beside each one when they differ', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $first = ($this->publish)($this->user, $this->draft);
    ($this->enroll)($this->user, $first['id'], Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal']));
    $table = fn (): array => ($this->read)('ListSequenceRuns', [])['display_block'];

    expect($table()['title'])->toBe('Enrollments · Renewal follow-up')
        ->and(array_column($table()['columns'], 'key'))->not->toContain('sequence')
        ->and($table()['rows'][0]['type'])->toBe('opportunity');

    $second = ($this->publish)($this->user, [...$this->draft, 'name' => 'Expansion follow-up']);
    ($this->enroll)($this->user, $second['id'], Opportunity::factory()->for($this->workspace)->create(['name' => 'Contoso pilot']));

    expect($table()['title'])->toBe('Enrollments')
        ->and(array_column($table()['columns'], 'key'))->toContain('sequence')
        ->and(array_column(array_column($table()['rows'], 'cells'), 'sequence', 'target'))
        ->toEqualCanonicalizing(['Northwind renewal' => 'Renewal follow-up', 'Contoso pilot' => 'Expansion follow-up']);
});

it('names the email settings on the card of a new sequence, an edit, a publication and a read', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $emails = static fn (array $fields): array => array_values(array_map(
        static fn (array $row): array => array_values(array_filter([$row['old'] ?? null, $row['new'] ?? $row['value'] ?? null])),
        array_filter($fields, static fn (array $row): bool => $row['label'] === 'Emails'),
    ));
    $shown = static fn (array $proposal): array => $emails(PendingAction::findOrFail($proposal['pending_action_id'])->display_data['fields']);
    $steps = [['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send pricing'], ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Discuss pricing']];

    expect($shown(($this->propose)('SaveSequence', [...$this->draft, 'signature' => false, 'unsubscribe' => 'short'])))->toBe([['One conversation · Unsubscribe link: Unsubscribe']])
        ->and($shown(($this->propose)('SaveSequence', [...$this->draft, 'steps' => [$steps[1]]])))->toBe([]);

    $saved = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up', 'steps' => $steps], 0);
    $edit = ['sequence_id' => $saved->id, 'name' => 'Renewal follow-up', 'revision' => $saved->revision];
    expect($shown(($this->propose)('SaveSequence', [...$edit, 'one_conversation' => false])))->toBe([[
        'One conversation · Signature · Unsubscribe link: Unsubscribe from these emails',
        'Signature · Unsubscribe link: Unsubscribe from these emails',
    ]])
        ->and($shown(($this->propose)('SaveSequence', [...$edit, 'name' => 'Expansion follow-up'])))->toBe([])
        ->and($shown(($this->propose)('PublishSequence', ['sequence_id' => $saved->id, 'revision' => $saved->revision, 'accept_starts' => true])))
        ->toBe([['One conversation · Signature · Unsubscribe link: Unsubscribe from these emails']])
        ->and($emails(($this->read)('GetSequence', ['sequence_id' => $saved->id])['display_block']['fields']))
        ->toBe([['One conversation · Signature · Unsubscribe link: Unsubscribe from these emails']]);
});

it('refuses a card the sequence moved past and says so', function (): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $steps = [['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Discuss pricing']];
    $saved = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up', 'steps' => $steps], 0);
    $proposal = ($this->propose)('SaveSequence', ['sequence_id' => $saved->id, 'name' => 'Expansion follow-up', 'revision' => $saved->revision, 'steps' => $steps]);
    resolve(SaveSequence::class)->execute($this->user, $saved, ['name' => 'Autumn follow-up', 'steps' => $steps], $saved->revision);

    livewire(ProposalCard::class)->call('setActive', $proposal['pending_action_id'])->call('createCurrent')
        ->assertSee(__('sequences::editor.stale'));

    expect($saved->refresh()->name)->toBe('Autumn follow-up');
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

    $this->artisan('sequences:run-due')->assertSuccessful();
    $run = ($this->read)('ListSequenceRuns', ['lookup' => true, 'enrollment_id' => $run['id']])['data'][0];
    $update = fn (array $change): array => ($this->propose)('UpdateSequenceRun', [
        'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], ...$change,
    ]);
    expect($run['state'])->toBe('open')
        ->and($update(['command' => 'sent', 'at' => '2027-01-05T10:00:00Z']))->toHaveKey('error')
        ->and($update(['command' => 'skipped', 'at' => '2027-01-04T09:00:00Z']))->toHaveKey('error');

    resolve(HandleSequence::class)->execute($this->user, SequenceOperation::COMMAND, ['records' => [[
        'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => 'paused', 'reason' => 'Customer is away', 'request_id' => 'pause-1',
    ]]]);
    $run = ($this->read)('ListSequenceRuns', ['lookup' => true, 'enrollment_id' => $run['id']])['data'][0];
    $update = fn (array $change): array => ($this->propose)('UpdateSequenceRun', [
        'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], ...$change,
    ]);
    expect($run['state'])->toBe('paused')
        ->and($update(['command' => 'resumed', 'at' => '2027-01-01T10:00:00Z']))->toHaveKey('error')
        ->and($update(['command' => 'resumed', 'at' => '2027-01-10T10:00:00Z']))->toHaveKey('error');

    $viewer = User::factory()->create(['current_workspace_id' => $this->workspace->getKey(), 'timezone' => 'UTC']);
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $this->actingAs($viewer);

    $record = ($this->previewRecord)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());
    expect($update(['command' => 'paused', 'reason' => 'Customer is away']))->toHaveKey('error')
        ->and(($this->propose)('EnrollRecords', $record))->toHaveKey('error')
        ->and(PendingAction::count())->toBe(0);
});

it('says in the same words on every surface why a run update is refused', function (string $surface): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $run = ($this->enroll)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());
    $call = sequenceSurface($this, $this->user, $surface);
    $error = function (array $change) use ($call): string {
        $run = $call('ListSequenceRuns', []);

        return $call('UpdateSequenceRun', ['records' => [[
            'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'request_id' => (string) Str::ulid(), ...$change,
        ]]], refused: true)['error'];
    };

    expect($error(['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']))->toContain('The current step is not open for an outcome yet.')
        ->and($error(['command' => 'resumed', 'at' => '2027-01-05T10:00:00Z']))->toContain('A run can be resumed only while it is paused. This run is waiting.')
        ->and($error(['command' => 'paused', 'reason' => 'Away', 'revision' => 99]))->toContain('Read the run again and copy step_id and revision from it.');

    $this->artisan('sequences:run-due')->assertSuccessful();
    expect($error(['command' => 'completed', 'at' => '2027-01-04T09:00:00Z']))->toContain('The current step accepts: sent, skipped.')
        ->and($error(['command' => 'sent', 'at' => '2027-01-05T10:00:00Z']))->toContain(__('sequences::work.actual'))
        ->and($error(['command' => 'skipped', 'at' => '2027-01-04T09:00:00Z']))->toContain('skipped takes no `at`');

    $current = $call('ListSequenceRuns', []);
    $call('UpdateSequenceRun', ['records' => [[
        'enrollment_id' => $current['id'], 'step_id' => $current['step_id'], 'revision' => $current['revision'], 'command' => 'paused', 'reason' => 'Away', 'request_id' => 'pause-1',
    ]]]);
    expect($error(['command' => 'resumed', 'at' => '2027-01-01T10:00:00Z']))->toContain(__('sequences::work.future'))
        ->and($error(['command' => 'resumed', 'at' => '2027-01-10T10:00:00Z']))->toContain(__('sequences::work.future'))
        ->and($error(['command' => 'sent', 'at' => '2027-01-04T09:00:00Z']))->toContain('This run is paused, so its step takes no outcome. Send the command resumed first.');
})->with(['rest', 'mcp', 'chat']);

it('answers a repeated run update with the run and a reused request id with its own reason', function (string $surface): void {
    $this->actingAs($this->user);
    $sequence = ($this->publish)($this->user, $this->draft);
    $run = ($this->enroll)($this->user, $sequence['id'], Opportunity::factory()->for($this->workspace)->create());
    $call = sequenceSurface($this, $this->user, $surface);
    $pause = ['enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => 'paused', 'reason' => 'Away', 'request_id' => 'pause-1'];

    expect($call('UpdateSequenceRun', ['records' => [$pause]])['state'])->toBe('paused')
        ->and($call('UpdateSequenceRun', ['records' => [$pause]]))->toMatchArray(['state' => 'paused', 'id' => $run['id']])->not->toHaveKey('error')
        ->and($call('UpdateSequenceRun', ['records' => [[...$pause, 'reason' => 'Changed plans']]])['error'])->toContain('request_id', 'new one');
})->with(['rest', 'mcp']);

it('names an unknown key and the accepted ones on every surface', function (string $surface): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $call = sequenceSurface($this, $this->user, $surface);
    $save = fn (array $change): array => $call('SaveSequence', ['records' => [[...$this->draft, ...$change]]], refused: true);

    $record = $save(['timezne' => 'UTC']);
    $step = $save(['steps' => [['kind' => 'task', 'titel' => 'Call back', 'title' => 'Call back']]]);
    $missing = $save(['name' => null]);

    expect($record['error'])->toContain('timezne is not accepted here. Accepted: ', 'timezone', 'exit_stages')->not->toContain('must be an array')
        ->and($step['error'])->toContain('steps.0.titel is not accepted here. Accepted: ', 'title', 'assignee_id')->not->toContain('must be an array');
    if ($surface !== 'chat') {
        expect(array_keys($record['errors']))->toBe(['timezne'])
            ->and(array_keys($step['errors']))->toBe(['steps.0.titel'])
            ->and(array_keys($missing['errors']))->toBe(['name']);
    }
    expect(Sequence::withoutGlobalScopes()->count())->toBe(0);
})->with(['rest', 'mcp', 'chat']);

it('describes to an agent every key a write accepts', function (string $operation): void {
    $refusal = rescue(static fn (): string => implode(new SequenceOperation($operation)->record(['unknown' => true])), static fn (Throwable $error): string => $error->getMessage(), report: false);
    $described = SequenceSchema::schema($operation, new JsonSchemaTypeFactory)['records']->toArray()['items']['properties'];

    expect(array_keys($described))->toEqualCanonicalizing(explode(', ', Str::between($refusal, 'Accepted: ', '.')));
})->with([...SequenceOperation::WRITES, SequenceOperation::PREVIEW]);

it('names an unknown parameter of a read without the wrapper it was checked in', function (): void {
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);

    $this->getJson('/api/v1/sequences?order=name')->assertUnprocessable()->assertJsonValidationErrors(['order' => 'order is not accepted here. Accepted: page, per_page, search']);
    $this->getJson('/api/v1/sequences?%ff=1')->assertUnprocessable();
    $this->postJson('/api/v1/sequences', [])->assertUnprocessable()->assertJsonValidationErrors(['records'])->assertJsonMissingValidationErrors('row.records');
});

it('previews a returned record again on every surface', function (string $surface): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, $this->draft);
    $call = sequenceSurface($this, $this->user, $surface);
    $record = $call('PreviewEnrollment', ['records' => [[
        'sequence_id' => $sequence['id'], 'source_type' => 'opportunity', 'source_id' => Opportunity::factory()->for($this->workspace)->create()->id,
    ]]])['record'];
    $this->travel(5)->minutes();

    $again = $call('PreviewEnrollment', ['records' => [$record]]);

    expect($record)->toHaveKeys(['version_id', 'preview_at'])
        ->and($again['disposition'])->toBe('start')
        ->and($again['record']['preview_at'])->toBe(now()->getTimestamp());
})->with(['rest', 'mcp', 'chat']);

it('previews the steps without repeating the published wording', function (): void {
    $this->actingAs($this->user);
    $sequence = ($this->publish)($this->user, [...$this->draft, 'steps' => [
        ['kind' => 'email', 'title' => 'Send the offer', 'subject' => 'Your offer', 'body' => 'Hello, the offer is attached.'],
        ['kind' => 'task', 'title' => 'Discuss the offer', 'gap' => 2],
    ]]);
    $preview = sequenceSurface($this, $this->user, 'rest')('PreviewEnrollment', ['records' => [[
        'sequence_id' => $sequence['id'], 'source_type' => 'opportunity', 'source_id' => Opportunity::factory()->for($this->workspace)->create()->id,
    ]]]);

    expect(array_map(array_keys(...), $preview['steps']))->toBe([['id', 'kind', 'title', 'mode'], ['id', 'kind', 'title', 'mode']])
        ->and($preview['messages'][$preview['steps'][0]['id']]['body'])->toContain('Hello, the offer is attached.');
});

it('replays a repeated save under one idempotency key, and only to a token that may save', function (): void {
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    $first = $this->postJson('/api/v1/sequences', ['records' => [$this->draft]], ['Idempotency-Key' => 'save-0001'])->assertOk()->assertHeaderMissing('Idempotency-Replayed');
    $second = $this->postJson('/api/v1/sequences', ['records' => [$this->draft]], ['Idempotency-Key' => 'save-0001'])->assertOk()->assertHeader('Idempotency-Replayed', 'true');

    expect($second->json('data.0.id'))->toBe($first->json('data.0.id'))
        ->and(Sequence::withoutGlobalScopes()->count())->toBe(1);

    auth()->forgetGuards();
    $this->withToken($this->user->createToken('Read only', ['read'])->plainTextToken);
    $this->postJson('/api/v1/sequences', ['records' => [$this->draft]], ['Idempotency-Key' => 'save-0001'])->assertForbidden();
});

it('answers a path id that names no sequence of the workspace with not found', function (string $path): void {
    $stranger = User::factory()->withWorkspace()->create();
    $this->actingAs($stranger);
    $foreign = resolve(SaveSequence::class)->execute($stranger, null, ['name' => 'Private plan'], 0);
    auth()->forgetGuards();
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    $missing = (string) Str::ulid();
    $message = fn (string $id): string => str_replace($id, 'id', (string) $this->getJson("/api/v1/sequences/{$id}{$path}")->assertNotFound()->json('message'));

    $this->getJson("/api/v1/sequences/nope{$path}")->assertNotFound();
    expect($message($foreign->id))->toBe($message($missing));
})->with(['', '/report']);

it('says on mcp that a member without access is not allowed, not that the record is gone', function (string $tool, array $input): void {
    $this->user->forceFill(['email_verified_at' => null])->save();
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);

    $result = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $input]])->assertOk()->json('result');

    expect($result)->toMatchArray(['isError' => true])
        ->and($result['content'][0]['text'])->toBe(__('sequences::work.denied'));
})->with([['list-sequences-tool', []], ['save-sequence-tool', ['records' => [['name' => 'Renewal follow-up', 'revision' => 0]]]]]);

it('documents every record key, the abilities and the result keys of each endpoint', function (): void {
    $attributes = static fn (string $controller, string $method, string $attribute): array => array_map(
        static fn (ReflectionAttribute $found): object => $found->newInstance(), new ReflectionMethod($controller, $method)->getAttributes($attribute),
    );
    $endpoints = [
        SequenceOperation::LIST => [SequenceController::class, 'index'], SequenceOperation::GET => [SequenceController::class, 'show'],
        SequenceOperation::REPORT => [SequenceController::class, 'report'], SequenceOperation::SAVE => [SequenceController::class, 'store'],
        SequenceOperation::PUBLISH => [SequenceController::class, 'publish'], SequenceOperation::PREVIEW => [EnrollmentController::class, 'preview'],
        SequenceOperation::ENROLL => [EnrollmentController::class, 'store'], SequenceOperation::RUNS => [EnrollmentController::class, 'index'],
        SequenceOperation::COMMAND => [EnrollmentController::class, 'update'],
    ];
    $this->actingAs($this->user);
    $call = sequenceSurface($this, $this->user, 'rest');
    $saved = $call('SaveSequence', ['records' => [$this->draft]]);
    $published = $call('PublishSequence', ['records' => [['sequence_id' => $saved['id'], 'revision' => 1, 'accept_starts' => true]]]);
    $preview = $call('PreviewEnrollment', ['records' => [[
        'sequence_id' => $saved['id'], 'source_type' => 'opportunity', 'source_id' => Opportunity::factory()->for($this->workspace)->create()->id,
    ]]]);
    $enrolled = $call('EnrollRecords', ['records' => [[...$preview['record'], 'request_id' => 'enroll-1']]]);
    $run = $call('ListSequenceRuns', []);
    $results = [
        SequenceOperation::LIST => $this->getJson('/api/v1/sequences')->assertOk()->json('data.0'),
        SequenceOperation::GET => $call('GetSequence', ['sequence_id' => $saved['id']]),
        SequenceOperation::REPORT => $call('SequenceReport', ['sequence_id' => $saved['id']]),
        SequenceOperation::SAVE => $saved, SequenceOperation::PUBLISH => $published, SequenceOperation::PREVIEW => $preview,
        SequenceOperation::ENROLL => $enrolled, SequenceOperation::RUNS => $run,
        SequenceOperation::COMMAND => $call('UpdateSequenceRun', ['records' => [[
            'enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => 'paused', 'reason' => 'Away', 'request_id' => 'pause-1',
        ]]]),
    ];

    foreach ($endpoints as $operation => [$controller, $method]) {
        $abilities = array_map(static fn (string $ability): string => "`{$ability}`", new SequenceOperation($operation)->abilities());
        $example = $attributes($controller, $method, Response::class)[0]->content['data'];
        expect($attributes($controller, $method, Endpoint::class)[0]->description)->toContain('Needs '.Arr::join($abilities, ', ', ' and ').'.')
            ->and(array_keys($example[0] ?? $example))->toEqualCanonicalizing(array_keys($results[$operation]), $operation);

        if (in_array($operation, [...SequenceOperation::WRITES, SequenceOperation::PREVIEW], true)) {
            $documented = array_map(static fn (BodyParam $param): string => $param->name, $attributes($controller, $method, BodyParam::class));
            $accepted = array_keys(SequenceSchema::schema($operation, new JsonSchemaTypeFactory)['records']->toArray()['items']['properties']);
            expect($documented)->toEqualCanonicalizing(['records', ...array_map(static fn (string $key): string => "records[].{$key}", $accepted)], $operation);
        }
    }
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
    $this->travel(2)->hours();
    expect($row('EnrollRecords', [...$record, 'request_id' => 'stale']))->toMatchArray(['disposition' => 'review', 'reason' => 'changed']);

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

it('lists only the runs of its own workspace', function (string $surface): void {
    $stranger = User::factory()->withWorkspace()->create(['timezone' => 'UTC']);
    $this->actingAs($stranger);
    $foreign = ($this->publish)($stranger, $this->draft);
    $foreignRun = ($this->enroll)($stranger, $foreign['id'], Opportunity::factory()->for($stranger->currentWorkspace)->create());
    auth()->forgetGuards();
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $own = ($this->publish)($this->user, $this->draft);
    $ownRun = ($this->enroll)($this->user, $own['id'], Opportunity::factory()->for($this->workspace)->create());
    $token = $this->user->createToken('Sequences', ['read'])->plainTextToken;
    $list = function (array $filters) use ($surface, $token): array {
        if ($surface === 'chat') {
            return ($this->read)('ListSequenceRuns', $filters)['data'] ?? [];
        }
        auth()->forgetGuards();
        $this->withToken($token);

        return ($surface === 'rest'
            ? $this->getJson('/api/v1/sequences/runs?'.http_build_query($filters))->json('data')
            : $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => 'list-sequence-runs-tool', 'arguments' => (object) $filters],
            ])->json('result.structuredContent.data')) ?? [];
    };

    expect(array_column($list([]), 'id'))->toBe([$ownRun['id']])
        ->and($list(['enrollment_id' => $foreignRun['id']]))->toBe([])
        ->and($list(['sequence_id' => $foreign['id']]))->toBe([]);
})->with(['rest', 'mcp', 'chat']);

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

it('stores the same run when a person enrolls with their own wording, assigns, logs late, pauses, resumes, stops and restarts on every surface', function (string $surface): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $teammate = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->getKey(), 'timezone' => 'UTC']);
    $this->workspace->users()->attach($teammate, ['role' => WorkspaceRole::Member->value]);
    [$first, $second] = [(string) Str::ulid(), (string) Str::ulid()];
    $sequence = ($this->publish)($this->user, ['name' => 'Renewal follow-up', 'revision' => 0, 'steps' => [
        ['id' => $first, 'kind' => 'email', 'title' => 'Send pricing'],
        ['id' => $second, 'kind' => 'task', 'title' => 'Discuss pricing', 'gap' => 2],
    ]]);
    $opportunity = Opportunity::factory()->for($this->workspace)->create(['name' => 'Northwind renewal']);
    $wording = ['title' => 'Send Northwind its pricing', 'notes' => 'Mention the pilot'];
    $source = ['sequence_id' => $sequence['id'], 'source_type' => 'opportunity', 'source_id' => $opportunity->id];
    $call = $surface === 'panel' ? null : sequenceSurface($this, $this->user, $surface);
    $run = fn (): Enrollment => Enrollment::withoutGlobalScopes()->orderByDesc('id')->firstOrFail();
    $controls = fn (): Testable => livewire(StepControls::class, ['enrollmentId' => $run()->id]);
    $update = function (array $change, array $panel) use ($surface, $call, $controls, $run): void {
        if ($surface === 'panel') {
            $form = $controls();
            foreach ($panel as $field => $value) {
                $form->set($field, $value);
            }
            $form->call('apply', $change['command'])->assertHasNoErrors();

            return;
        }
        $row = $call('ListSequenceRuns', ['enrollment_id' => $run()->id]);
        $call('UpdateSequenceRun', ['records' => [[
            'enrollment_id' => $row['id'], 'step_id' => $row['step_id'], 'revision' => $row['revision'], 'request_id' => (string) Str::ulid(), ...$change,
        ]]]);
    };

    if ($surface === 'panel') {
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])
            ->set("rows.{$opportunity->id}.overrides.$first", $wording)->call('start')->assertHasNoErrors();
    } else {
        $preview = $call('PreviewEnrollment', ['records' => [[...$source, 'overrides' => [$first => $wording]]]]);
        $call('EnrollRecords', ['records' => [[...$preview['record'], 'request_id' => 'enroll-own-wording']]]);
    }
    $update(['command' => 'reassigned', 'assignee_id' => $teammate->id], ['assignee' => $teammate->id]);
    $this->artisan('sequences:run-due')->assertSuccessful();
    $this->travelTo('2027-01-06 10:00:00');
    $update(['command' => 'sent', 'at' => '2027-01-04T09:00:00Z'], ['date' => '2027-01-04T09:00']);
    $update(['command' => 'paused', 'reason' => 'Customer is away'], ['reason' => 'Customer is away']);
    $update(['command' => 'resumed', 'at' => '2027-01-07T10:00:00Z'], ['date' => '2027-01-07T10:00']);
    $update(['command' => 'stopped', 'reason' => 'Changed plans'], ['reason' => 'Changed plans']);
    if ($surface === 'panel') {
        livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$opportunity->id => 'opportunity'])
            ->call('restart', $opportunity->id)->call('start')->assertHasNoErrors();
        $report = livewire(Recipients::class, ['sequenceId' => $sequence['id']])->viewData('report');
    } else {
        $offer = $call('PreviewEnrollment', ['records' => [$source]]);
        $preview = $call('PreviewEnrollment', ['records' => [[...$source, 'restart_after' => $offer['restart_after']]]]);
        $call('EnrollRecords', ['records' => [[...$preview['record'], 'request_id' => 'restart']]]);
        $report = Arr::except($call('SequenceReport', ['sequence_id' => $sequence['id']]), ['url']);
    }

    resolve(CurrentWorkspace::class)->set($this->workspace);
    $stored = Enrollment::query()->with('run')->orderBy('id')->get()->map(static fn (Enrollment $row): array => [
        'state' => $row->progressState(), 'ended' => $row->ended_at !== null, 'assignments' => $row->assignments,
        'steps' => array_map(static fn (Step $step): array => [$step->title, $step->notes, $step->gap, $step->unit], $row->input()->steps($row->definition())),
        'events' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->whereNotNull('actor_id')
            ->get()->map(static fn (object $event): string => trim("$event->reason $event->detail"))->sort()->values()->all(),
        'sent_at' => DB::table('sequence_run_events')->where('run_id', $row->run_id)->where('reason', 'sent')->value('occurred_at'),
    ])->all();
    $strip = static fn (array $totals): array => array_map(static fn (array $total): array => Arr::except($total, ['url']), $totals);
    $expected = resolve(SequenceReportQuery::class)->forUser($this->user, Sequence::query()->findOrFail($sequence['id']), []);

    expect($stored)->toBe([
        ['state' => 'stopped', 'ended' => true, 'assignments' => [$first => $teammate->id],
            'steps' => [['Send Northwind its pricing', 'Mention the pilot', 0, 'calendar'], ['Discuss pricing', '', 2, 'calendar']],
            'events' => ['paused Customer is away', "reassigned $teammate->id", 'resumed 2027-01-07 10:00:00', 'sent', 'started', 'stopped Changed plans'], 'sent_at' => '2027-01-04 09:00:00'],
        ['state' => 'waiting', 'ended' => false, 'assignments' => null,
            'steps' => [['Send pricing', '', 0, 'calendar'], ['Discuss pricing', '', 2, 'calendar']], 'events' => ['restarted'], 'sent_at' => null],
    ])
        ->and([...$report, 'statuses' => $strip($report['statuses']), 'events' => $strip($report['events']), 'exits' => $strip($report['exits']), 'owners' => $strip($report['owners'])])->toBe($expected)
        ->and(array_column($expected['statuses'], 'runs', 'key'))->toMatchArray(['waiting' => 1, 'finished' => 1])
        ->and(array_filter(array_column($expected['exits'], 'runs', 'key')))->toBe(['stopped' => 1])
        ->and(array_column($expected['events'], 'events', 'key')['emails_sent'])->toBe(1);
})->with(['panel', 'rest', 'mcp', 'chat']);

it('keeps activating a plan, consenting to a mailbox, starting automatically and confirming a held change in the app', function (CreationSource $source): void {
    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    $sequence = ($this->publish)($this->user, [...$this->draft, 'trigger' => ['entity' => 'opportunity', 'event' => 'created'], 'steps' => [
        ['kind' => 'email', 'title' => 'Send the offer', 'mode' => 'automatic', 'subject' => 'Your offer', 'body' => 'Hello'],
    ]]);
    $version = SequenceVersion::query()->findOrFail($sequence['version_id']);
    $stored = Sequence::query()->findOrFail($sequence['id']);
    $run = ($this->enroll)($this->user, ($this->publish)($this->user, [...$this->draft, 'name' => 'Manual follow-up'])['id'], Opportunity::factory()->for($this->workspace)->create());
    $mailbox = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->id, 'user_id' => $this->user->id]));
    $digest = livewire(SequenceEditor::class, ['sequenceId' => $stored->id])->viewData('authority')['digest'];
    $refused = static function (Closure $attempt) use ($source): int {
        try {
            CurrentSource::during($source, $attempt);
        } catch (HttpException $exception) {
            return $exception->getStatusCode();
        }

        return 200;
    };

    expect([
        $refused(fn () => resolve(ActivatePlan::class)->execute($this->user, $version, $digest)),
        $refused(fn () => resolve(ConsentToMailbox::class)->execute($this->user, $stored, $mailbox)),
        $refused(fn () => resolve(SwitchTrigger::class)->execute($this->user, $version, Trigger::AUTOMATIC)),
        $refused(fn () => resolve(ConfirmRecordChange::class)->execute($this->user, Enrollment::query()->findOrFail($run['id']), $run['step_id'], 'seen')),
    ])->toBe([403, 403, 403, 403])
        ->and(DB::table('sequence_plan_approvals')->count() + DB::table('sequence_mailbox_consents')->count() + DB::table('sequence_trigger_switches')->count())->toBe(0)
        ->and(DB::table('sequence_run_events')->where('reason', 'change_confirmed')->count())->toBe(0);
})->with([CreationSource::API, CreationSource::MCP, CreationSource::CHAT]);

it('offers no tool and no route that activates, consents, approves a message, confirms a change or starts runs automatically, and says where a person does it', function (): void {
    $this->withToken($this->user->createToken('Sequences', ['read', 'create', 'update'])->plainTextToken);
    $tools = $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => ['per_page' => 200]])->assertOk()->json('result.tools.*.name');
    $routes = collect(Route::getRoutes()->getRoutes())->filter(static fn (RegisteredRoute $route): bool => str_contains($route->uri(), 'v1/sequences'))
        ->map(static fn (RegisteredRoute $route): string => $route->methods()[0].' '.Str::after($route->uri(), 'v1/sequences'))->sort()->values()->all();
    $assistant = array_map(class_basename(...), array_filter(glob(base_path('packages/Chat/src/Tools/Sequences/*.php')) ?: []));
    $refusals = new ReflectionClass(RunRefusalQuery::class);
    $message = fn (string $method, mixed ...$arguments): string => $refusals->getMethod($method)->invoke(resolve(RunRefusalQuery::class), ...$arguments);

    expect(array_values(preg_grep('/sequence|enroll/', $tools)))->toEqualCanonicalizing([
        'list-sequences-tool', 'get-sequence-tool', 'save-sequence-tool', 'publish-sequence-tool', 'preview-enrollment-tool',
        'enroll-records-tool', 'list-sequence-runs-tool', 'update-sequence-run-tool', 'sequence-report-tool', 'manage-sequences-tool',
    ])
        ->and(array_values(preg_grep('/activat|consent|revok|approv|confirm|trigger/', $tools)))->toBe([])
        ->and($routes)->toBe(['GET ', 'GET /runs', 'GET /{id}', 'GET /{id}/report', 'PATCH /runs', 'POST ', 'POST /enroll', 'POST /manage', 'POST /preview', 'POST /publish'])
        ->and($assistant)->toEqualCanonicalizing([
            'ListSequencesTool.php', 'GetSequenceTool.php', 'SaveSequenceTool.php', 'PublishSequenceTool.php', 'PreviewEnrollmentTool.php',
            'EnrollRecordsTool.php', 'ListSequenceRunsTool.php', 'UpdateSequenceRunTool.php', 'SequenceReportTool.php', 'ManageSequencesTool.php',
        ])
        ->and(SequenceOperation::COMMANDS)->toBe(['sent', 'completed', 'contacted', 'skipped', 'paused', 'resumed', 'stopped', 'reassigned', 'opted_out'])
        ->and($message('messagePending', false, true))->toContain('The enrollment owner reads the exact message, edits it if needed and approves it in the app, on the Recipients tab of the sequence. No tool can edit or approve it.')
        ->and($message('wayOut', ['automation_hold' => ['recovery' => 'confirm_change']], false))->toContain('the enrollment owner confirms the change. No tool can confirm it.')
        ->and($message('wayOut', ['automation_hold' => ['recovery' => 'activate']], false))->toBe('That is settled in the app, on the Settings tab of the sequence. Until then the run can only be stopped or recorded as contacted.')
        ->and(__('sequences::authority.agent_inactive'))->toContain('held until an owner or admin reviews and activates them in the app, at review_url')
        ->and(__('sequences::trigger.card_off'))->toContain('in the app');
});

describe('approve all', function (): void {
    beforeEach(function (): void {
        Bus::fake([SendEmailJob::class, ProcessChatMessage::class]);
        $this->as = function (User $user): User {
            auth()->forgetGuards();
            $this->actingAs($user);
            Filament::setTenant($this->workspace);

            return $user;
        };
        $this->sender = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->getKey(), 'timezone' => 'UTC']);
        $this->workspace->users()->attach($this->sender, ['role' => WorkspaceRole::Member->value]);
        $this->mailbox = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create([
            'workspace_id' => $this->workspace->id, 'user_id' => $this->sender->id, 'email_address' => 'tom@acme.test', 'sync_cursor' => 'cursor', 'inbound_covered_at' => now(),
        ]));
        $this->deal = function (string $name, string $contact = 'Lee Park'): Opportunity {
            $address = Str::slug($contact, '.').'@northwind.test';
            $person = People::query()->where('name', $contact)->first()
                ?? People::factory()->for($this->workspace)->create(['name' => $contact, 'custom_attributes' => ['emails' => [$address]]]);

            return Opportunity::factory()->for($this->workspace)->create(['name' => $name, 'contact_id' => $person->id]);
        };
        $this->email = fn (string $mode): array => ['kind' => 'email', 'title' => 'Send the offer', 'mode' => $mode, 'subject' => 'Your renewal offer', 'body' => 'Hello, the offer is attached.'];
        $this->plan = function (array $draft, int $revision = 0, ?string $sequenceId = null): Sequence {
            [$conversation, $turn] = ProposalCardFixture::startPlan(auth()->user());
            $propose = fn (string $tool, array $record): array => json_decode(resolve($tool)->setConversationId($conversation)->setTurnId($turn)
                ->handle(new Request(['records' => [$record]])), true, flags: JSON_THROW_ON_ERROR);
            $save = $propose(SaveSequenceTool::class, [...$draft, 'revision' => $revision, ...array_filter(['sequence_id' => $sequenceId])]);
            $publish = $propose(PublishSequenceTool::class, ['sequence_id' => PlanReference::to($save['pending_action_id']), 'revision' => $revision + 1, 'accept_starts' => true]);
            expect($publish)->toHaveKey('pending_action_id');
            livewire(ProposalCard::class)->call('setActive', $save['pending_action_id'])->call('approveAll')->assertHasNoErrors();

            return Sequence::query()->latest('id')->firstOrFail();
        };
        $this->preview = fn (Sequence $sequence, Opportunity $deal): array => ($this->read)('PreviewEnrollment', ['lookup' => true, 'records' => [[
            'sequence_id' => $sequence->id, 'source_type' => 'opportunity', 'source_id' => $deal->id,
            'recipient_id' => $deal->contact_id, 'address' => $deal->contact->custom_attributes['emails'][0] ?? Str::slug($deal->contact->name, '.').'@northwind.test',
        ]]])['data'][0];
        $this->start = function (Sequence $sequence, Opportunity ...$deals): Testable {
            $proposal = ($this->propose)('EnrollRecords', ...array_map(fn (Opportunity $deal): array => ($this->preview)($sequence, $deal)['record'], $deals));

            return livewire(ProposalCard::class)->call('setActive', $proposal['pending_action_id']);
        };
        $this->activate = function (Sequence $sequence): void {
            ($this->as)($this->user);
            $editor = livewire(SequenceEditor::class, ['sequenceId' => $sequence->id]);
            $editor->call('activate', $editor->viewData('authority')['digest'])->assertHasNoErrors();
            ($this->as)($this->sender);
            livewire(SequenceEditor::class, ['sequenceId' => $sequence->id])->call('consent', $this->mailbox->id)->assertHasNoErrors();
        };
        $this->authority = fn (): array => [
            'activations' => DB::table('sequence_plan_approvals')->count(), 'consents' => DB::table('sequence_mailbox_consents')->count(),
            'approved' => DB::table('sequence_messages')->whereNotNull('approved_at')->count(),
            'emails' => DB::table('emails')->whereNot('status', EmailStatus::DRAFT->value)->count(),
        ];
        $this->held = fn (): array => Arr::only(($this->read)('ListSequenceRuns', ['enrollment_id' => Enrollment::withoutGlobalScopes()->sole()->id, 'lookup' => true])['data'][0], ['state', 'automation_hold']);
        ($this->as)($this->sender);
    });

    it('authorizes no email when a plan that saves, publishes and enrolls is approved with one click', function (): void {
        $sequence = ($this->plan)(['name' => 'Automatic offer', 'steps' => [($this->email)('automatic'), ['kind' => 'task', 'title' => 'Check the answer', 'gap' => 2]]]);
        [$byAssistant, $byHand] = [($this->deal)('Northwind renewal'), ($this->deal)('Northwind expansion')];
        $preview = ($this->preview)($sequence, $byAssistant);
        $proposal = ($this->propose)('EnrollRecords', $preview['record']);
        $dialog = livewire(EnrollRecords::class)->dispatch('preview-sequence', sources: [$byHand->id => 'opportunity'])
            ->call('recipient', $byHand->id, $byHand->contact_id)->set("rows.$byHand->id.address", 'lee.park@northwind.test');
        $hand = $dialog->viewData('previews')[$byHand->id];
        $dialog->call('start');
        $this->artisan('sequences:run-due')->assertSuccessful();

        $reasons = [__('sequences::authority.plan'), __('sequences::authority.consent')];
        expect($sequence->refresh()->enabled)->toBeTrue()->and($sequence->published_version_id)->not->toBeNull()
            ->and([$preview['disposition'], $preview['reasons']])->toBe(['review', $reasons])
            ->and([$hand->disposition(), $hand->reasons])->toBe(['review', $reasons])
            ->and($proposal['error'])->toContain(...$reasons)
            ->and(PendingAction::query()->where('entity_type', ProposalEntity::SequenceEnrollment)->count())->toBe(0)
            ->and(($this->authority)())->toBe(['activations' => 0, 'consents' => 0, 'approved' => 0, 'emails' => 0])
            ->and(Enrollment::withoutGlobalScopes()->count())->toBe(0)->and(Task::count())->toBe(0);
    });

    it('runs an enrollment under an activated plan and asks for a new activation once a new version is published', function (): void {
        $sequence = ($this->plan)(['name' => 'Automatic offer', 'steps' => [($this->email)('automatic'), ['kind' => 'task', 'title' => 'Check the answer', 'gap' => 2]]]);
        $first = $sequence->published_version_id;
        ($this->activate)($sequence);
        $card = ($this->start)($sequence, ($this->deal)('Northwind renewal'))->call('approveAll');
        expect(Enrollment::withoutGlobalScopes()->count())->toBe(0);
        $card->call('createCurrent')->assertHasNoErrors();
        $this->artisan('sequences:run-due')->assertSuccessful();
        expect(($this->authority)())->toBe(['activations' => 1, 'consents' => 1, 'approved' => 0, 'emails' => 1])
            ->and(DB::table('emails')->sole()->status)->toBe(EmailStatus::QUEUED->value)
            ->and(($this->held)())->toBe(['state' => 'queued', 'automation_hold' => null]);

        $read = ($this->read)('GetSequence', ['sequence_id' => $sequence->id])['data'][0];
        ($this->plan)(['name' => 'Automatic offer', 'steps' => [['subject' => 'A better offer'] + $read['draft']['steps'][0], $read['draft']['steps'][1]]], $read['revision'], $sequence->id);
        $again = ($this->preview)($sequence, ($this->deal)('Contoso pilot', 'Kim Roe'));

        expect($sequence->refresh()->published_version_id)->not->toBe($first)
            ->and([$again['disposition'], $again['reasons']])->toBe(['review', [__('sequences::authority.plan')]])
            ->and(($this->propose)('EnrollRecords', $again['record'])['error'])->toContain(__('sequences::authority.plan'))
            ->and(DB::table('sequence_plan_approvals')->pluck('version_id')->all())->toBe([$first])
            ->and(Enrollment::withoutGlobalScopes()->count())->toBe(1);
    });

    it('starts no run and sends nothing when the activation an enrollment was proposed under is gone before it is approved', function (string $change, string $reason): void {
        $sequence = ($this->plan)(['name' => 'Automatic offer', 'steps' => [($this->email)('automatic')]]);
        ($this->activate)($sequence);
        $deal = ($this->deal)('Northwind renewal');
        $card = ($this->start)($sequence, $deal);
        if ($change === 'the activation is revoked') {
            ($this->as)($this->user);
            livewire(SequenceEditor::class, ['sequenceId' => $sequence->id])->call('revokePlan', DB::table('sequence_plan_approvals')->value('id'))->assertHasNoErrors();
            ($this->as)($this->sender);
        } else {
            $read = ($this->read)('GetSequence', ['sequence_id' => $sequence->id])['data'][0];
            ($this->plan)(['name' => 'Automatic offer', 'steps' => [['subject' => 'A better offer'] + $read['draft']['steps'][0]]], $read['revision'], $sequence->id);
        }

        $card->call('createCurrent');
        $this->artisan('sequences:run-due')->assertSuccessful();
        $this->artisan('email:dispatch-outbox')->assertSuccessful();
        $proposal = PendingAction::query()->where('entity_type', ProposalEntity::SequenceEnrollment)->sole();
        $again = ($this->preview)($sequence, $deal);

        expect([$proposal->status, $proposal->result_data['last_error']])->sequence(PendingActionStatus::Pending, fn ($error) => $error->toContain(__('sequences::progress.changed')))
            ->and([Enrollment::withoutGlobalScopes()->count(), DB::table('sequence_messages')->count(), Task::count()])->toBe([0, 0, 0])
            ->and(Arr::only(($this->authority)(), ['approved', 'emails']))->toBe(['approved' => 0, 'emails' => 0])
            ->and([$again['disposition'], $again['reasons']])->toBe(['review', [__("sequences::authority.$reason")]]);
        Bus::assertNotDispatched(SendEmailJob::class);
    })->with([['the activation is revoked', 'plan_revoked'], ['a new version is published', 'plan']]);

    it('names on the enrollment card the steps that run without a person once it is approved', function (): void {
        $fields = static fn (): array => array_column(PendingAction::query()->latest('id')->firstOrFail()->display_data['fields'], 'value', 'label');
        $sequence = ($this->plan)(['name' => 'Automatic offer', 'steps' => [
            ($this->email)('automatic'), ['kind' => 'task', 'title' => 'Check the answer', 'gap' => 2], ['title' => 'Prepare a reminder', 'gap' => 2] + ($this->email)('draft'),
        ]]);
        ($this->activate)($sequence);
        ($this->start)($sequence, ($this->deal)('Northwind renewal'))->assertSee('Automatic email: Send the offer')->assertSee('4 Jan 2027 09:00');
        $row = $fields();

        expect($row[__('sequences::authority.card_enroll')])->toBe('Automatic email: Send the offer, Email draft: Prepare a reminder')
            ->and($row['Steps'])->toBe(implode(', ', [
                'Automatic email: Send the offer · Mon, 4 Jan 2027 09:00',
                'Task: Check the answer · Wed, 6 Jan 2027 09:00',
                'Email draft: Prepare a reminder · Fri, 8 Jan 2027 09:00',
            ]));

        $manual = ($this->plan)(['name' => 'Manual offer', 'steps' => [['kind' => 'task', 'title' => 'Discuss the offer']]]);
        ($this->start)($manual, ($this->deal)('Contoso pilot', 'Kim Roe'));
        expect($fields())->toMatchArray(['Steps' => 'Task: Discuss the offer · Mon, 4 Jan 2027 09:00'])->not->toHaveKey(__('sequences::authority.card_enroll'));
    });

    it('approves a prepared draft one message at a time, in the app only, never with the enrollment', function (): void {
        $sequence = ($this->plan)(['name' => 'Prepared offer', 'steps' => [($this->email)('draft')]]);
        ($this->activate)($sequence);
        ($this->start)($sequence, ($this->deal)('Northwind renewal'), ($this->deal)('Contoso pilot', 'Kim Roe'))->call('approveAll')->assertHasNoErrors();
        $this->artisan('sequences:run-due')->assertSuccessful();
        [$renewal, $pilot] = Enrollment::withoutGlobalScopes()->orderBy('id')->get()->all();
        $run = ($this->read)('ListSequenceRuns', ['enrollment_id' => $renewal->id, 'lookup' => true])['data'][0];
        $states = fn (): array => DB::table('sequence_messages')->orderBy('id')->get()->map(static fn (object $message): array => [$message->state, $message->approved_by])->all();

        expect(($this->authority)())->toBe(['activations' => 1, 'consents' => 1, 'approved' => 0, 'emails' => 0])
            ->and($states())->toBe([[SequenceMessage::REVIEW, null], [SequenceMessage::REVIEW, null]])
            ->and([$run['state'], $run['outcomes']])->toBe(['approval_needed', ['skipped']])
            ->and(($this->propose)('UpdateSequenceRun', ['enrollment_id' => $run['id'], 'step_id' => $run['step_id'], 'revision' => $run['revision'], 'command' => 'sent', 'at' => '2027-01-04T09:00:00Z'])['error'])
            ->toContain('approves it in the app, on the Recipients tab of the sequence. No tool can edit or approve it.');

        $recipients = livewire(Recipients::class, ['sequenceId' => $sequence->id, 'enrollment' => $renewal->id]);
        $message = $recipients->viewData('progress')['message'];
        $outside = function (Closure $decide): array {
            return array_map(function (CreationSource $source) use ($decide): int {
                try {
                    CurrentSource::during($source, $decide);
                } catch (HttpException $exception) {
                    return $exception->getStatusCode();
                }

                return 200;
            }, [CreationSource::API, CreationSource::MCP, CreationSource::CHAT]);
        };
        $waiting = SequenceMessage::query()->findOrFail($message['id']);

        expect($outside(fn () => resolve(ApproveMessage::class)->execute($this->sender, $waiting, $message['revision'])))->toBe([403, 403, 403])
            ->and($outside(fn () => resolve(EditMessage::class)->execute($this->sender, $waiting, $message['revision'], 'Changed', '<p>Changed</p>')))->toBe([403, 403, 403])
            ->and($states())->toBe([[SequenceMessage::REVIEW, null], [SequenceMessage::REVIEW, null]])
            ->and(($this->authority)())->toBe(['activations' => 1, 'consents' => 1, 'approved' => 0, 'emails' => 0]);

        $recipients->call('approve', $renewal->id, $message['id'], $message['revision'])->assertHasNoErrors();

        expect($states())->toBe([[SequenceMessage::QUEUED, $this->sender->id], [SequenceMessage::REVIEW, null]])
            ->and(($this->authority)())->toBe(['activations' => 1, 'consents' => 1, 'approved' => 1, 'emails' => 1])
            ->and(Enrollment::query()->with('run')->findOrFail($pilot->id)->progressState())->toBe('approval_needed');
    });

    it('keeps a record left out of a batch out when the rest is approved', function (): void {
        $sequence = ($this->plan)(['name' => 'Automatic offer', 'steps' => [($this->email)('automatic')]]);
        ($this->activate)($sequence);
        $deals = [($this->deal)('Northwind renewal'), ($this->deal)('Contoso pilot', 'Kim Roe'), ($this->deal)('Fabrikam trial', 'Sam Stone')];
        $card = ($this->start)($sequence, ...$deals);
        $proposal = PendingAction::query()->latest('id')->firstOrFail();
        $card->call('toggleLeftOutRow', $proposal->id, 1)->call('createCurrent')->call('createCurrent');
        $this->artisan('sequences:run-due')->assertSuccessful();

        expect(Enrollment::withoutGlobalScopes()->orderBy('id')->pluck('target_id')->all())->toBe([$deals[0]->id, $deals[2]->id])
            ->and(array_column($proposal->refresh()->result_data['items'], 'status'))->toBe(['approved', 'rejected', 'approved'])
            ->and(($this->authority)())->toBe(['activations' => 1, 'consents' => 1, 'approved' => 0, 'emails' => 2])
            ->and(DB::table('emails')->where('status', EmailStatus::QUEUED->value)->count())->toBe(2);
    });

    it('stops the next unattended step of an enrollment the assistant started', function (string $change, string $reason): void {
        $sequence = ($this->plan)(['name' => 'Automatic offer', 'steps' => [($this->email)('automatic')]]);
        ($this->activate)($sequence);
        ($this->start)($sequence, ($this->deal)('Northwind renewal'))->call('createCurrent')->assertHasNoErrors();
        match ($change) {
            'the activation is revoked' => ($this->as)($this->user) && livewire(SequenceEditor::class, ['sequenceId' => $sequence->id])
                ->call('revokePlan', DB::table('sequence_plan_approvals')->value('id'))->assertHasNoErrors(),
            'the owner loses the role' => $this->workspace->users()->updateExistingPivot($this->sender, ['role' => WorkspaceRole::Viewer->value]),
            'the owner is removed' => $this->workspace->users()->detach($this->sender),
            'the mailbox credential is revoked' => $this->mailbox->update(['status' => EmailAccountStatus::REAUTH_REQUIRED]),
            'the mailbox is disconnected' => $this->mailbox->update(['status' => EmailAccountStatus::DISCONNECTED]),
        };
        $this->artisan('sequences:run-due')->assertSuccessful();
        ($this->as)($this->user);

        expect(($this->held)())->state->toBe('automation_held')->automation_hold->reason->toBe($reason)
            ->and(($this->authority)())->toBe(['activations' => 1, 'consents' => 1, 'approved' => 0, 'emails' => 0])
            ->and(DB::table('sequence_messages')->count())->toBe(0)->and(Task::count())->toBe(0);
    })->with([
        ['the activation is revoked', 'plan_revoked'],
        ['the owner loses the role', 'owner'],
        ['the owner is removed', 'owner'],
        ['the mailbox credential is revoked', 'mailbox'],
        ['the mailbox is disconnected', 'mailbox'],
    ]);
});
